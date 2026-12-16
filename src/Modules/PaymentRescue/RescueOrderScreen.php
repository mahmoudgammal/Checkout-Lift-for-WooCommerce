<?php
/**
 * The payment reminders box on the order screen.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use WC_Order;

/**
 * Shows the reminders of an order that has a rescue and lets a store manager
 * stop the ones not sent yet. Works on the orders screen of either storage.
 */
final class RescueOrderScreen {

	public const STOP_ACTION = 'scfe_stop_payment_reminders';

	/**
	 * Create the order screen box.
	 *
	 * @param RescueRepository $rescues Storage.
	 * @param RescueOutcome    $outcome Final moves.
	 */
	public function __construct(
		private RescueRepository $rescues,
		private RescueOutcome $outcome
	) {
	}

	/**
	 * Add the box when the order being edited has a rescue.
	 *
	 * @param mixed $screen_id     Screen id.
	 * @param mixed $post_or_order Post or order being edited.
	 */
	public function add_box( $screen_id, $post_or_order = null ): void {
		if ( ! in_array( $screen_id, array( 'shop_order', wc_get_page_screen_id( 'shop-order' ) ), true ) ) {
			return;
		}

		$order = $this->order_of( $post_or_order );

		if ( null === $order || null === $this->rescues->find_by_order( $order->get_id() ) ) {
			return;
		}

		add_meta_box(
			'scfe-payment-rescue',
			__( 'Payment reminders', 'checkout-lift-for-woocommerce' ),
			array( $this, 'render' ),
			wc_get_page_screen_id( 'shop-order' ),
			'side',
			'default'
		);
	}

	/**
	 * Print the box.
	 *
	 * @param mixed $post_or_order Post or order being edited.
	 */
	public function render( $post_or_order ): void {
		$order  = $this->order_of( $post_or_order );
		$rescue = null === $order ? null : $this->rescues->find_by_order( $order->get_id() );

		if ( null === $order || null === $rescue ) {
			return;
		}

		echo '<p>' . esc_html( $this->status_words( $rescue ) ) . '</p>';

		$messages = $this->rescues->messages_of( (int) $rescue['id'] );

		if ( array() !== $messages ) {
			echo '<ul>';

			foreach ( $messages as $message ) {
				printf(
					'<li>%1$s</li>',
					esc_html(
						sprintf(
							/* translators: 1: reminder number, 2: its state in words. */
							__( 'Reminder %1$d: %2$s', 'checkout-lift-for-woocommerce' ),
							(int) $message['step'],
							$this->message_words( $message )
						)
					)
				);
			}

			echo '</ul>';
		}

		if ( RescueRepository::ACTIVE !== $rescue['status'] ) {
			return;
		}

		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'   => self::STOP_ACTION,
					'order_id' => $order->get_id(),
				),
				admin_url( 'admin-post.php' )
			),
			self::STOP_ACTION . '_' . $order->get_id()
		);

		printf( '<p><a class="button" href="%1$s">%2$s</a></p>', esc_url( $url ), esc_html__( 'Stop reminders', 'checkout-lift-for-woocommerce' ) );
	}

	/**
	 * Stop an order's reminders from the box's button, then go back to the order.
	 */
	public function handle_stop(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only to name the nonce, which is checked next.
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;

		check_admin_referer( self::STOP_ACTION . '_' . $order_id );

		if ( ! $this->may_edit( $order_id ) ) {
			wp_die( esc_html__( 'You are not allowed to change this order.', 'checkout-lift-for-woocommerce' ), '', array( 'response' => 403 ) );
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			wp_die( esc_html__( 'This order no longer exists.', 'checkout-lift-for-woocommerce' ), '', array( 'response' => 404 ) );
		}

		$this->outcome->stop_by_merchant( $order );

		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}

	/**
	 * Whether the current user may edit this order, as WooCommerce's order screen decides.
	 *
	 * @param int $order_id Order id.
	 */
	private function may_edit( int $order_id ): bool {
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own per-order capability, which its order screen checks.
		return $order_id > 0 && ( current_user_can( 'edit_shop_order', $order_id ) || current_user_can( 'manage_woocommerce' ) );
	}

	/**
	 * The rescue's state in words.
	 *
	 * @param array<string, mixed> $rescue Rescue row.
	 */
	private function status_words( array $rescue ): string {
		switch ( $rescue['status'] ) {
			case RescueRepository::PAID:
				return 1 === (int) $rescue['paid_via_link']
					? __( 'Paid through a reminder link.', 'checkout-lift-for-woocommerce' )
					: __( 'Paid while reminders were active.', 'checkout-lift-for-woocommerce' );
			case RescueRepository::STOPPED:
				return __( 'Stopped. No more reminders will be sent.', 'checkout-lift-for-woocommerce' );
			case RescueRepository::EXPIRED:
				return __( 'Ended: the 7 days after the failed payment have passed.', 'checkout-lift-for-woocommerce' );
			default:
				return __( 'Active: the customer gets reminders to pay for 7 days after the failed payment.', 'checkout-lift-for-woocommerce' );
		}
	}

	/**
	 * A reminder's state in words.
	 *
	 * @param array<string, mixed> $message Reminder row.
	 */
	private function message_words( array $message ): string {
		switch ( $message['status'] ) {
			case RescueRepository::SENT:
				return null === $message['clicked_at']
					? __( 'sent', 'checkout-lift-for-woocommerce' )
					: __( 'sent, link followed', 'checkout-lift-for-woocommerce' );
			case RescueRepository::CANCELLED:
				return __( 'not sent', 'checkout-lift-for-woocommerce' );
			case RescueRepository::FAILED:
				return __( 'could not be sent', 'checkout-lift-for-woocommerce' );
			default:
				/* translators: %s: date and time the reminder is due. */
				return sprintf( __( 'due %s', 'checkout-lift-for-woocommerce' ), $this->local_time( (string) $message['scheduled_at'] ) );
		}
	}

	/**
	 * A stored UTC time in the site's date and time format.
	 *
	 * @param string $utc Database time.
	 */
	private function local_time( string $utc ): string {
		$timestamp = strtotime( $utc . ' UTC' );

		return false === $timestamp ? '' : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * The order behind the screen's post or order object.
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
