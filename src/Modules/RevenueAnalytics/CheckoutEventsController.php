<?php
/**
 * Browser route for Checkout block friction events.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use DesignTich\SimpleCheckoutFieldsEditor\Modules\CartTracking\CaptureController;
use DesignTich\SimpleCheckoutFieldsEditor\Modules\CartTracking\CaptureRateLimiter;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Accepts the events only the browser sees on the Checkout block: the
 * payment method chosen, the shipping rate shown as chosen (the pre-selected
 * one never passes through the Store API's select-rate route), and Place
 * order pressed with the field errors that stopped it before any request
 * reached the server. On both checkouts it also accepts a return to a field
 * the shopper had left filled in, and the visit's source as WooCommerce's
 * order attribution holds it in the browser, which this plugin does not
 * store: it is handed to `scfe_checkout_attempt_source`.
 * It also accepts an address check that warned the shopper: the field and
 * the check's name, never the address itself.
 *
 * Who may write: any shopper, signed in or not, which is why the route is
 * public. What stops abuse: the REST nonce, a WooCommerce session that is
 * kept, the same rate limits as the capture route under their own budget,
 * at most 10 events a request, the 50-per-attempt limit, and the recorder's
 * own rules (recording on, visitor not excluded, an open attempt). Every
 * value is checked against the schema and then against the store.
 */
final class CheckoutEventsController {

	public const ROUTE = '/checkout-events';

	/**
	 * Events one request may carry.
	 */
	private const MAX_EVENTS = 10;

	/**
	 * Create the controller.
	 *
	 * @param CheckoutEventRecorder $recorder Event recorder.
	 * @param CheckoutEventSubjects $subjects Subject checks against the store.
	 * @param CaptureRateLimiter    $limiter  Rate limits of this route.
	 */
	public function __construct(
		private CheckoutEventRecorder $recorder,
		private CheckoutEventSubjects $subjects,
		private CaptureRateLimiter $limiter
	) {
	}

	/**
	 * Register the route.
	 */
	public function register_routes(): void {
		register_rest_route(
			CaptureController::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'permitted' ),
				'args'                => $this->args(),
			)
		);
	}

	/**
	 * Require the REST nonce the checkout page received.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function permitted( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );

		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'scfe_invalid_nonce', __( 'Session expired.', 'checkout-lift-for-woocommerce' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Record the acceptable events of a batch.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function handle( WP_REST_Request $request ): WP_REST_Response {
		$session_key = $this->session_key();

		if ( '' === $session_key ) {
			return new WP_REST_Response( array( 'accepted' => 0 ), 200 );
		}

		if ( ! $this->limiter->allow( $session_key ) ) {
			return new WP_REST_Response( array( 'accepted' => 0 ), 429 );
		}

		$source = $request->get_param( 'source' );

		if ( is_array( $source ) ) {
			$this->recorder->report_source( $source );
		}

		$accepted = 0;
		$items    = $request->get_param( 'events' );

		foreach ( is_array( $items ) ? $items : array() as $item ) {
			$event = $this->event( is_array( $item ) ? $item : array() );

			if ( null !== $event ) {
				$this->recorder->record( $event );
				++$accepted;
			}
		}

		return new WP_REST_Response( array( 'accepted' => $accepted ), 200 );
	}

	/**
	 * Build an event from one schema-checked item, checking its subject against the store.
	 *
	 * @param array<string, mixed> $item Event item.
	 */
	private function event( array $item ): ?CheckoutEvent {
		$subject = is_string( $item['subject'] ?? null ) ? $item['subject'] : '';

		switch ( $item['event'] ?? '' ) {
			case CheckoutEvent::PLACE_PRESSED:
				return CheckoutEvent::place_pressed();
			case CheckoutEvent::PAYMENT_CHOSEN:
				return $this->subjects->is_gateway( $subject ) ? CheckoutEvent::payment_chosen( $subject ) : null;
			case CheckoutEvent::SHIPPING_CHOSEN:
				return $this->subjects->is_chosen_rate( $subject ) ? CheckoutEvent::shipping_chosen( $subject ) : null;
			case CheckoutEvent::VALIDATION_FAILED:
				return CheckoutEvent::validation_failed( $this->subjects->field( $subject ), is_string( $item['reason'] ?? null ) ? $item['reason'] : '' );
			case CheckoutEvent::FIELD_RETURNED:
				return $this->field_returned( $subject );
			case CheckoutEvent::ADDRESS_RULE:
				return CheckoutEvent::address_rule( $subject, is_string( $item['reason'] ?? null ) ? $item['reason'] : '' );
			default:
				return null;
		}
	}

	/**
	 * A return to one of the checkout's fields; a field the store does not
	 * have is not stored at all, as nothing failed that could be counted as `other`.
	 *
	 * @param string $reported Field id the browser sent.
	 */
	private function field_returned( string $reported ): ?CheckoutEvent {
		$field = $this->subjects->field( $reported );

		return CheckoutEvent::SUBJECT_OTHER === $field ? null : CheckoutEvent::field_returned( $field );
	}

	/**
	 * The WooCommerce customer id of a session that is kept between requests, or empty.
	 */
	private function session_key(): string {
		if ( ! function_exists( 'WC' ) ) {
			return '';
		}

		if ( null === WC()->session && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}

		$session = WC()->session;

		if ( null === $session || ( method_exists( $session, 'has_session' ) && ! $session->has_session() ) ) {
			return '';
		}

		return (string) $session->get_customer_id();
	}

	/**
	 * Request schema: up to 10 events, each an event name, a short subject
	 * and a reason category, and the source WooCommerce's order attribution
	 * holds for the visit. A request may carry either or both. No free text
	 * a shopper typed is accepted.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function args(): array {
		return array(
			'source' => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'source_type' ),
				'properties'           => array(
					'source_type' => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => CheckoutEventRecorder::SOURCE_TYPE_LENGTH,
					),
					'source'      => array(
						'type'      => 'string',
						'maxLength' => CheckoutEventRecorder::SOURCE_TEXT_LENGTH,
					),
					'campaign'    => array(
						'type'      => 'string',
						'maxLength' => CheckoutEventRecorder::SOURCE_TEXT_LENGTH,
					),
				),
			),
			'events' => array(
				'type'     => 'array',
				'minItems' => 1,
				'maxItems' => self::MAX_EVENTS,
				'items'    => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'event' ),
					'properties'           => array(
						'event'   => array(
							'type' => 'string',
							'enum' => array( CheckoutEvent::PAYMENT_CHOSEN, CheckoutEvent::SHIPPING_CHOSEN, CheckoutEvent::VALIDATION_FAILED, CheckoutEvent::PLACE_PRESSED, CheckoutEvent::FIELD_RETURNED, CheckoutEvent::ADDRESS_RULE ),
						),
						'subject' => array(
							'type'      => 'string',
							'maxLength' => 64,
						),
						'reason'  => array(
							'type' => 'string',
							'enum' => array_merge( array( '', CheckoutEvent::REASON_REQUIRED, CheckoutEvent::REASON_INVALID, CheckoutEvent::REASON_OTHER ), CheckoutEvent::ADDRESS_RULES ),
						),
					),
				),
			),
		);
	}
}
