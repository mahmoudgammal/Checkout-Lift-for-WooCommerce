<?php
/**
 * Names of friction subjects for the merchant.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository;

/**
 * Names a stored subject the way the Checkout Fields screen does: the
 * field's label from the plugin's settings, or WooCommerce's address-field
 * label, with its section in front.
 */
final class FrictionLabels {

	private const SECTIONS = array( 'billing', 'shipping', 'order' );

	/**
	 * Create the namer.
	 *
	 * @param CheckoutFieldsRepository $checkout_fields Stored field settings.
	 */
	public function __construct( private CheckoutFieldsRepository $checkout_fields ) {
	}

	/**
	 * The merchant-facing name of a subject.
	 *
	 * @param string $subject Stored subject.
	 */
	public function label( string $subject ): string {
		$general = $this->general_labels()[ $subject ] ?? null;

		if ( null !== $general ) {
			return $general;
		}

		$section = $this->section( $subject );
		$label   = $this->field_label( $section, $subject );

		if ( '' === $section || '' === $label ) {
			return $subject;
		}

		return sprintf(
			/* translators: 1: checkout section, such as Billing; 2: field label. */
			__( '%1$s: %2$s', 'checkout-lift-for-woocommerce' ),
			$this->section_labels()[ $section ],
			$label
		);
	}

	/**
	 * Whether a subject is a field the Checkout Fields screen can change.
	 *
	 * @param string $subject Stored subject.
	 */
	public function is_configurable( string $subject ): bool {
		$section = $this->section( $subject );

		return '' !== $section && isset( $this->checkout_fields->fields()[ $section ][ $subject ] );
	}

	/**
	 * The field's label from the settings, else WooCommerce's address-field label.
	 *
	 * @param string $section Section.
	 * @param string $subject Field key.
	 */
	private function field_label( string $section, string $subject ): string {
		$stored = $this->checkout_fields->display_fields()[ $section ][ $subject ]['label'] ?? null;

		if ( is_string( $stored ) && '' !== trim( $stored ) ) {
			return wp_strip_all_tags( $stored );
		}

		$address = $this->address_labels()[ substr( $subject, strlen( $section ) + 1 ) ] ?? '';

		return is_string( $address ) ? wp_strip_all_tags( $address ) : '';
	}

	/**
	 * The section a field key starts with, or empty.
	 *
	 * @param string $subject Stored subject.
	 */
	private function section( string $subject ): string {
		foreach ( self::SECTIONS as $section ) {
			if ( str_starts_with( $subject, $section . '_' ) ) {
				return $section;
			}
		}

		return '';
	}

	/**
	 * WooCommerce's default address-field labels, by field name without section.
	 *
	 * @return array<string, mixed>
	 */
	private function address_labels(): array {
		if ( ! function_exists( 'WC' ) || ! is_object( WC()->countries ) ) {
			return array();
		}

		$labels = array();

		foreach ( WC()->countries->get_default_address_fields() as $name => $field ) {
			$labels[ (string) $name ] = $field['label'] ?? '';
		}

		$labels['email'] = __( 'Email address', 'checkout-lift-for-woocommerce' );

		return $labels;
	}

	/**
	 * Names of the checkout sections.
	 *
	 * @return array<string, string>
	 */
	private function section_labels(): array {
		return array(
			'billing'  => __( 'Billing', 'checkout-lift-for-woocommerce' ),
			'shipping' => __( 'Shipping', 'checkout-lift-for-woocommerce' ),
			'order'    => __( 'Additional', 'checkout-lift-for-woocommerce' ),
		);
	}

	/**
	 * Names of subjects that are not a single field.
	 *
	 * @return array<string, string>
	 */
	private function general_labels(): array {
		return array(
			CheckoutEvent::SUBJECT_OTHER => __( 'Other or unknown field', 'checkout-lift-for-woocommerce' ),
			'terms'                      => __( 'Terms and conditions', 'checkout-lift-for-woocommerce' ),
			'shipping'                   => __( 'Shipping method', 'checkout-lift-for-woocommerce' ),
			'payment'                    => __( 'Payment method', 'checkout-lift-for-woocommerce' ),
			'payment_method'             => __( 'Payment method', 'checkout-lift-for-woocommerce' ),
			'billing_address'            => __( 'Billing address', 'checkout-lift-for-woocommerce' ),
			'shipping_address'           => __( 'Shipping address', 'checkout-lift-for-woocommerce' ),
		);
	}
}
