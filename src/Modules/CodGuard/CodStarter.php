<?php
/**
 * Start a confirmation when a cash on delivery order is placed.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

use WC_Order;

/**
 * Both checkouts fire their "order processed" action before the gateway
 * takes payment, so the row exists when the cash on delivery gateway asks
 * which status to give the order. The request goes out from a cron event
 * scheduled for now, so placing the order does not wait for the email.
 */
final class CodStarter {

	public const GATEWAY = 'cod';

	public const HELD_META = '_scfe_cod_held';

	/**
	 * Create the starter.
	 *
	 * @param CodRepository $orders   Confirmation rows.
	 * @param CodSettings   $settings Merchant settings.
	 * @param CodIdentity   $identity Keyed codes.
	 */
	public function __construct(
		private CodRepository $orders,
		private CodSettings $settings,
		private CodIdentity $identity
	) {
	}

	/**
	 * Classic checkout: `woocommerce_checkout_order_processed`.
	 *
	 * @param mixed $order_id Order ID.
	 * @param mixed $posted   Posted checkout data, unused.
	 * @param mixed $order    Order.
	 */
	public function classic( $order_id, $posted = null, $order = null ): void {
		$this->start( $order instanceof WC_Order ? $order : wc_get_order( (int) $order_id ) );
	}

	/**
	 * Block checkout: `woocommerce_store_api_checkout_order_processed`.
	 *
	 * @param mixed $order Order.
	 */
	public function blocks( $order ): void {
		$this->start( $order );
	}

	/**
	 * Order-pay page: an order paid there by cash on delivery fires neither
	 * checkout hook on the classic page, so it is started as the gateway
	 * takes it. Runs before `hold_status()` on the same filter; a row that
	 * exists already (the Store API pay route fires its hook) is kept.
	 * Filter `woocommerce_cod_process_payment_order_status`.
	 *
	 * @param mixed $status Status WooCommerce chose, returned unchanged.
	 * @param mixed $order  Order.
	 * @return mixed
	 */
	public function pay_page( $status, $order = null ) {
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) {
			$this->start( $order );
		}

		return $status;
	}

	/**
	 * With hold on, keep a new order waiting for confirmation on hold
	 * instead of processing. Filter `woocommerce_cod_process_payment_order_status`.
	 *
	 * @param mixed $status Status WooCommerce chose.
	 * @param mixed $order  Order.
	 * @return mixed
	 */
	public function hold_status( $status, $order = null ) {
		if ( 'processing' !== $status || ! $order instanceof WC_Order || ! $this->settings->hold() || ! $this->orders->awaiting( $order->get_id() ) ) {
			return $status;
		}

		// Saved with the status change the gateway makes next.
		$order->update_meta_data( self::HELD_META, '1' );

		return 'on-hold';
	}

	/**
	 * Store the row and schedule the request.
	 *
	 * @param mixed $order Order.
	 */
	private function start( $order ): void {
		if ( ! $order instanceof WC_Order || ! $this->settings->enabled() || self::GATEWAY !== $order->get_payment_method() ) {
			return;
		}

		$email_hash = $this->identity->email( (string) $order->get_billing_email() );

		/**
		 * Whether this cash on delivery order asks its customer to confirm.
		 *
		 * @since 1.5.0
		 *
		 * @param bool     $needs Whether to ask. True by default.
		 * @param WC_Order $order The new order.
		 */
		if ( '' === $email_hash || true !== apply_filters( 'scfe_cod_guard_needs_confirmation', true, $order ) ) {
			return;
		}

		$started = $this->orders->start(
			array(
				'order_id'    => $order->get_id(),
				'email_hash'  => $email_hash,
				'phone_hash'  => $this->identity->phone( (string) $order->get_billing_phone() ),
				'currency'    => (string) $order->get_currency(),
				'order_total' => wc_format_decimal( (string) $order->get_total(), 4 ),
				'due_at'      => gmdate( 'Y-m-d H:i:s', time() + $this->settings->confirm_hours() * HOUR_IN_SECONDS ),
			)
		);

		if ( $started ) {
			wp_schedule_single_event( time(), CodWorker::SEND_HOOK, array( $order->get_id() ) );
		}
	}
}
