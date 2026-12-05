<?php
/**
 * Records checkout friction events for the current attempt.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

/**
 * Stores an event against the session's attempt once, as the owner's
 * deduplication rules say: a step only when its choice changes, and the same
 * event at most once in two seconds (double clicks, repeated requests).
 *
 * Both rules are read from the attempt's stored events, never kept in the
 * WooCommerce session: the events route runs beside the Store API checkout,
 * and WooCommerce refuses an order whose session another request changed
 * meanwhile ("Your cart changed during checkout").
 *
 * The 50-per-attempt and 3-per-failure limits are enforced by the repository.
 */
final class CheckoutEventRecorder {

	/**
	 * Seconds within which the same event counts once.
	 */
	private const REPEAT_WINDOW = 2;

	/**
	 * Events that are a choice, recorded only when the choice changes.
	 */
	private const STEPS = array( CheckoutEvent::SHIPPING_CHOSEN, CheckoutEvent::PAYMENT_CHOSEN );

	/**
	 * Create the recorder.
	 *
	 * @param CheckoutEventRepository $events   Event storage.
	 * @param AttemptRepository       $attempts Attempt storage.
	 * @param AttemptSession          $session  Session token of the attempt.
	 * @param RecordingPolicy         $policy   Who is recorded.
	 */
	public function __construct(
		private CheckoutEventRepository $events,
		private AttemptRepository $attempts,
		private AttemptSession $session,
		private RecordingPolicy $policy
	) {
	}

	/**
	 * Record one event, unless the visitor is not recorded, there is no
	 * attempt yet, or the event repeats.
	 *
	 * @param CheckoutEvent|null $event Event; null when its input was not acceptable.
	 */
	public function record( ?CheckoutEvent $event ): void {
		if ( null === $event || ! $this->policy->records_visitor() ) {
			return;
		}

		$attempt_id = $this->attempts->id_for_hash( $this->session->existing_hash() );

		if ( $attempt_id < 1 || $this->repeats( $attempt_id, $event ) ) {
			return;
		}

		$this->events->record( $attempt_id, $event );
	}

	/**
	 * Whether the event repeats the attempt's last choice of its step, or
	 * the same event stored within the window.
	 *
	 * @param int           $attempt_id Attempt.
	 * @param CheckoutEvent $event      Candidate event.
	 */
	private function repeats( int $attempt_id, CheckoutEvent $event ): bool {
		if ( in_array( $event->event(), self::STEPS, true ) && $this->events->last_subject( $attempt_id, $event->event() ) === $event->subject() ) {
			return true;
		}

		return $this->events->stored_after( $attempt_id, $event, gmdate( 'Y-m-d H:i:s', time() - self::REPEAT_WINDOW ) );
	}
}
