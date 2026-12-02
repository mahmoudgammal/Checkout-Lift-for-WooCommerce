<?php
/**
 * Checkout-attempt lifecycle integration.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks;
use WC_Order;

/**
 * Connects checkout and order hooks to attempt storage.
 */
final class AttemptTracker {

	/**
	 * Create the tracker.
	 *
	 * Six parameters, over the four-argument ceiling (clean-code-guard rule 3):
	 * each is a separate collaborator of the one attempt lifecycle. Revisit when
	 * R05-WP03 starts attempts on checkout open, if that adds another.
	 *
	 * @param AttemptRepository       $attempts Attempt storage.
	 * @param CheckoutEventRepository $events   Friction events of an attempt.
	 * @param AttemptSession          $session  Session token.
	 * @param PlacedOrderFacts        $facts    Placed-order fact calculator.
	 * @param RecordingPolicy         $policy   Who and what is recorded.
	 * @param CheckoutBlocks          $blocks   Runtime detector.
	 */
	public function __construct(
		private AttemptRepository $attempts,
		private CheckoutEventRepository $events,
		private AttemptSession $session,
		private PlacedOrderFacts $facts,
		private RecordingPolicy $policy,
		private CheckoutBlocks $blocks
	) {
	}

	/**
	 * Start or refresh the attempt when a shopper opens checkout with items in the cart.
	 *
	 * Every checkout visit counts, whether or not the shopper agrees to
	 * recovery emails: the attempt holds no personal data (owner decision D1,
	 * 2026-12-01). The order-received and pay-for-order pages are not checkout visits.
	 */
	public function from_checkout_page(): void {
		if ( ! is_checkout() || is_order_received_page() || is_checkout_pay_page() ) {
			return;
		}

		if ( ! function_exists( 'WC' ) || null === WC()->cart || WC()->cart->is_empty() ) {
			return;
		}

		$this->touch();
	}

	/**
	 * Record meaningful checkout activity.
	 */
	public function touch(): void {
		if ( ! $this->policy->records_visitor() ) {
			return;
		}

		$hash = $this->session->hash();

		if ( 0 === $this->attempts->id_for_hash( $hash ) ) {
			$this->start();
			return;
		}

		$this->attempts->touch( $hash, $this->cart_value() );
	}

	/**
	 * Link a Classic Checkout order.
	 *
	 * @param int $order_id WooCommerce order ID.
	 */
	public function from_classic_checkout( int $order_id ): void {
		$order = wc_get_order( $order_id );

		if ( $order instanceof WC_Order ) {
			$this->place( $order );
		}
	}

	/**
	 * Link a Checkout Blocks order.
	 *
	 * @param WC_Order $order WooCommerce order.
	 */
	public function from_store_api( WC_Order $order ): void {
		$this->place( $order );
	}

	/**
	 * Persist the current attempt.
	 */
	private function start(): void {
		$this->attempts->start(
			$this->session->hash(),
			$this->blocks->in_use() ? 'blocks' : 'classic',
			function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '',
			$this->cart_value()
		);
	}

	/**
	 * Read the cart total from WooCommerce, never from the browser.
	 *
	 * Zero when no cart is loaded, for example an order created outside a
	 * storefront session; place() then records the order total instead.
	 */
	private function cart_value(): string {
		if ( ! function_exists( 'WC' ) || null === WC()->cart ) {
			return '0';
		}

		return (string) wc_format_decimal( max( 0.0, (float) WC()->cart->get_total( 'edit' ) ), 4 );
	}

	/**
	 * Close the current attempt with an order.
	 *
	 * An order paid in a gateway's test mode is not a shopper's checkout: its
	 * attempt and events are removed instead of placed.
	 *
	 * @param WC_Order $order WooCommerce order.
	 */
	private function place( WC_Order $order ): void {
		if ( ! $this->policy->records_visitor() ) {
			return;
		}

		$hash = $this->session->hash();

		if ( $this->policy->is_test_order( $order ) ) {
			$this->discard( $hash );
			return;
		}

		if ( 0 === $this->attempts->id_for_hash( $hash ) ) {
			$this->start();
		}

		$this->attempts->place( $hash, $order->get_id(), $this->facts->for_order( $order ) );
		$this->session->rotate();
	}

	/**
	 * Remove the current attempt and its events, and start the next checkout afresh.
	 *
	 * @param string $hash Current attempt token hash.
	 */
	private function discard( string $hash ): void {
		$attempt_id = $this->attempts->id_for_hash( $hash );

		if ( $attempt_id > 0 ) {
			$this->events->delete_for_attempts( array( $attempt_id ) );
			$this->attempts->delete_ids( array( $attempt_id ) );
		}

		$this->session->rotate();
	}
}
