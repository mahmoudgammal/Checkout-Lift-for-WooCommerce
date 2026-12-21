<?php
/**
 * Follow what became of a cash on delivery order.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

/**
 * Completed means delivered and paid; the returned status, or one the
 * merchant counts as a return, means the parcel came back; cancelled by the
 * store means it never left. Refunded counts as cancelled by the store
 * (owner decision, 2026-12-19); an order already delivered or returned keeps
 * that outcome. A customer's own cancellation is recorded by
 * the link before the status changes, so it is not overwritten here.
 */
final class CodOutcome {

	/**
	 * Create the outcome tracker.
	 *
	 * @param CodRepository $orders   Confirmation rows.
	 * @param CodSettings   $settings Merchant settings.
	 */
	public function __construct(
		private CodRepository $orders,
		private CodSettings $settings
	) {
	}

	/**
	 * `woocommerce_order_status_changed`.
	 *
	 * @param mixed $order_id Order ID.
	 * @param mixed $from     Old status.
	 * @param mixed $to       New status.
	 */
	public function status_changed( $order_id, $from, $to ): void {
		$to  = (string) $to;
		$row = $this->orders->find_by_order( (int) $order_id );

		if ( null === $row ) {
			return;
		}

		if ( 'completed' === $to ) {
			$this->orders->set_outcome( (int) $row['id'], CodRepository::DELIVERED );

			return;
		}

		if ( 'cancelled' === $to || 'refunded' === $to ) {
			$this->orders->cancel( (int) $row['id'], CodRepository::BY_STORE );

			return;
		}

		if ( ( ReturnedStatus::SLUG === $to || in_array( $to, $this->settings->return_statuses(), true ) ) && $this->orders->set_outcome( (int) $row['id'], CodRepository::RETURNED ) ) {
			/**
			 * After a cash on delivery order was marked as returned.
			 *
			 * @since 1.5.0
			 *
			 * @param array<string, mixed> $row The confirmation row, with its email and phone codes.
			 */
			do_action( 'scfe_cod_guard_returned', $row );
		}
	}

	/**
	 * `scfe_cod_guard_order_total_changed`: an extension added to the order
	 * after checkout, so the report's value follows its new total.
	 *
	 * @param mixed $order The order.
	 */
	public function total_changed( $order ): void {
		if ( $order instanceof \WC_Order ) {
			$this->orders->set_order_total( $order->get_id(), (string) wc_format_decimal( (string) $order->get_total(), 4 ) );
		}
	}

	/**
	 * `woocommerce_before_delete_order`: a deleted order leaves no row.
	 *
	 * @param mixed $order_id Order ID.
	 */
	public function order_deleted( $order_id ): void {
		$this->orders->delete_for_order( (int) $order_id );
	}

	/**
	 * `before_delete_post`, for stores that keep orders as posts.
	 *
	 * @param mixed $post_id Post ID.
	 */
	public function post_deleted( $post_id ): void {
		if ( 'shop_order' === get_post_type( (int) $post_id ) ) {
			$this->orders->delete_for_order( (int) $post_id );
		}
	}
}
