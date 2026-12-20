<?php
/**
 * The confirmation box on the order screen.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

use WC_Order;

/**
 * Tells the merchant whether the customer confirmed, cancelled, or did not
 * answer in time, on both the HPOS and the posts order screen, and offers
 * to send the request again while nobody answered.
 */
final class CodOrderScreen {

	/**
	 * Create the box.
	 *
	 * @param CodRepository $orders Confirmation rows.
	 * @param CodResend     $resend Sending again.
	 */
	public function __construct( private CodRepository $orders, private CodResend $resend ) {
	}

	/**
	 * `add_meta_boxes`: only on an order that asked for confirmation.
	 *
	 * @param mixed $screen_id     Screen ID.
	 * @param mixed $post_or_order Post or order.
	 */
	public function add_box( $screen_id, $post_or_order = null ): void {
		if ( ! in_array( $screen_id, array( 'shop_order', wc_get_page_screen_id( 'shop-order' ) ), true ) ) {
			return;
		}

		$order = $this->order_of( $post_or_order );

		if ( null === $order || null === $this->orders->find_by_order( $order->get_id() ) ) {
			return;
		}

		add_meta_box(
			'scfe-cod-guard',
			__( 'Cash on delivery confirmation', 'checkout-lift-for-woocommerce' ),
			array( $this, 'render' ),
			wc_get_page_screen_id( 'shop-order' ),
			'side',
			'default'
		);
	}

	/**
	 * Box content.
	 *
	 * @param mixed $post_or_order Post or order.
	 */
	public function render( $post_or_order ): void {
		$order = $this->order_of( $post_or_order );
		$row   = null === $order ? null : $this->orders->find_by_order( $order->get_id() );

		if ( null === $order || null === $row ) {
			return;
		}

		echo '<p>' . esc_html( $this->words( $row ) ) . '</p>';

		$this->render_resend( $order, $row );
	}

	/**
	 * The result of the last resend, and the button or why it is not offered.
	 *
	 * @param WC_Order             $order Order.
	 * @param array<string, mixed> $row   Confirmation row.
	 */
	private function render_resend( WC_Order $order, array $row ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which fixed message to show after the redirect.
		$result = isset( $_GET[ CodResend::RESULT_ARG ] ) ? sanitize_key( wp_unslash( (string) $_GET[ CodResend::RESULT_ARG ] ) ) : '';
		$notice = $this->result_words( $result );

		if ( '' !== $notice ) {
			echo '<p><strong>' . esc_html( $notice ) . '</strong></p>';
		}

		$count = $this->resend->count( $order );

		if ( $count > 0 ) {
			/* translators: 1: times sent again, 2: most times allowed. */
			echo '<p>' . esc_html( sprintf( __( 'Sent again %1$d of %2$d times.', 'checkout-lift-for-woocommerce' ), $count, CodResend::MAX_RESENDS ) ) . '</p>';
		}

		$refusal = $this->resend->refusal( $order, $row );

		if ( CodResend::WAIT === $refusal ) {
			/* translators: %s: date and time. */
			echo '<p>' . esc_html( sprintf( __( 'You can send the request again after %s.', 'checkout-lift-for-woocommerce' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $this->resend->next_time( $order ) ) ) ) . '</p>';
		}

		if ( '' === $refusal ) {
			printf( '<p><a class="button" href="%1$s">%2$s</a></p>', esc_url( $this->resend->url( $order ) ), esc_html__( 'Send the request again', 'checkout-lift-for-woocommerce' ) );
		}
	}

	/**
	 * Words for a resend result.
	 *
	 * @param string $result Result from the redirect.
	 */
	private function result_words( string $result ): string {
		switch ( $result ) {
			case CodResend::SENT:
				return __( 'The request was sent again with a new link. The old link no longer works.', 'checkout-lift-for-woocommerce' );
			case CodResend::QUEUED:
				return __( 'The request could not be sent right now. It will be tried again within 15 minutes.', 'checkout-lift-for-woocommerce' );
			case CodResend::WAIT:
				return __( 'The request was sent again less than an hour ago. Try again later.', 'checkout-lift-for-woocommerce' );
			case CodResend::LIMIT:
				return __( 'The request was already sent again 3 times for this order.', 'checkout-lift-for-woocommerce' );
			case CodResend::CLOSED:
				return __( 'The customer already answered, or the order is closed, so nothing was sent.', 'checkout-lift-for-woocommerce' );
			default:
				return '';
		}
	}

	/**
	 * The state in words.
	 *
	 * @param array<string, mixed> $row Confirmation row.
	 */
	private function words( array $row ): string {
		switch ( CodState::of( $row ) ) {
			case CodState::RETURNED:
				return __( 'Returned: the parcel came back.', 'checkout-lift-for-woocommerce' );
			case CodState::DELIVERED:
				return __( 'Delivered.', 'checkout-lift-for-woocommerce' );
			case CodState::CANCELLED_BY_CUSTOMER:
				return __( 'Cancelled by the customer from the confirmation link.', 'checkout-lift-for-woocommerce' );
			case CodState::CANCELLED:
				return __( 'Cancelled.', 'checkout-lift-for-woocommerce' );
			case CodState::CONFIRMED:
				/* translators: %s: date and time. */
				return sprintf( __( 'Confirmed by the customer on %s.', 'checkout-lift-for-woocommerce' ), $this->local_time( (string) $row['answered_at'] ) );
			case CodState::UNCONFIRMED:
				return __( 'Not confirmed in time. Check with the customer before shipping.', 'checkout-lift-for-woocommerce' );
			case CodState::NOT_SENT:
				return __( 'The request to confirm could not be sent.', 'checkout-lift-for-woocommerce' );
			case CodState::SENDING:
				return __( 'Waiting to send the request to confirm.', 'checkout-lift-for-woocommerce' );
			default:
				/* translators: %s: date and time. */
				return sprintf( __( 'Waiting for the customer to confirm, until %s.', 'checkout-lift-for-woocommerce' ), $this->local_time( (string) $row['due_at'] ) );
		}
	}

	/**
	 * A UTC time in the site's format and zone.
	 *
	 * @param string $utc MySQL UTC time.
	 */
	private function local_time( string $utc ): string {
		$timestamp = strtotime( $utc . ' UTC' );

		return false === $timestamp ? '' : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * The order behind a post or order.
	 *
	 * @param mixed $post_or_order Post or order.
	 */
	private function order_of( $post_or_order ): ?WC_Order {
		if ( $post_or_order instanceof WC_Order ) {
			return $post_or_order;
		}

		$order = $post_or_order instanceof \WP_Post ? wc_get_order( $post_or_order->ID ) : false;

		return $order instanceof WC_Order ? $order : null;
	}
}
