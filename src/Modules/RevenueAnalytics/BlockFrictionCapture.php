<?php
/**
 * Checkout block friction capture, on the server.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use WP_Error;
use WP_REST_Request;

/**
 * Records what reaches the server from the Checkout block: the shipping rate
 * chosen through the Store API, and each order submission with the errors it
 * was refused with.
 *
 * Most of the block's field checks run in the browser and never reach the
 * server; those come in a later package.
 */
final class BlockFrictionCapture {

	/**
	 * The Store API checkout route, with or without the version segment.
	 */
	private const CHECKOUT_ROUTE = '#^/wc/store(/v1)?/checkout$#';

	/**
	 * Request parameters a Store API refusal can name.
	 */
	private const PARAMETERS = array( 'billing_address', 'shipping_address', 'payment_method' );

	/**
	 * Store API detail codes and the reason they are stored as.
	 */
	private const DETAIL_REASONS = array(
		'woocommerce_required_checkout_field' => CheckoutEvent::REASON_REQUIRED,
		'invalid_email'                       => CheckoutEvent::REASON_INVALID,
		'rest_not_in_enum'                    => CheckoutEvent::REASON_INVALID,
	);

	/**
	 * Create the capture.
	 *
	 * @param CheckoutEventRecorder $recorder Event recorder.
	 */
	public function __construct( private CheckoutEventRecorder $recorder ) {
	}

	/**
	 * Register the Store API hooks.
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_store_api_cart_select_shipping_rate', array( $this, 'from_shipping_rate' ), 10, 2 );
		add_filter( 'rest_request_before_callbacks', array( $this, 'from_rest_request' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'from_rest_response' ), 10, 3 );
	}

	/**
	 * Record the shipping rate the shopper chose.
	 *
	 * @param mixed $package_id Package, or null for all; unused.
	 * @param mixed $rate_id    Rate id, sanitized by WooCommerce.
	 */
	public function from_shipping_rate( $package_id, $rate_id ): void {
		unset( $package_id );

		if ( is_string( $rate_id ) && '' !== $rate_id ) {
			$this->recorder->record( CheckoutEvent::shipping_chosen( $rate_id ) );
		}
	}

	/**
	 * Record an order submission, before WooCommerce handles it.
	 *
	 * Before, not after: placing the order starts the session's next attempt,
	 * so afterwards Place order would no longer find the attempt it belongs to.
	 * Runs for every REST request and returns its value unchanged.
	 *
	 * @param mixed $response Value so far, usually null.
	 * @param mixed $handler  Route handler; unused.
	 * @param mixed $request  Request.
	 * @return mixed The value, unchanged.
	 */
	public function from_rest_request( $response, $handler, $request ) {
		unset( $handler );

		if ( $this->is_order_submission( $request ) ) {
			$this->recorder->record( CheckoutEvent::place_pressed() );
		}

		return $response;
	}

	/**
	 * Record the errors an order submission was refused with.
	 *
	 * Runs for every REST response and returns it unchanged.
	 *
	 * @param mixed $response Route response or error.
	 * @param mixed $handler  Route handler; unused.
	 * @param mixed $request  Request.
	 * @return mixed The response, unchanged.
	 */
	public function from_rest_response( $response, $handler, $request ) {
		unset( $handler );

		if ( $this->is_order_submission( $request ) && $response instanceof WP_Error ) {
			foreach ( $this->failures( $response ) as $failure ) {
				$this->recorder->record( $failure );
			}
		}

		return $response;
	}

	/**
	 * Whether a request submits an order: a `POST` to the Store API checkout
	 * route. A form update is a `PUT` and is not.
	 *
	 * @param mixed $request Request.
	 */
	private function is_order_submission( $request ): bool {
		return $request instanceof WP_REST_Request
			&& 'POST' === $request->get_method()
			&& 1 === preg_match( self::CHECKOUT_ROUTE, $request->get_route() );
	}

	/**
	 * Turn a Store API refusal into failure events.
	 *
	 * Only refusals about the submitted details are failures; a declined
	 * payment or an empty cart is not.
	 *
	 * @param WP_Error $error Refusal.
	 * @return list<CheckoutEvent|null>
	 */
	private function failures( WP_Error $error ): array {
		$code = (string) $error->get_error_code();
		$data = $error->get_error_data();
		$data = is_array( $data ) ? $data : array();

		if ( 'rest_invalid_param' === $code ) {
			return $this->parameter_failures( is_array( $data['details'] ?? null ) ? $data['details'] : array() );
		}

		if ( 'woocommerce_rest_invalid_address' === $code ) {
			$groups = is_array( $data['errors'] ?? null ) ? array_keys( $data['errors'] ) : array();

			return array_map(
				static fn( $group ): ?CheckoutEvent => CheckoutEvent::validation_failed( in_array( $group . '_address', self::PARAMETERS, true ) ? $group . '_address' : CheckoutEvent::SUBJECT_OTHER, CheckoutEvent::REASON_REQUIRED ),
				$groups
			);
		}

		if ( str_starts_with( $code, 'scfe_' ) ) {
			return array( CheckoutEvent::validation_failed( CheckoutEvent::SUBJECT_OTHER, CheckoutEvent::REASON_REFUSED ) );
		}

		return array();
	}

	/**
	 * One failure per refused request parameter.
	 *
	 * @param array<mixed> $details Refusal details by parameter.
	 * @return list<CheckoutEvent|null>
	 */
	private function parameter_failures( array $details ): array {
		$failures = array();

		foreach ( $details as $parameter => $detail ) {
			$detail_code = is_array( $detail ) && is_string( $detail['code'] ?? null ) ? $detail['code'] : '';
			$failures[]  = CheckoutEvent::validation_failed(
				in_array( $parameter, self::PARAMETERS, true ) ? (string) $parameter : CheckoutEvent::SUBJECT_OTHER,
				self::DETAIL_REASONS[ $detail_code ] ?? CheckoutEvent::REASON_OTHER
			);
		}

		return $failures;
	}
}
