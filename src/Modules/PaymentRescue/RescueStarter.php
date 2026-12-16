<?php
/**
 * Starts a rescue when an order's payment fails.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\SuppressionKey;
use WC_Order;

/**
 * Creates the rescue row and queues its reminders. A second failure of the
 * same order continues the first rescue: nothing restarts and no extra
 * reminder is queued.
 */
final class RescueStarter {

	/**
	 * How long reminders may go after the failure.
	 */
	public const WINDOW_SECONDS = 7 * DAY_IN_SECONDS;

	/**
	 * Reminder numbers an add-on may queue.
	 */
	private const MAX_STEP = 3;

	/**
	 * Create the starter.
	 *
	 * @param RescueRepository  $rescues     Storage.
	 * @param RescueEligibility $eligibility Rules.
	 * @param RescueSettings    $settings    Merchant settings.
	 * @param SuppressionKey    $key         Keyed hash of addresses.
	 */
	public function __construct(
		private RescueRepository $rescues,
		private RescueEligibility $eligibility,
		private RescueSettings $settings,
		private SuppressionKey $key
	) {
	}

	/**
	 * Start a rescue for an order that moved to failed.
	 *
	 * @param int|mixed $order_id Order id from `woocommerce_order_status_failed`.
	 * @param mixed     $order    Order object, when WooCommerce passes it.
	 */
	public function start( $order_id, $order = null ): void {
		if ( ! $this->settings->active() ) {
			return;
		}

		$order = $order instanceof WC_Order ? $order : wc_get_order( (int) $order_id );

		if ( ! $order instanceof WC_Order || '' !== $this->eligibility->to_start( $order ) ) {
			return;
		}

		$failed_at = time();
		$expires   = $failed_at + self::WINDOW_SECONDS;
		$rescue_id = $this->rescues->start(
			array(
				'order_id'       => $order->get_id(),
				'email_hash'     => $this->key->email_hash( (string) $order->get_billing_email() ),
				'currency'       => (string) $order->get_currency(),
				'order_total'    => wc_format_decimal( $order->get_total(), 4 ),
				'payment_method' => substr( (string) $order->get_payment_method(), 0, 64 ),
				'failed_at'      => gmdate( 'Y-m-d H:i:s', $failed_at ),
				'expires_at'     => gmdate( 'Y-m-d H:i:s', $expires ),
			)
		);

		if ( $rescue_id < 1 ) {
			return;
		}

		foreach ( $this->steps( $order ) as $step => $minutes ) {
			$due = $failed_at + $minutes * MINUTE_IN_SECONDS;

			if ( $due < $expires ) {
				$this->rescues->schedule( $rescue_id, $step, gmdate( 'Y-m-d H:i:s', $due ) );
			}
		}
	}

	/**
	 * Minutes after the failure that each reminder is due, by reminder number.
	 *
	 * @param WC_Order $order Failed order.
	 * @return array<int, int>
	 */
	private function steps( WC_Order $order ): array {
		/**
		 * Filter the reminders queued for a failed order.
		 *
		 * Lite queues reminder 1. Keys are reminder numbers from 1 to 3, values
		 * the minutes after the failure. A reminder due after the 7-day window,
		 * or not later than the reminder before it, is not queued.
		 *
		 * @since 1.4.3
		 *
		 * @param array<int, int> $steps Minutes after the failure, by reminder number.
		 * @param WC_Order        $order The failed order.
		 */
		$steps = apply_filters( 'scfe_payment_rescue_messages', array( 1 => $this->settings->delay_minutes() ), $order );
		$valid = array();

		foreach ( is_array( $steps ) ? $steps : array() as $step => $minutes ) {
			if ( is_int( $step ) && $step >= 1 && $step <= self::MAX_STEP && is_numeric( $minutes ) && (int) $minutes >= 0 ) {
				$valid[ $step ] = (int) $minutes;
			}
		}

		return self::in_order( $valid );
	}

	/**
	 * Keep each reminder only when it comes after the one before it, so their
	 * numbers and their times agree.
	 *
	 * @param array<int, int> $steps Minutes after the failure, by reminder number.
	 * @return array<int, int>
	 */
	private static function in_order( array $steps ): array {
		ksort( $steps );

		$kept = array();
		$last = -1;

		foreach ( $steps as $step => $minutes ) {
			if ( $minutes > $last ) {
				$kept[ $step ] = $minutes;
				$last          = $minutes;
			}
		}

		return $kept;
	}
}
