<?php
/**
 * The labels the field editor offers for WooCommerce's own checkout fields.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Settings;

/**
 * Knows each core field's default label, in English and in the current
 * language, so a label the merchant left as offered is told apart from one
 * they wrote.
 *
 * A label left as offered is not kept: the checkout then shows WooCommerce's
 * own label, which follows the site's language (owner decision, 2026-12-05).
 * The editor offered the default in the admin's language when it was saved,
 * so a label saved in a third language is not recognised and stays as text.
 */
final class DefaultFieldLabels {

	/**
	 * Default labels by field key, as English text and its translation.
	 *
	 * @var array<string, array{0: string, 1: string}>|null
	 */
	private ?array $defaults = null;

	/**
	 * The field's default label in the current language; empty for a field
	 * that is not one of WooCommerce's own.
	 *
	 * @param string $field_key Field key.
	 */
	public function label( string $field_key ): string {
		return $this->defaults()[ $field_key ][1] ?? '';
	}

	/**
	 * Whether a label is the field's default, in English or in the current
	 * language.
	 *
	 * @param string $field_key Field key.
	 * @param string $label     Stored label.
	 */
	public function is_default( string $field_key, string $label ): bool {
		$default = $this->defaults()[ $field_key ] ?? null;

		return null !== $default && in_array( trim( $label ), $default, true );
	}

	/**
	 * The fields without the labels of core fields left as their default.
	 * Custom fields and every other setting are kept as given.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $fields Fields by section.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public function without_defaults( array $fields ): array {
		foreach ( $fields as $section => $section_fields ) {
			foreach ( $section_fields as $field_key => $settings ) {
				$label = $settings['label'] ?? null;

				if ( empty( $settings['custom'] ) && is_string( $label ) && $this->is_default( (string) $field_key, $label ) ) {
					unset( $fields[ $section ][ $field_key ]['label'] );
				}
			}
		}

		return $fields;
	}

	/**
	 * Default labels by field key.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private function defaults(): array {
		if ( null !== $this->defaults ) {
			return $this->defaults;
		}

		$address = array(
			'first_name' => array( 'First name', __( 'First name', 'checkout-lift-for-woocommerce' ) ),
			'last_name'  => array( 'Last name', __( 'Last name', 'checkout-lift-for-woocommerce' ) ),
			'company'    => array( 'Company name', __( 'Company name', 'checkout-lift-for-woocommerce' ) ),
			'country'    => array( 'Country / Region', __( 'Country / Region', 'checkout-lift-for-woocommerce' ) ),
			'address_1'  => array( 'Street address', __( 'Street address', 'checkout-lift-for-woocommerce' ) ),
			'address_2'  => array( 'Apartment, suite, unit, etc.', __( 'Apartment, suite, unit, etc.', 'checkout-lift-for-woocommerce' ) ),
			'city'       => array( 'Town / City', __( 'Town / City', 'checkout-lift-for-woocommerce' ) ),
			'state'      => array( 'State / County', __( 'State / County', 'checkout-lift-for-woocommerce' ) ),
			'postcode'   => array( 'Postcode / ZIP', __( 'Postcode / ZIP', 'checkout-lift-for-woocommerce' ) ),
		);

		$defaults = array(
			'billing_phone'  => array( 'Phone', __( 'Phone', 'checkout-lift-for-woocommerce' ) ),
			'billing_email'  => array( 'Email address', __( 'Email address', 'checkout-lift-for-woocommerce' ) ),
			'order_comments' => array( 'Order notes', __( 'Order notes', 'checkout-lift-for-woocommerce' ) ),
		);

		foreach ( array( 'billing', 'shipping' ) as $section ) {
			foreach ( $address as $name => $label ) {
				$defaults[ $section . '_' . $name ] = $label;
			}
		}

		$this->defaults = $defaults;

		return $this->defaults;
	}
}
