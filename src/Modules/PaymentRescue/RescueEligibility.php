<?php
/**
 * Whether a failed order may get a payment reminder.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\UnsubscribeList;
use DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\RecordingPolicy;
use WC_Order;

/**
 * One place that answers "may this order get a reminder now?", when a rescue
 * starts and again before every send. An empty answer means yes; otherwise
 * the answer is the reason.
 */
final class RescueEligibility {

	public const NOT_FAILED_NOW = 'not_failed_now';

	public const NOT_CHECKOUT = 'not_checkout';

	public const OFFLINE_METHOD = 'offline_method';

	public const NO_EMAIL = 'no_email';

	public const UNSUBSCRIBED = 'unsubscribed';

	public const EXPIRED = 'expired';

	public const PAID = 'paid';

	public const PAID_ELSEWHERE = 'paid_elsewhere';

	public const ITEM_UNAVAILABLE = 'item_unavailable';

	public const TEST_ORDER = 'test_order';

	public const CANCELLED = 'cancelled';

	public const REFUNDED = 'refunded';

	public const OTHER_STATUS = 'other_status';

	/**
	 * Where an order must come from: WooCommerce's own checkouts.
	 */
	private const CHECKOUT_SOURCES = array( 'checkout', 'store-api' );

	/**
	 * Payment methods a reminder cannot help: the customer pays later by
	 * themselves, so a "payment failed" message would be wrong.
	 */
	private const OFFLINE_METHODS = array( 'cod', 'bacs', 'cheque' );

	/**
	 * Create the rules.
	 *
	 * @param UnsubscribeList $unsubscribes Addresses that asked for no more emails.
	 * @param RescueItems     $items        Stock rules of the order-pay page.
	 * @param RecordingPolicy $policy       Test-order detection.
	 */
	public function __construct(
		private UnsubscribeList $unsubscribes,
		private RescueItems $items,
		private RecordingPolicy $policy
	) {
	}

	/**
	 * Whether a rescue may start for an order that just failed.
	 *
	 * @param WC_Order $order Order.
	 * @return string Empty when it may, else the reason.
	 */
	public function to_start( WC_Order $order ): string {
		if ( ! $order->has_status( 'failed' ) ) {
			return self::NOT_FAILED_NOW;
		}

		return $this->order_rules( $order );
	}

	/**
	 * Whether a reminder of an active rescue may go now.
	 *
	 * @param WC_Order             $order  Order.
	 * @param array<string, mixed> $rescue Its rescue row.
	 * @return string Empty when it may, else the reason.
	 */
	public function to_send( WC_Order $order, array $rescue ): string {
		if ( (string) ( $rescue['expires_at'] ?? '' ) <= gmdate( 'Y-m-d H:i:s' ) ) {
			return self::EXPIRED;
		}

		$status = $this->status_reason( $order );

		if ( '' !== $status ) {
			return $status;
		}

		$reason = $this->order_rules( $order );

		if ( '' !== $reason ) {
			return $reason;
		}

		if ( $this->paid_elsewhere( $order, (string) ( $rescue['failed_at'] ?? '' ) ) ) {
			return self::PAID_ELSEWHERE;
		}

		return $this->items->payable( $order ) ? '' : self::ITEM_UNAVAILABLE;
	}

	/**
	 * Whether a reason only skips this reminder, leaving later ones free to go.
	 *
	 * @param string $reason Reason from to_send().
	 */
	public static function is_passing( string $reason ): bool {
		return in_array( $reason, array( self::NOT_FAILED_NOW, self::ITEM_UNAVAILABLE ), true );
	}

	/**
	 * The payment methods that never get a reminder.
	 *
	 * @return list<string>
	 */
	public static function offline_methods(): array {
		/**
		 * Filter the payment methods whose failed orders never get a payment reminder.
		 *
		 * @since 1.4.3
		 *
		 * @param list<string> $methods Gateway ids. Default cod, bacs, cheque.
		 */
		$methods = apply_filters( 'scfe_payment_rescue_offline_methods', self::OFFLINE_METHODS );

		return array_values( array_filter( is_array( $methods ) ? $methods : self::OFFLINE_METHODS, 'is_string' ) );
	}

	/**
	 * Why the order's status, other than failed, rules a reminder out.
	 *
	 * @param WC_Order $order Order.
	 */
	private function status_reason( WC_Order $order ): string {
		if ( $order->has_status( 'failed' ) ) {
			return '';
		}

		if ( $order->has_status( 'pending' ) ) {
			return self::NOT_FAILED_NOW;
		}

		if ( $order->has_status( wc_get_is_paid_statuses() ) ) {
			return self::PAID;
		}

		if ( $order->has_status( 'cancelled' ) ) {
			return self::CANCELLED;
		}

		return $order->has_status( 'refunded' ) ? self::REFUNDED : self::OTHER_STATUS;
	}

	/**
	 * Rules that depend only on the order and its customer.
	 *
	 * @param WC_Order $order Order.
	 */
	private function order_rules( WC_Order $order ): string {
		if ( ! in_array( (string) $order->get_created_via(), self::CHECKOUT_SOURCES, true ) ) {
			return self::NOT_CHECKOUT;
		}

		if ( in_array( (string) $order->get_payment_method(), self::offline_methods(), true ) ) {
			return self::OFFLINE_METHOD;
		}

		$email = (string) $order->get_billing_email();

		if ( ! is_email( $email ) ) {
			return self::NO_EMAIL;
		}

		if ( ! $this->may_email( $order ) && ! self::other_channel( $order ) ) {
			return self::UNSUBSCRIBED;
		}

		return $this->policy->is_test_order( $order ) ? self::TEST_ORDER : '';
	}

	/**
	 * Whether the order's billing address may still get reminder emails.
	 *
	 * @param WC_Order $order Order.
	 */
	public function may_email( WC_Order $order ): bool {
		return ! $this->unsubscribes->excludes( (string) $order->get_billing_email() );
	}

	/**
	 * Whether a channel other than email can carry the order's reminders, so
	 * an email unsubscribe leaves them running on that channel.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function other_channel( WC_Order $order ): bool {
		/**
		 * Filters whether a channel other than email can carry this order's
		 * payment reminders. An email unsubscribe stops only the emails then.
		 *
		 * @since 1.5.0
		 *
		 * @param bool     $other False when only email can carry them.
		 * @param WC_Order $order Order whose payment failed.
		 */
		return true === apply_filters( 'scfe_payment_rescue_other_channel', false, $order );
	}

	/**
	 * Whether another order from the same address was paid since the failure.
	 *
	 * @param WC_Order $order     Failed order.
	 * @param string   $failed_at UTC time of the failure.
	 */
	private function paid_elsewhere( WC_Order $order, string $failed_at ): bool {
		$since = strtotime( $failed_at . ' UTC' );

		if ( false === $since ) {
			return false;
		}

		$paid = wc_get_orders(
			array(
				'billing_email' => (string) $order->get_billing_email(),
				'status'        => wc_get_is_paid_statuses(),
				'date_paid'     => '>' . $since,
				'type'          => 'shop_order',
				'limit'         => 1,
				'return'        => 'ids',
			)
		);

		// The failed order itself is never among them: it is checked only while its status is failed.
		return is_array( $paid ) && array() !== $paid;
	}
}
