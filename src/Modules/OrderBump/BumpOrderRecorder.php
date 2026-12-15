<?php
/**
 * Keeps stored bump revenue in step with orders.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\AttemptRepository;
use WC_Order;

/**
 * Writes a bump's revenue when its order is placed, lowers it when the bump's
 * line is refunded, and removes it with the order or its checkout attempt.
 * A cancelled order's bump is not revenue (owner decision 2026-12-14, the same
 * rule as Pro's net figure): its rows are removed when the order is cancelled
 * and written again, at the time of the change, if the order is reopened.
 *
 * Revenue is stored only for an order placed by a recorded checkout attempt,
 * so it follows the same recording rules as every other figure on the
 * Revenue Analytics screen: a store manager's or an excluded visitor's order
 * is not counted. Orders are read through WooCommerce's order objects only.
 */
final class BumpOrderRecorder {

	private const SWEEP_LIMIT = 500;

	private const CANCELLED = 'cancelled';

	/**
	 * Create the recorder.
	 *
	 * @param BumpOrderAmounts    $amounts  Adds up bump revenue from an order.
	 * @param BumpOrderRepository $rows     Stored bump revenue.
	 * @param AttemptRepository   $attempts Checkout attempts.
	 */
	public function __construct(
		private BumpOrderAmounts $amounts,
		private BumpOrderRepository $rows,
		private AttemptRepository $attempts
	) {
	}

	/**
	 * Record an order placed on the classic checkout.
	 *
	 * @param mixed $order_id Order id.
	 */
	public function from_classic_checkout( $order_id ): void {
		$order = $this->order( $order_id );

		if ( null !== $order ) {
			$this->record( $order );
		}
	}

	/**
	 * Record an order placed through the Store API.
	 *
	 * @param mixed $order Order.
	 */
	public function from_store_api( $order ): void {
		if ( $order instanceof WC_Order ) {
			$this->record( $order );
		}
	}

	/**
	 * Store again what has been refunded of an order's bumps.
	 *
	 * @param mixed $order_id  Order id.
	 * @param mixed $refund_id Refund that fired the hook, read by id because the order's list may lack it; 0 after a deletion.
	 */
	public function refunded( $order_id, $refund_id = 0 ): void {
		$order = $this->order( $order_id );

		if ( null === $order ) {
			return;
		}

		foreach ( $this->amounts->refunded( $order, is_numeric( $refund_id ) ? (int) $refund_id : 0 ) as $bump_id => $refunded ) {
			$this->rows->set_refunded( $order->get_id(), (string) $bump_id, $refunded );
		}
	}

	/**
	 * Store the refunded amounts again after a refund was deleted.
	 *
	 * @param mixed $refund_id Deleted refund id, unused.
	 * @param mixed $order_id  Order id.
	 */
	public function refund_deleted( $refund_id, $order_id ): void {
		unset( $refund_id );

		$this->refunded( $order_id );
	}

	/**
	 * Remove a cancelled order's rows, or write them again when the order leaves
	 * the cancelled status.
	 *
	 * @param mixed  $order_id Order id.
	 * @param string $from     Previous status, without the `wc-` prefix.
	 * @param string $to       New status, without the `wc-` prefix.
	 */
	public function status_changed( $order_id, string $from, string $to ): void {
		if ( self::CANCELLED === $to ) {
			$this->forget( $order_id );
			return;
		}

		if ( self::CANCELLED === $from ) {
			$this->from_classic_checkout( $order_id );
			$this->refunded( $order_id );
		}
	}

	/**
	 * Remove a deleted order's rows.
	 *
	 * @param mixed $order_id Order id.
	 */
	public function forget( $order_id ): void {
		if ( is_numeric( $order_id ) && (int) $order_id > 0 ) {
			$this->rows->delete_for_order( (int) $order_id );
		}
	}

	/**
	 * Remove rows whose checkout attempt retention has removed.
	 */
	public function sweep(): void {
		$this->rows->delete_without_attempt( self::SWEEP_LIMIT );
	}

	/**
	 * Store the revenue of each bump in a placed order.
	 *
	 * @param WC_Order $order Order.
	 */
	private function record( WC_Order $order ): void {
		$amounts = $order->has_status( self::CANCELLED ) ? array() : $this->amounts->placed( $order );

		if ( array() === $amounts ) {
			return;
		}

		$attempt_id = $this->attempts->id_for_order( $order->get_id() );
		$currency   = strtoupper( substr( (string) $order->get_currency(), 0, 3 ) );

		foreach ( $amounts as $bump_id => $amount ) {
			$this->rows->record( $order->get_id(), (string) $bump_id, $attempt_id, $currency, $amount );
		}
	}

	/**
	 * The order under an id, when there is one.
	 *
	 * @param mixed $order_id Order id.
	 */
	private function order( $order_id ): ?WC_Order {
		$order = is_numeric( $order_id ) && function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;

		return $order instanceof WC_Order ? $order : null;
	}
}
