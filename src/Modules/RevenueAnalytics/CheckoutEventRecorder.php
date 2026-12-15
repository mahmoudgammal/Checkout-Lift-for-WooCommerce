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
	 * Action given a recorded attempt's reported source: `( int $attempt_id, array $source )`.
	 */
	public const SOURCE_HOOK = 'scfe_checkout_attempt_source';

	/**
	 * Most characters of a reported source type handed on.
	 */
	public const SOURCE_TYPE_LENGTH = 32;

	/**
	 * Most characters of a reported source or campaign handed on.
	 */
	public const SOURCE_TEXT_LENGTH = 100;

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
	 * Hand the visit's source, as the browser read it from WooCommerce's
	 * order attribution, to whoever keeps sources. This plugin stores none.
	 *
	 * Nothing is handed on when the visitor is not recorded, there is no
	 * attempt yet, or the report names no source type.
	 *
	 * @param array<string, mixed> $reported Source type, source and campaign from the browser.
	 */
	public function report_source( array $reported ): void {
		$source = array(
			'source_type' => $this->source_text( $reported['source_type'] ?? '', self::SOURCE_TYPE_LENGTH ),
			'source'      => $this->source_text( $reported['source'] ?? '', self::SOURCE_TEXT_LENGTH ),
			'campaign'    => $this->source_text( $reported['campaign'] ?? '', self::SOURCE_TEXT_LENGTH ),
		);

		if ( '' === $source['source_type'] || ! $this->policy->records_visitor() ) {
			return;
		}

		$attempt_id = $this->attempts->id_for_hash( $this->session->existing_hash() );

		if ( $attempt_id < 1 ) {
			return;
		}

		/**
		 * Fires when the browser reports where a recorded checkout attempt came from.
		 *
		 * @param int                                                       $attempt_id Checkout attempt.
		 * @param array{source_type: string, source: string, campaign: string} $source     Plain text, cut to 32, 100 and 100 characters.
		 */
		do_action( 'scfe_checkout_attempt_source', $attempt_id, $source );
	}

	/**
	 * One reported value as bounded plain text; anything but a string is empty.
	 *
	 * @param mixed $value  Reported value.
	 * @param int   $length Most characters kept.
	 */
	private function source_text( $value, int $length ): string {
		return is_string( $value ) ? mb_substr( sanitize_text_field( $value ), 0, $length ) : '';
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
