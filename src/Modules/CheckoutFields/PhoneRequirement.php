<?php
/**
 * Billing phone requirement on a classic store.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks;

/**
 * Applies the billing phone's required setting to billing only.
 *
 * WooCommerce builds both addresses from one set of default address fields.
 * Written there, a required billing phone also made the shipping phone
 * required, although the editor has no shipping phone setting. On a classic
 * store the setting therefore goes to the billing fields instead, and the
 * default fields, and with them the shipping phone, keep WooCommerce's own
 * phone setting. A block store keeps one setting for both addresses, as the
 * FAQ states.
 */
final class PhoneRequirement {

	/**
	 * Settings key of the billing phone.
	 */
	public const BILLING_PHONE = 'billing_phone';

	/**
	 * Create the rule.
	 *
	 * @param CheckoutBlocks $blocks Which checkout is configured.
	 */
	public function __construct( private CheckoutBlocks $blocks ) {
	}

	/**
	 * Billing settings for the default address fields.
	 *
	 * @param array<string, array<string, mixed>> $billing_settings Stored billing settings.
	 * @return array<string, array<string, mixed>> Without the phone's required setting on a classic store.
	 */
	public function shared_settings( array $billing_settings ): array {
		if ( isset( $billing_settings[ self::BILLING_PHONE ] ) && ! $this->blocks->in_use() ) {
			unset( $billing_settings[ self::BILLING_PHONE ]['required'] );
		}

		return $billing_settings;
	}

	/**
	 * Apply the billing phone's required setting to the billing fields.
	 *
	 * @param array<string, array<string, mixed>> $billing_fields   Billing address fields.
	 * @param array<string, array<string, mixed>> $billing_settings Stored billing settings.
	 * @return array<string, array<string, mixed>>
	 */
	public function billing_fields( array $billing_fields, array $billing_settings ): array {
		$settings = $billing_settings[ self::BILLING_PHONE ] ?? array();

		if ( ! isset( $billing_fields[ self::BILLING_PHONE ] ) || ! array_key_exists( 'required', $settings ) || $this->blocks->in_use() ) {
			return $billing_fields;
		}

		$billing_fields[ self::BILLING_PHONE ]['required'] = (bool) $settings['required'];

		return $billing_fields;
	}

	/**
	 * Whether a classic store's checkout requires the billing phone.
	 *
	 * The phone exists only while WooCommerce's own phone setting does not
	 * hide it; the plugin's setting then decides whether it is required.
	 *
	 * @param array<string, array<string, mixed>> $billing_settings Stored billing settings.
	 */
	public function billing_phone_required( array $billing_settings ): bool {
		$settings = $billing_settings[ self::BILLING_PHONE ] ?? array();

		return false !== ( $settings['enabled'] ?? true )
			&& ! empty( $settings['required'] )
			&& 'hidden' !== get_option( 'woocommerce_checkout_phone_field', 'required' )
			&& ! $this->blocks->in_use();
	}
}
