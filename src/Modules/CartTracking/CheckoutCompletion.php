<?php
/**
 * Tracked-checkout completion.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CartTracking;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Database\CartColumns;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Database\CartRepository;
use WC_Order;

/**
 * Closes the checkout tracked against the current WooCommerce session, and
 * the buyer's unfinished carts from other sessions.
 */
final class CheckoutCompletion {

	/**
	 * Create the completion recorder.
	 *
	 * @param CartRepository $carts Cart storage.
	 */
	public function __construct( private CartRepository $carts ) {
	}

	/**
	 * Close a Classic Checkout session.
	 *
	 * @param int $order_id Created order ID.
	 */
	public function from_classic_checkout( int $order_id ): void {
		$order = wc_get_order( $order_id );

		if ( $order instanceof WC_Order ) {
			$this->close( $order );
		}
	}

	/**
	 * Close a Checkout Blocks session.
	 *
	 * @param WC_Order $order Created order.
	 */
	public function from_store_api( WC_Order $order ): void {
		$this->close( $order );
	}

	/**
	 * Close the carts this order ends.
	 *
	 * @param WC_Order $order Created order.
	 */
	private function close( WC_Order $order ): void {
		if ( $order->get_id() < 1 ) {
			return;
		}

		$this->close_session_cart( $order );
		// The shopper's carts from other sessions and devices end with this order too.
		$this->carts->close_unfinished_by_email( (string) $order->get_billing_email(), $order->get_id() );
	}

	/**
	 * Mark the cart tracked against this session as completed.
	 *
	 * @param WC_Order $order Created order.
	 */
	private function close_session_cart( WC_Order $order ): void {
		if ( ! function_exists( 'WC' ) || null === WC()->session ) {
			return;
		}

		$cart = $this->carts->find_by_session( (string) WC()->session->get_customer_id() );

		// An order the tracker never saw must not overwrite an earlier outcome.
		if ( null === $cart || ! CartColumns::is_unfinished( $cart ) ) {
			return;
		}

		$this->carts->update(
			(int) $cart['id'],
			array(
				'status'             => 'completed',
				'recovered_order_id' => $order->get_id(),
			)
		);
	}
}
