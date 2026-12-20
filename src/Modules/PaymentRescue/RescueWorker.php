<?php
/**
 * Sends due payment reminders.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\ModuleScheduleHooks;
use WC_Order;

/**
 * Runs every 15 minutes while reminders are on. Each due reminder is leased,
 * checked again, marked as sending, mailed, then recorded; a reminder whose
 * send was never confirmed is failed, never sent twice.
 */
final class RescueWorker {

	public const HOOK = ModuleScheduleHooks::PAYMENT_RESCUE;

	/**
	 * Schedule name, shared with cart tracking.
	 */
	public const SCHEDULE = 'scfe_recovery_fifteen_minutes';

	/**
	 * Reminders sent in one run at most.
	 */
	private const BATCH = 25;

	/**
	 * Create the worker.
	 *
	 * @param RescueRepository  $rescues     Storage.
	 * @param RescueEligibility $eligibility Rules.
	 * @param RescueMailer      $mailer      Mailer.
	 * @param RescueLink        $link        Link tokens.
	 * @param RescueOutcome     $outcome     Final moves.
	 * @param RescueNotes       $notes       Order notes.
	 * @param RescueSettings    $settings    Merchant settings.
	 */
	public function __construct(
		private RescueRepository $rescues,
		private RescueEligibility $eligibility,
		private RescueMailer $mailer,
		private RescueLink $link,
		private RescueOutcome $outcome,
		private RescueNotes $notes,
		private RescueSettings $settings
	) {
	}

	/**
	 * Add the 15-minute schedule when cart tracking has not added it.
	 *
	 * @param mixed $schedules Cron schedules.
	 * @return mixed
	 */
	public static function add_schedule( $schedules ) {
		if ( is_array( $schedules ) && ! isset( $schedules[ self::SCHEDULE ] ) ) {
			$schedules[ self::SCHEDULE ] = array(
				'interval' => 15 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every 15 minutes', 'checkout-lift-for-woocommerce' ),
			);
		}

		return $schedules;
	}

	/**
	 * Keep the timer in step with the switch: running while reminders are on, gone while off.
	 */
	public function sync_schedule(): void {
		$next   = wp_next_scheduled( self::HOOK );
		$active = $this->settings->active();

		if ( $active && false === $next ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::SCHEDULE, self::HOOK );
		} elseif ( ! $active && false !== $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Send the reminders that are due.
	 */
	public function run(): void {
		if ( ! $this->settings->active() ) {
			return;
		}

		$this->rescues->fail_unconfirmed();
		$this->rescues->expire_due();

		foreach ( $this->rescues->due( self::BATCH ) as $message ) {
			$this->deliver( $message );
		}
	}

	/**
	 * Check and send one due reminder.
	 *
	 * @param array<string, mixed> $message Reminder row.
	 */
	private function deliver( array $message ): void {
		$message_id = (int) $message['id'];
		$step       = (int) $message['step'];

		if ( ! $this->rescues->claim( $message_id ) ) {
			return;
		}

		$rescue = $this->rescues->find( (int) $message['rescue_id'] );

		if ( null === $rescue || RescueRepository::ACTIVE !== $rescue['status'] ) {
			$this->rescues->cancel_message( $message_id, 'not_active' );

			return;
		}

		$order = wc_get_order( (int) $rescue['order_id'] );

		if ( ! $order instanceof WC_Order ) {
			$this->rescues->stop( (int) $rescue['id'], RescueOutcome::DELETED );

			return;
		}

		$reason = $this->eligibility->to_send( $order, $rescue );

		if ( '' !== $reason ) {
			$this->hold( $order, $rescue, $message_id, $step, $reason );

			return;
		}

		$token = $this->link->new_token();

		if ( ! $this->rescues->mark_sending( $message_id, $this->link->hash( $token ) ) ) {
			return;
		}

		$attempt = (int) $message['attempts'] + 1;

		/**
		 * Filters whether the reminder was delivered by another channel.
		 *
		 * Return null to send the email as usual, or whether the reminder
		 * left by another channel. A false result is retried like a failed
		 * email, and on the last attempt the email is the caller's to send.
		 *
		 * @since 1.4.3
		 *
		 * @param bool|null $delivered Null until a channel takes the reminder.
		 * @param WC_Order  $order     Order whose payment failed.
		 * @param int       $step      Reminder number, from 1.
		 * @param string    $token     Link token for this reminder.
		 * @param bool      $last      Whether this is the last attempt.
		 */
		$delivered = apply_filters( 'scfe_payment_rescue_deliver', null, $order, $step, $token, $attempt >= RescueRepository::MAX_ATTEMPTS );
		$by_email  = ! is_bool( $delivered );

		if ( $by_email && ! $this->eligibility->may_email( $order ) ) {
			// Unsubscribed from email, kept for another channel that did not take this one.
			if ( $this->rescues->cancel_message( $message_id, RescueEligibility::UNSUBSCRIBED ) ) {
				$this->notes->cancelled( $order, $step, RescueEligibility::UNSUBSCRIBED );
			}

			return;
		}

		$sent = $by_email ? $this->mailer->send( $order, $step, $token ) : $delivered;

		if ( $sent ) {
			$this->rescues->mark_sent( $message_id );
			$this->notes->sent( $order, $step );

			return;
		}

		if ( $this->rescues->record_send_failure( $message_id, $attempt, $by_email ? 'wp_mail_failed' : 'channel_failed' ) ) {
			$this->notes->cancelled( $order, $step, RescueOutcome::SEND_FAILED );
		}
	}

	/**
	 * Act on a reason not to send: skip this reminder, or settle the rescue.
	 *
	 * @param WC_Order             $order      Order.
	 * @param array<string, mixed> $rescue     Rescue row.
	 * @param int                  $message_id Reminder.
	 * @param int                  $step       Reminder number.
	 * @param string               $reason     Reason from the rules.
	 */
	private function hold( WC_Order $order, array $rescue, int $message_id, int $step, string $reason ): void {
		if ( RescueEligibility::is_passing( $reason ) ) {
			if ( $this->rescues->cancel_message( $message_id, $reason ) ) {
				$this->notes->cancelled( $order, $step, $reason );
			}

			return;
		}

		if ( RescueEligibility::EXPIRED === $reason ) {
			$this->rescues->expire_due();

			return;
		}

		if ( RescueEligibility::PAID === $reason ) {
			$this->outcome->paid( $order );

			return;
		}

		$this->outcome->stop( $rescue, $reason );
	}
}
