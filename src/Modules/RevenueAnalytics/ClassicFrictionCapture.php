<?php
/**
 * Classic checkout friction capture.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use WP_Error;

/**
 * Turns the classic checkout's own hooks into friction events: the shipping
 * and payment choice on each order-review refresh, Place order, and the
 * validation errors WooCommerce and this plugin raise when it is pressed.
 */
final class ClassicFrictionCapture {

	/**
	 * Runs after every other plugin has added its errors.
	 */
	private const AFTER_ALL_VALIDATION = 999;

	/**
	 * Errors that are not about one field, with the subject and reason they are stored as.
	 */
	private const GENERAL_ERRORS = array(
		'terms'    => array( 'terms', CheckoutEvent::REASON_REQUIRED ),
		'shipping' => array( 'shipping', CheckoutEvent::REASON_OTHER ),
		'payment'  => array( 'payment', CheckoutEvent::REASON_INVALID ),
	);

	/**
	 * This plugin's own error codes, prefix => reason; the field key follows the prefix.
	 */
	private const OWN_ERRORS = array(
		'scfe_datetime_required_' => CheckoutEvent::REASON_REQUIRED,
		'scfe_datetime_invalid_'  => CheckoutEvent::REASON_INVALID,
		'scfe_datetime_min_'      => CheckoutEvent::REASON_REFUSED,
		'scfe_datetime_max_'      => CheckoutEvent::REASON_REFUSED,
		'scfe_datetime_day_'      => CheckoutEvent::REASON_REFUSED,
		'scfe_file_required_'     => CheckoutEvent::REASON_REQUIRED,
		'scfe_file_invalid_'      => CheckoutEvent::REASON_REFUSED,
		'scfe_invalid_'           => CheckoutEvent::REASON_INVALID,
	);

	/**
	 * WooCommerce's field error codes, `{field key}{suffix}`, by suffix => reason.
	 */
	private const WOOCOMMERCE_SUFFIXES = array(
		'_required'   => CheckoutEvent::REASON_REQUIRED,
		'_validation' => CheckoutEvent::REASON_INVALID,
	);

	/**
	 * Create the capture.
	 *
	 * @param CheckoutEventRecorder $recorder Event recorder.
	 * @param CheckoutEventSubjects $subjects Subject checks against the store.
	 */
	public function __construct(
		private CheckoutEventRecorder $recorder,
		private CheckoutEventSubjects $subjects
	) {
	}

	/**
	 * Register the classic checkout hooks.
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'from_order_review' ) );
		add_action( 'woocommerce_checkout_process', array( $this, 'from_place_order' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'from_validation' ), self::AFTER_ALL_VALIDATION, 2 );
	}

	/**
	 * Record the shipping rate and payment method of an order-review refresh.
	 *
	 * The posted form is untrusted: only the first package's rate and the
	 * payment method are read, and an id that is not a known gateway is ignored.
	 *
	 * @param mixed $posted_data The checkout form, URL-encoded.
	 */
	public function from_order_review( $posted_data ): void {
		parse_str( is_string( $posted_data ) ? $posted_data : '', $form );

		$payment  = is_string( $form['payment_method'] ?? null ) ? $form['payment_method'] : '';
		$shipping = is_array( $form['shipping_method'] ?? null ) && is_string( $form['shipping_method'][0] ?? null ) ? $form['shipping_method'][0] : '';

		if ( '' !== $shipping ) {
			$this->recorder->record( CheckoutEvent::shipping_chosen( $shipping ) );
		}

		if ( '' !== $payment && $this->subjects->is_gateway( $payment ) ) {
			$this->recorder->record( CheckoutEvent::payment_chosen( $payment ) );
		}
	}

	/**
	 * Record Place order.
	 */
	public function from_place_order(): void {
		$this->recorder->record( CheckoutEvent::place_pressed() );
	}

	/**
	 * Record each validation error of a submitted checkout.
	 *
	 * Errors raised on `woocommerce_checkout_process` as notices, such as the
	 * Pro repeater's, name no field; they are recorded once as `other`.
	 *
	 * @param mixed $data   Posted checkout data; unused.
	 * @param mixed $errors Validation errors.
	 */
	public function from_validation( $data, $errors ): void {
		unset( $data );

		if ( $errors instanceof WP_Error ) {
			foreach ( $errors->get_error_codes() as $code ) {
				$this->recorder->record( $this->failure( (string) $code, $errors->get_error_data( $code ) ) );
			}
		}

		if ( function_exists( 'wc_notice_count' ) && wc_notice_count( 'error' ) > 0 ) {
			$this->recorder->record( CheckoutEvent::validation_failed( CheckoutEvent::SUBJECT_OTHER, CheckoutEvent::REASON_OTHER ) );
		}
	}

	/**
	 * Turn one error code into a failure event.
	 *
	 * @param string $code Error code.
	 * @param mixed  $data Error data; WooCommerce puts the field key in `id`.
	 */
	private function failure( string $code, $data ): ?CheckoutEvent {
		if ( isset( self::GENERAL_ERRORS[ $code ] ) ) {
			return CheckoutEvent::validation_failed( ...self::GENERAL_ERRORS[ $code ] );
		}

		[ $field, $reason ] = $this->field_and_reason( $code );

		if ( is_array( $data ) && is_string( $data['id'] ?? null ) ) {
			$field = $data['id'];
		}

		return CheckoutEvent::validation_failed( $this->subjects->field( $field ), $reason );
	}

	/**
	 * Read the field key and reason from an error code.
	 *
	 * @param string $code Error code.
	 * @return array{0: string, 1: string}
	 */
	private function field_and_reason( string $code ): array {
		foreach ( self::OWN_ERRORS as $prefix => $reason ) {
			if ( str_starts_with( $code, $prefix ) ) {
				return array( substr( $code, strlen( $prefix ) ), $reason );
			}
		}

		foreach ( self::WOOCOMMERCE_SUFFIXES as $suffix => $reason ) {
			if ( str_ends_with( $code, $suffix ) ) {
				return array( substr( $code, 0, -strlen( $suffix ) ), $reason );
			}
		}

		return array( '', CheckoutEvent::REASON_OTHER );
	}
}
