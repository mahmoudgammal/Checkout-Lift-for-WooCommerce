<?php
/**
 * How a rescue ends.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\SuppressionKey;
use WC_Order;

/**
 * Moves a rescue to paid or stopped when the order, the customer or the
 * merchant settles it, and stops reminders a customer no longer needs.
 *
 * These hooks run whether reminders are on or off, so rescues already
 * started stay correct and links already sent keep their meaning.
 */
final class RescueOutcome {

	/**
	 * Stop reasons stored on a rescue.
	 */
	public const MERCHANT = 'merchant';

	public const DELETED = 'deleted';

	public const INELIGIBLE = 'ineligible';

	public const SEND_FAILED = 'send_failed';

	/**
	 * Create the outcome handler.
	 *
	 * @param RescueRepository $rescues Storage.
	 * @param RescueNotes      $notes   Order notes.
	 * @param SuppressionKey   $key     Keyed hash of addresses.
	 */
	public function __construct(
		private RescueRepository $rescues,
		private RescueNotes $notes,
		private SuppressionKey $key
	) {
	}

	/**
	 * React to an order status change.
	 *
	 * @param int|mixed $order_id Order id.
	 * @param mixed     $from     Previous status.
	 * @param mixed     $to       New status.
	 * @param mixed     $order    Order object.
	 */
	public function status_changed( $order_id, $from, $to, $order = null ): void {
		unset( $from );

		$order = $order instanceof WC_Order ? $order : wc_get_order( (int) $order_id );

		if ( ! $order instanceof WC_Order || ! is_string( $to ) ) {
			return;
		}

		if ( in_array( $to, wc_get_is_paid_statuses(), true ) ) {
			$this->paid( $order );

			return;
		}

		if ( in_array( $to, array( RescueEligibility::CANCELLED, RescueEligibility::REFUNDED ), true ) ) {
			$this->stop_order( $order, $to );
		}
	}

	/**
	 * Stop the reminders of an order being trashed or deleted.
	 *
	 * @param int|mixed $order_id Order id.
	 */
	public function order_removed( $order_id ): void {
		$rescue = $this->rescues->find_by_order( (int) $order_id );

		if ( null !== $rescue ) {
			$this->rescues->stop( (int) $rescue['id'], self::DELETED );
		}
	}

	/**
	 * Stop the reminders of an order post being trashed or deleted, when orders are stored as posts.
	 *
	 * @param int|mixed $post_id Post id.
	 */
	public function post_removed( $post_id ): void {
		if ( in_array( get_post_type( (int) $post_id ), array( 'shop_order', 'shop_order_placehold' ), true ) ) {
			$this->order_removed( $post_id );
		}
	}

	/**
	 * Stop every active rescue of an address that unsubscribed, except those
	 * another channel carries (owner decision 2026-12-19).
	 *
	 * @param mixed $email_hash Keyed hash of the address.
	 */
	public function unsubscribed( $email_hash ): void {
		if ( ! is_string( $email_hash ) ) {
			return;
		}

		foreach ( $this->rescues->active_for_email( $email_hash ) as $rescue ) {
			$order = wc_get_order( (int) $rescue['order_id'] );

			// Another channel keeps the reminders; the worker skips their emails.
			if ( $order instanceof WC_Order && RescueEligibility::other_channel( $order ) ) {
				continue;
			}

			$this->stop( $rescue, RescueEligibility::UNSUBSCRIBED );
		}
	}

	/**
	 * Stop the reminders of an order at a store manager's request.
	 *
	 * @param WC_Order $order Order.
	 * @return bool Whether active reminders were stopped.
	 */
	public function stop_by_merchant( WC_Order $order ): bool {
		return $this->stop_order( $order, self::MERCHANT );
	}

	/**
	 * Stop a rescue for a reason and say so on its order.
	 *
	 * @param array<string, mixed> $rescue Rescue row with `id` and `order_id`.
	 * @param string               $reason Why.
	 * @return bool Whether this call stopped it.
	 */
	public function stop( array $rescue, string $reason ): bool {
		$stored  = in_array( $reason, array( self::MERCHANT, RescueEligibility::UNSUBSCRIBED, RescueEligibility::CANCELLED, RescueEligibility::REFUNDED, self::DELETED, RescueEligibility::PAID_ELSEWHERE ), true ) ? $reason : self::INELIGIBLE;
		$stopped = $this->rescues->stop( (int) $rescue['id'], $stored );
		$order   = $stopped ? wc_get_order( (int) $rescue['order_id'] ) : false;

		if ( $order instanceof WC_Order ) {
			$this->notes->stopped( $order, $reason );
		}

		return $stopped;
	}

	/**
	 * An order reached a paid status: settle its own rescue, then stop the
	 * reminders of earlier failed orders from the same address, which this
	 * payment makes pointless. Those orders keep their status and are not
	 * counted as rescued.
	 *
	 * @param WC_Order $order Paid order.
	 */
	public function paid( WC_Order $order ): void {
		$own = $this->rescues->find_by_order( $order->get_id() );

		if ( null !== $own && $this->rescues->mark_paid( (int) $own['id'] ) && $this->reminded( (int) $own['id'] ) ) {
			$settled  = $this->rescues->find( (int) $own['id'] );
			$via_link = 1 === (int) ( $settled['paid_via_link'] ?? 0 );

			/**
			 * Fires when a failed order is paid inside its window after at least
			 * one payment reminder was sent. An order paid before its first
			 * reminder went out does not fire it.
			 *
			 * @since 1.4.3
			 *
			 * @param WC_Order $order    The paid order.
			 * @param bool     $via_link Whether a reminder link was followed before the payment.
			 */
			do_action( 'scfe_payment_rescue_paid', $order, $via_link );
		}

		$email   = (string) $order->get_billing_email();
		$created = $order->get_date_created();

		if ( ! is_email( $email ) || null === $created || ! $this->rescues->any_active() ) {
			return;
		}

		foreach ( $this->rescues->active_for_email( $this->key->email_hash( $email ), gmdate( 'Y-m-d H:i:s', $created->getTimestamp() ) ) as $rescue ) {
			if ( (int) $rescue['order_id'] !== $order->get_id() ) {
				$this->stop( $rescue, RescueEligibility::PAID_ELSEWHERE );
			}
		}
	}

	/**
	 * Whether at least one reminder of a rescue was sent.
	 *
	 * @param int $rescue_id Rescue.
	 */
	private function reminded( int $rescue_id ): bool {
		return in_array( RescueRepository::SENT, array_column( $this->rescues->messages_of( $rescue_id ), 'status' ), true );
	}

	/**
	 * Stop an order's active rescue, if it has one.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $reason Why.
	 */
	private function stop_order( WC_Order $order, string $reason ): bool {
		$rescue = $this->rescues->find_by_order( $order->get_id() );

		return null !== $rescue && RescueRepository::ACTIVE === $rescue['status'] && $this->stop( $rescue, $reason );
	}
}
