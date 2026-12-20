<?php
/**
 * The page a confirmation link opens.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\ResumeToken;
use WC_Order;

/**
 * Opening a link changes nothing: it shows the order with a Confirm and a
 * Cancel button, so mail scanners and link previews that open every link
 * cannot answer for the customer. Only the button's POST does.
 *
 * The token in the link is the credential; a nonce cannot exist in a link
 * sent by email.
 */
final class CodLink {

	public const QUERY_ARG = 'scfe_cod';

	public const DO_ARG = 'scfe_cod_do';

	public const CONFIRM = 'confirm';

	public const CANCEL = 'cancel';

	private const ACTION_FIELD = 'scfe_cod_action';

	/**
	 * Statuses in which the customer may still cancel: not shipped yet.
	 */
	private const CANCELLABLE = array( 'pending', 'on-hold', 'processing' );

	/**
	 * Days a link works after it was sent, like a payment reminder link
	 * (owner decision, 2026-12-19).
	 */
	public const LINK_DAYS = 7;

	/**
	 * Create the link handler.
	 *
	 * @param CodRepository $orders Confirmation rows.
	 * @param ResumeToken   $tokens Token checks.
	 * @param CodLinkLimit  $limit  Wrong links per device.
	 */
	public function __construct(
		private CodRepository $orders,
		private ResumeToken $tokens,
		private CodLinkLimit $limit
	) {
	}

	/**
	 * Link for one token.
	 *
	 * @param string $token Raw token.
	 * @param string $intent `confirm`, `cancel`, or empty for the plain page.
	 */
	public function url( string $token, string $intent = '' ): string {
		$args = array( self::QUERY_ARG => $token );

		if ( in_array( $intent, array( self::CONFIRM, self::CANCEL ), true ) ) {
			$args[ self::DO_ARG ] = $intent;
		}

		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Answer a confirmation link. `template_redirect`, priority 0.
	 */
	public function maybe_answer(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token is the credential; a nonce cannot exist in a link sent by email.
		if ( ! isset( $_GET[ self::QUERY_ARG ] ) ) {
			return;
		}

		nocache_headers();

		$title = __( 'Your cash on delivery order', 'checkout-lift-for-woocommerce' );

		if ( $this->limit->blocked() ) {
			$this->finish( '<p>' . esc_html__( 'Too many links that are not valid were opened from this device. Please wait an hour, then use the link in the most recent message about your order.', 'checkout-lift-for-woocommerce' ) . '</p>', $title, 429 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token is the credential.
		$hash  = $this->tokens->hash( sanitize_text_field( wp_unslash( (string) $_GET[ self::QUERY_ARG ] ) ) );
		$row   = '' === $hash ? null : $this->orders->find_by_token_hash( $hash );
		$order = null === $row ? false : wc_get_order( (int) $row['order_id'] );

		if ( null === $row || ! $order instanceof WC_Order ) {
			$this->limit->miss();
			$this->finish( '<p>' . esc_html__( 'This link is not valid. Please use the link in the most recent message about your order.', 'checkout-lift-for-woocommerce' ) . '</p>', $title, 404 );
		}

		if ( $this->expired( $row ) ) {
			$this->finish( '<p>' . esc_html__( 'This link has expired. Please contact the store about your order.', 'checkout-lift-for-woocommerce' ) . '</p>', $title, 410 );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( 'POST' !== $method ) {
			$this->finish( $this->page( $order, $row ), $title, 200 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The token is the credential.
		$action = isset( $_POST[ self::ACTION_FIELD ] ) ? sanitize_key( wp_unslash( (string) $_POST[ self::ACTION_FIELD ] ) ) : '';

		if ( self::CANCEL === $action ) {
			$this->finish( $this->cancel( $order, $row ), $title, 200 );
		}

		if ( self::CONFIRM === $action ) {
			$this->finish( $this->confirm( $order, $row ), $title, 200 );
		}

		$this->finish( $this->page( $order, $row ), $title, 200 );
	}

	/**
	 * The customer confirmed.
	 *
	 * @param WC_Order             $order Order.
	 * @param array<string, mixed> $row   Confirmation row.
	 */
	private function confirm( WC_Order $order, array $row ): string {
		if ( ! $this->orders->confirm( (int) $row['id'] ) ) {
			return $this->state_text( $order, $this->orders->find_by_order( $order->get_id() ) ?? $row );
		}

		$order->add_order_note( __( 'Checkout Lift: the customer confirmed this cash on delivery order.', 'checkout-lift-for-woocommerce' ) );

		if ( '1' === (string) $order->get_meta( CodStarter::HELD_META ) && $order->has_status( 'on-hold' ) ) {
			$order->delete_meta_data( CodStarter::HELD_META );
			$order->update_status( 'processing', __( 'Released for fulfilment after the customer confirmed.', 'checkout-lift-for-woocommerce' ) );
		}

		/**
		 * After a customer confirmed a cash on delivery order.
		 *
		 * @since 1.5.0
		 *
		 * @param WC_Order $order The order.
		 */
		do_action( 'scfe_cod_guard_confirmed', $order );

		return '<p>' . esc_html__( 'Thank you. Your order is confirmed and will be prepared for delivery.', 'checkout-lift-for-woocommerce' ) . '</p>';
	}

	/**
	 * The customer cancelled.
	 *
	 * @param WC_Order             $order Order.
	 * @param array<string, mixed> $row   Confirmation row.
	 */
	private function cancel( WC_Order $order, array $row ): string {
		if ( ! $order->has_status( self::CANCELLABLE ) || ! $this->orders->cancel( (int) $row['id'], CodRepository::BY_CUSTOMER ) ) {
			return $this->state_text( $order, $this->orders->find_by_order( $order->get_id() ) ?? $row );
		}

		$order->delete_meta_data( CodStarter::HELD_META );
		// WooCommerce puts the stock back when an order is cancelled.
		$order->update_status( 'cancelled', __( 'Checkout Lift: the customer cancelled this cash on delivery order from the confirmation link.', 'checkout-lift-for-woocommerce' ) );

		return '<p>' . esc_html__( 'Your order has been cancelled. Nothing will be delivered and you owe nothing.', 'checkout-lift-for-woocommerce' ) . '</p>';
	}

	/**
	 * The page with the order and both buttons, or the current state when
	 * there is nothing left to answer.
	 *
	 * @param WC_Order             $order Order.
	 * @param array<string, mixed> $row   Confirmation row.
	 */
	private function page( WC_Order $order, array $row ): string {
		$may_confirm = '' === $row['answer'] && '' === $row['outcome'];
		$may_cancel  = '' === $row['outcome'] && $order->has_status( self::CANCELLABLE );

		if ( ! $may_confirm && ! $may_cancel ) {
			return $this->state_text( $order, $row );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses which question to ask first.
		$intent = isset( $_GET[ self::DO_ARG ] ) ? sanitize_key( wp_unslash( (string) $_GET[ self::DO_ARG ] ) ) : '';
		$html   = '<p>' . sprintf(
			/* translators: 1: order number, 2: order total. */
			esc_html__( 'Order #%1$s, total %2$s, to be paid in cash on delivery.', 'checkout-lift-for-woocommerce' ),
			esc_html( (string) $order->get_order_number() ),
			wp_kses_post( $order->get_formatted_order_total() )
		) . '</p>';

		if ( ! $may_confirm ) {
			$html .= '<p>' . esc_html__( 'You already confirmed this order. You can still cancel it before it is shipped.', 'checkout-lift-for-woocommerce' ) . '</p>';
		} elseif ( self::CANCEL === $intent ) {
			$html .= '<p>' . esc_html__( 'Do you want to cancel this order?', 'checkout-lift-for-woocommerce' ) . '</p>';
		} else {
			$html .= '<p>' . esc_html__( 'Please confirm that you still want this order, so the store can prepare it for delivery.', 'checkout-lift-for-woocommerce' ) . '</p>';
		}

		$html .= '<form method="post" action="' . esc_url( add_query_arg( array() ) ) . '">';

		if ( $may_confirm ) {
			$html .= $this->button( self::CONFIRM, __( 'Confirm my order', 'checkout-lift-for-woocommerce' ), self::CANCEL !== $intent );
		}

		if ( $may_cancel ) {
			$html .= ' ' . $this->button( self::CANCEL, __( 'Cancel my order', 'checkout-lift-for-woocommerce' ), self::CANCEL === $intent || ! $may_confirm );
		}

		return $html . '</form>';
	}

	/**
	 * One submit button.
	 *
	 * @param string $action  Action value.
	 * @param string $label   Button text.
	 * @param bool   $primary Whether it is the main choice.
	 */
	private function button( string $action, string $label, bool $primary ): string {
		return sprintf(
			'<button type="submit" name="%1$s" value="%2$s" class="button%3$s">%4$s</button>',
			esc_attr( self::ACTION_FIELD ),
			esc_attr( $action ),
			$primary ? ' button-primary' : '',
			esc_html( $label )
		);
	}

	/**
	 * Words for an order that cannot be answered any more.
	 *
	 * @param WC_Order             $order Order.
	 * @param array<string, mixed> $row   Confirmation row.
	 */
	private function state_text( WC_Order $order, array $row ): string {
		if ( CodRepository::CANCELLED === $row['outcome'] || $order->has_status( 'cancelled' ) ) {
			$text = __( 'This order has been cancelled.', 'checkout-lift-for-woocommerce' );
		} elseif ( CodRepository::CONFIRMED === $row['answer'] ) {
			$text = __( 'This order is confirmed. To change it now, please contact the store.', 'checkout-lift-for-woocommerce' );
		} else {
			$text = __( 'This order can no longer be changed here. Please contact the store.', 'checkout-lift-for-woocommerce' );
		}

		return '<p>' . esc_html( $text ) . '</p>';
	}

	/**
	 * Whether the link is past its days, counted from when it was sent, or
	 * from the row's last change when no send was recorded.
	 *
	 * @param array<string, mixed> $row Confirmation row.
	 */
	private function expired( array $row ): bool {
		// A send can go out without being recorded as sent; its link then
		// counts from the row's last change, which is its last send attempt
		// or a later step such as flagging the order.
		$from = (string) ( $row['sent_at'] ?? '' );
		$from = '' === $from ? (string) ( $row['updated_at'] ?? '' ) : $from;

		if ( '' === $from ) {
			return false;
		}

		$time = strtotime( $from . ' UTC' );

		return false !== $time && $time + self::LINK_DAYS * DAY_IN_SECONDS < time();
	}

	/**
	 * Show a page and stop.
	 *
	 * @param string $html   Escaped HTML.
	 * @param string $title  Page title.
	 * @param int    $status HTTP status.
	 * @return never
	 */
	private function finish( string $html, string $title, int $status ) {
		wp_die( $html, esc_html( $title ), array( 'response' => $status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
	}
}
