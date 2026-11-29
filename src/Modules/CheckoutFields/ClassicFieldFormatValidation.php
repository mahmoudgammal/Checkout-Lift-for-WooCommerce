<?php
/**
 * Custom field formats on the classic checkout.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository;
use WP_Error;

/**
 * Refuses a Number, Email or URL answer outside its format.
 *
 * The classic checkout form carries `novalidate`, set by WooCommerce's own
 * checkout script, so the browser never stops a malformed answer, and
 * WooCommerce checks an email only for fields declaring `validate`. This is
 * the server check both were missing, using the rules the block checkout
 * uses.
 *
 * Errors are added under `{field}_validation`, WooCommerce's own convention,
 * before the condition and disabled-field adapters run at priority 10. Those
 * remove every error whose code names a hidden field, so an answer the
 * customer cannot see never blocks the order.
 */
final class ClassicFieldFormatValidation {

	/**
	 * Create the validator.
	 *
	 * @param CheckoutFieldsRepository $checkout_fields Stored field settings.
	 * @param CustomFieldFormats       $formats         Format rules.
	 */
	public function __construct(
		private CheckoutFieldsRepository $checkout_fields,
		private CustomFieldFormats $formats
	) {
	}

	/**
	 * Register the classic checkout validation hook.
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate' ), 5, 2 );
	}

	/**
	 * Add an error for every enabled custom field whose answer is malformed.
	 *
	 * @param array<string, mixed> $posted_fields     Posted checkout values, sanitized by WooCommerce.
	 * @param WP_Error             $validation_errors Checkout errors.
	 */
	public function validate( array $posted_fields, WP_Error $validation_errors ): void {
		foreach ( $this->checkout_fields->fields() as $fields ) {
			foreach ( $fields as $field_key => $settings ) {
				$answer = $posted_fields[ $field_key ] ?? '';

				if ( ! $this->is_checked( $settings ) || ! is_scalar( $answer ) || '' === (string) $answer ) {
					continue;
				}

				$type = (string) $settings['type'];

				if ( ! $this->formats->accepts( $type, (string) $answer ) ) {
					$validation_errors->add(
						$field_key . '_validation',
						$this->message( $type, (string) ( $settings['label'] ?? $field_key ) ),
						array( 'id' => $field_key )
					);
				}
			}
		}
	}

	/**
	 * Whether a stored field is an enabled custom field with a format.
	 *
	 * @param mixed $settings Stored field settings.
	 */
	private function is_checked( $settings ): bool {
		return is_array( $settings )
			&& ! empty( $settings['custom'] )
			&& ( ! isset( $settings['enabled'] ) || (bool) $settings['enabled'] )
			&& null !== $this->formats->pattern( (string) ( $settings['type'] ?? '' ) );
	}

	/**
	 * The message for a malformed answer, worded like WooCommerce's own.
	 *
	 * @param string $type  Editor field type with a format.
	 * @param string $label Field label.
	 */
	private function message( string $type, string $label ): string {
		$label = '<strong>' . esc_html( $label ) . '</strong>';

		switch ( $type ) {
			case 'number':
				/* translators: %s: field label. */
				return sprintf( __( '%s must be a whole number.', 'checkout-lift-for-woocommerce' ), $label );
			case 'email':
				/* translators: %s: field label. */
				return sprintf( __( '%s is not a valid email address.', 'checkout-lift-for-woocommerce' ), $label );
			default:
				/* translators: %s: field label. */
				return sprintf( __( '%s must be a web address starting with http:// or https://.', 'checkout-lift-for-woocommerce' ), $label );
		}
	}
}
