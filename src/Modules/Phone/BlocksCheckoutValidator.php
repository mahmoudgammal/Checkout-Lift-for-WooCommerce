<?php
/**
 * Server-side phone check for Checkout block orders.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\Phone;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks;
use WP_REST_Request;

/**
 * Refuses a block order whose phone number cannot be a phone number.
 *
 * On the block the widget validates per country and sends the full
 * international number. Orders can also reach the Store API without passing
 * through it: an express payment button sends the number its wallet holds,
 * and a returning customer's saved number is sent as stored. Those may be
 * national numbers, so the owner's decision (2026-12-03) is to refuse only a
 * number that is malformed, not one that merely lacks a country code. The
 * classic checkout keeps its stricter rule in ClassicCheckoutValidator.
 */
final class BlocksCheckoutValidator {

	/**
	 * Create the validator.
	 *
	 * @param InternationalPhoneValidator $phone_validator Phone format rules.
	 * @param PhoneFieldSettings          $field_settings  Current phone field settings.
	 * @param CheckoutBlocks              $blocks          Which checkout is configured.
	 */
	public function __construct(
		private InternationalPhoneValidator $phone_validator,
		private PhoneFieldSettings $field_settings,
		private CheckoutBlocks $blocks
	) {
	}

	/**
	 * Check every Store API checkout.
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'validate' ), 10, 2 );
	}

	/**
	 * Refuse the order when a submitted phone number is malformed.
	 *
	 * @param object          $order   Order being placed; not read.
	 * @param WP_REST_Request $request Store API checkout request.
	 * @throws RouteException When the billing or shipping phone is malformed.
	 */
	public function validate( $order, WP_REST_Request $request ): void {
		unset( $order );

		if ( ! $this->field_settings->is_enabled() || ! $this->blocks->in_use() ) {
			return;
		}

		foreach ( array( 'billing_address', 'shipping_address' ) as $parameter ) {
			$address = $request->get_param( $parameter );
			$phone   = is_array( $address ) ? ( $address['phone'] ?? '' ) : '';

			if ( '' === $phone ) {
				continue;
			}

			if ( ! is_string( $phone ) || ! $this->phone_validator->is_plausible( $phone ) ) {
				throw new RouteException(
					'scfe_invalid_phone',
					esc_html__( 'Enter a valid phone number.', 'checkout-lift-for-woocommerce' ),
					400
				);
			}
		}
	}
}
