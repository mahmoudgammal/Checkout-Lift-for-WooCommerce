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
 * The 50-per-attempt and 3-per-failure limits are enforced by the repository.
 */
final class CheckoutEventRecorder {

	private const STATE_KEY = 'scfe_friction_state';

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

		$attempt_id = $this->attempts->id_for_hash( $this->session->hash() );

		if ( $attempt_id < 1 ) {
			return;
		}

		$now   = time();
		$state = $this->state( $attempt_id, $now );

		if ( $this->repeats( $state, $event, $now ) || ! $this->events->record( $attempt_id, $event ) ) {
			return;
		}

		$this->remember( $state, $event, $now );
	}

	/**
	 * Whether the event repeats a step choice, or the same event within the window.
	 *
	 * @param array{attempt: int, steps: array<string, string>, seen: array<string, int>} $state Recorder state.
	 * @param CheckoutEvent                                                               $event Candidate event.
	 * @param int                                                                         $now   Current time.
	 */
	private function repeats( array $state, CheckoutEvent $event, int $now ): bool {
		if ( in_array( $event->event(), self::STEPS, true ) && ( $state['steps'][ $event->event() ] ?? null ) === $event->subject() ) {
			return true;
		}

		return ( $state['seen'][ $this->key( $event ) ] ?? 0 ) > $now - self::REPEAT_WINDOW;
	}

	/**
	 * Keep what was just stored.
	 *
	 * @param array{attempt: int, steps: array<string, string>, seen: array<string, int>} $state Recorder state.
	 * @param CheckoutEvent                                                               $event Stored event.
	 * @param int                                                                         $now   Current time.
	 */
	private function remember( array $state, CheckoutEvent $event, int $now ): void {
		if ( in_array( $event->event(), self::STEPS, true ) ) {
			$state['steps'][ $event->event() ] = $event->subject();
		}

		$state['seen'][ $this->key( $event ) ] = $now;

		$session = $this->wc_session();

		if ( null !== $session ) {
			$session->set( self::STATE_KEY, $state );
		}
	}

	/**
	 * Read the state of this attempt, starting afresh for a new attempt and
	 * dropping times older than the window.
	 *
	 * Session data is read back as untrusted: anything not in the kept shape is ignored.
	 *
	 * @param int $attempt_id Current attempt.
	 * @param int $now        Current time.
	 * @return array{attempt: int, steps: array<string, string>, seen: array<string, int>}
	 */
	private function state( int $attempt_id, int $now ): array {
		$session = $this->wc_session();
		$stored  = null === $session ? null : $session->get( self::STATE_KEY );
		$fresh   = array(
			'attempt' => $attempt_id,
			'steps'   => array(),
			'seen'    => array(),
		);

		$stored_attempt = is_array( $stored ) ? ( $stored['attempt'] ?? null ) : null;

		if ( ! is_array( $stored ) || $stored_attempt !== $attempt_id ) {
			return $fresh;
		}

		$steps = is_array( $stored['steps'] ?? null ) ? array_filter( $stored['steps'], 'is_string' ) : array();
		$seen  = is_array( $stored['seen'] ?? null ) ? array_filter( $stored['seen'], static fn( $time ): bool => is_int( $time ) && $time > $now - self::REPEAT_WINDOW ) : array();

		return array(
			'attempt' => $attempt_id,
			'steps'   => $steps,
			'seen'    => $seen,
		);
	}

	/**
	 * The identity of an event for the repeat window.
	 *
	 * @param CheckoutEvent $event Event.
	 */
	private function key( CheckoutEvent $event ): string {
		return $event->event() . '|' . $event->subject() . '|' . $event->reason();
	}

	/**
	 * The WooCommerce session, when one is loaded.
	 */
	private function wc_session(): ?object {
		return function_exists( 'WC' ) && is_object( WC()->session ) ? WC()->session : null;
	}
}
