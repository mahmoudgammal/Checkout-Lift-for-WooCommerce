<?php
/**
 * Per-field width styles for the block checkout.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\BlockFieldWidths;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository;

/**
 * Builds the CSS that gives each block checkout field its configured width.
 *
 * Width cannot travel with the rest of the field settings. The country locale
 * carries a `class`, which is where `form-row-first` lives on the classic
 * checkout, but `CartCheckoutUtils::get_country_data()` deletes that key before
 * the locale reaches the browser. Nothing about width survives that route.
 *
 * What the block checkout does is lay its address fields out with flexbox, one
 * wrapper per field carrying a class named after the field:
 * `wc-block-components-address-form__city`. So width is set the way the block
 * checkout sets its own, with CSS, and nothing else about the field is touched.
 *
 * The wrapper class does not say which address it belongs to, so one width
 * applies to the billing and shipping forms alike. Where the two sections
 * disagree the wider setting wins: a field wider than intended still reads,
 * while one narrower than intended can cut off what the customer typed.
 *
 * A rule is written only where the setting differs from the block's own
 * layout (BlockFieldWidths). Before the one-time correction in
 * BlockWidthMigration has run, full width writes no rule, as before 1.2.1,
 * so a store's checkout does not change between the update and the next
 * admin page load.
 */
final class BlocksFieldWidthStyles {

	private const DEFAULT_WIDTH = 100;

	/**
	 * Fields the block checkout lays out this way.
	 *
	 * The same list the locale governs, and for the same reason: these are the
	 * fields WooCommerce renders inside the address form.
	 */
	private const ADDRESS_FIELDS = array(
		'first_name',
		'last_name',
		'company',
		'country',
		'address_1',
		'address_2',
		'city',
		'state',
		'postcode',
		'phone',
	);

	/**
	 * Create the width style builder.
	 *
	 * @param CheckoutFieldsRepository $checkout_fields Checkout field settings.
	 * @param ShippingAddressSettings  $shipping        Whether the shipping address is switched off.
	 */
	public function __construct(
		private CheckoutFieldsRepository $checkout_fields,
		private ShippingAddressSettings $shipping
	) {
	}

	/**
	 * Return CSS for every address field whose width differs from the block's own.
	 *
	 * Fields at the block's own width are skipped, that being what the block
	 * checkout already does with anything it has no rule for.
	 */
	public function css(): string {
		$rules = array();

		foreach ( $this->widths() as $field => $width ) {
			// A field sharing its row leaves room for WooCommerce's 12px gap; a full row has no gap.
			$basis = self::DEFAULT_WIDTH === $width ? '100%' : sprintf( 'calc(%d%% - 12px)', $width );

			// Match WooCommerce's flex layout and outrank its three-class selector.
			$rules[] = sprintf(
				'.wc-block-checkout__form .wc-block-components-address-form-wrapper'
					. ' .wc-block-components-address-form .wc-block-components-address-form__%1$s'
					. '{flex-basis:%2$s;max-width:%2$s}',
				$field,
				$basis
			);
		}

		return implode( '', $rules );
	}

	/**
	 * Reduce the stored sections to one width per address field.
	 *
	 * @return array<string, int>
	 */
	private function widths(): array {
		$widths = array();

		foreach ( $this->checkout_fields->fields() as $section => $section_fields ) {
			// With the shipping address off its widths describe nothing the shopper sees.
			if ( ! is_array( $section_fields ) || ( 'shipping' === $section && $this->shipping->is_disabled() ) ) {
				continue;
			}

			foreach ( $section_fields as $field_key => $settings ) {
				$field = $this->address_field( (string) $field_key, (string) $section );

				if ( '' === $field || ! is_array( $settings ) ) {
					continue;
				}

				// Every section participates so a narrower duplicate section cannot win.
				$widths[ $field ] = max( $widths[ $field ] ?? 0, $this->width( $settings['width'] ?? null, $field ) );
			}
		}

		// The block's own width needs no generated rule.
		$migrated = BlockWidthMigration::done();

		return array_filter(
			$widths,
			static function ( int $width, string $field ) use ( $migrated ): bool {
				return ( $migrated ? BlockFieldWidths::block_default( $field ) : self::DEFAULT_WIDTH ) !== $width;
			},
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * Return the address field a stored key refers to.
	 *
	 * @param string $field_key Stored field key.
	 * @param string $section   Stored section.
	 */
	private function address_field( string $field_key, string $section ): string {
		$prefix = $section . '_';

		if ( ! in_array( $section, array( 'billing', 'shipping' ), true ) || ! str_starts_with( $field_key, $prefix ) ) {
			return '';
		}

		$field = substr( $field_key, strlen( $prefix ) );

		return in_array( $field, self::ADDRESS_FIELDS, true ) ? $field : '';
	}

	/**
	 * Normalize the configured percentage to the existing 1-100 range.
	 *
	 * A field with no stored width keeps the block's own width once the
	 * one-time correction has run, and full width before, as it always had.
	 *
	 * @param mixed  $stored_width Stored width.
	 * @param string $field        Address field.
	 */
	private function width( $stored_width, string $field ): int {
		if ( ! is_numeric( $stored_width ) ) {
			return BlockWidthMigration::done() ? BlockFieldWidths::block_default( $field ) : self::DEFAULT_WIDTH;
		}

		return max( 1, min( 100, (int) $stored_width ) );
	}
}
