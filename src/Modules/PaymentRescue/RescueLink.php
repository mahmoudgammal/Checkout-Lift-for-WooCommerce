<?php
/**
 * The link in a payment reminder.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\ResumeToken;
use WC_Order;

/**
 * Issues one random token per reminder and answers it by sending the shopper
 * to WooCommerce's own order-pay page.
 *
 * The link carries no order id, key or email, and every unusable link gets
 * the same answer, so it tells nothing about any order. Nothing is signed in
 * and no WooCommerce check is skipped: the order-pay page still asks a
 * registered customer to sign in and a guest to confirm their email.
 */
final class RescueLink {

	public const QUERY_ARG = 'scfe_pay';

	/**
	 * Create the link handler.
	 *
	 * @param RescueRepository $rescues Storage.
	 * @param ResumeToken      $tokens  Random tokens and their hashes.
	 * @param RescueItems      $items   Stock rules of the order-pay page.
	 */
	public function __construct(
		private RescueRepository $rescues,
		private ResumeToken $tokens,
		private RescueItems $items
	) {
	}

	/**
	 * Return a new random token.
	 */
	public function new_token(): string {
		return $this->tokens->create();
	}

	/**
	 * Return the stored form of a token: its sha256, or empty when malformed.
	 *
	 * @param string $token Token.
	 */
	public function hash( string $token ): string {
		return $this->tokens->hash( $token );
	}

	/**
	 * Return the address a reminder links to.
	 *
	 * @param string $token Token.
	 */
	public function url( string $token ): string {
		return add_query_arg( self::QUERY_ARG, $token, home_url( '/' ) );
	}

	/**
	 * Answer a followed reminder link; return without output for any other request.
	 */
	public function maybe_answer(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token is the credential; a nonce cannot exist in a link sent by email.
		if ( ! isset( $_GET[ self::QUERY_ARG ] ) ) {
			return;
		}

		nocache_headers();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token is the credential; a nonce cannot exist in a link sent by email.
		$token  = sanitize_text_field( wp_unslash( (string) $_GET[ self::QUERY_ARG ] ) );
		$hash   = $this->tokens->hash( $token );
		$rescue = '' === $hash ? null : $this->rescues->find_by_token_hash( $hash );
		$order  = null === $rescue ? false : wc_get_order( (int) $rescue['order_id'] );

		if ( ! $order instanceof WC_Order || ! $order->needs_payment() ) {
			// No session is started for an unusable link, so wrong links cannot
			// fill the sessions table; a guest without one sees no notice
			// (owner decision, 2026-12-20).
			$this->leave( __( 'This payment link is no longer valid.', 'checkout-lift-for-woocommerce' ), 'notice' );
		}

		$this->ensure_session();

		$this->rescues->record_click( (int) $rescue['message_id'], (int) $rescue['id'] );

		if ( ! $this->items->payable( $order ) ) {
			$this->leave( __( 'This order can no longer be paid as it is, because an item in it is out of stock. You can place a new order from the shop.', 'checkout-lift-for-woocommerce' ), 'error' );
		}

		/**
		 * Fires when a payment reminder link is followed, before the shopper is sent to pay.
		 *
		 * @since 1.4.3
		 *
		 * @param WC_Order $order The failed order.
		 */
		do_action( 'scfe_payment_rescue_link_followed', $order );

		wp_safe_redirect( $order->get_checkout_payment_url() );
		exit;
	}

	/**
	 * Send the visitor to the shop with a notice, and stop.
	 *
	 * @param string $message Notice text.
	 * @param string $type    Notice type.
	 * @return never
	 */
	private function leave( string $message, string $type ) {
		wc_add_notice( $message, $type );

		$shop = wc_get_page_permalink( 'shop' );

		wp_safe_redirect( '' !== $shop ? $shop : home_url( '/' ) );
		exit;
	}

	/**
	 * Give a visitor without one a WooCommerce session, which carries the
	 * notice and any method an add-on suggests to the next page.
	 *
	 * Both calls belong to WooCommerce's default session handler, not to
	 * every handler a store may use, so each is checked first.
	 */
	private function ensure_session(): void {
		$session = function_exists( 'WC' ) ? WC()->session : null;

		if ( null === $session || ! is_callable( array( $session, 'has_session' ) ) || $session->has_session() ) {
			return;
		}

		if ( is_callable( array( $session, 'set_customer_session_cookie' ) ) ) {
			$session->set_customer_session_cookie( true );
		}
	}
}
