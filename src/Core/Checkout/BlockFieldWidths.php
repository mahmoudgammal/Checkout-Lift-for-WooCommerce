<?php
/**
 * Widths the Checkout block gives built-in address fields.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout;

/**
 * Knows WooCommerce's own Checkout block layout for built-in address fields.
 *
 * Measured on WooCommerce 11.3.1: first name, last name, city, state,
 * postcode and phone take half a row; company, country and both street lines
 * take a full row. A stored width equal to this default needs no style rule,
 * and the editor shows it for a field nobody has given a width yet.
 */
final class BlockFieldWidths {

	/**
	 * Address fields the block lays out at half width.
	 */
	private const HALF_WIDTH = array( 'first_name', 'last_name', 'city', 'state', 'postcode', 'phone' );

	/**
	 * Create the widths.
	 *
	 * @param CheckoutBlocks $blocks Which checkout is configured.
	 */
	public function __construct( private CheckoutBlocks $blocks ) {
	}

	/**
	 * The block's own width for a built-in address field.
	 *
	 * @param string $address_key Address key without its section prefix, such as `first_name`.
	 * @return int Percentage.
	 */
	public static function block_default( string $address_key ): int {
		return in_array( $address_key, self::HALF_WIDTH, true ) ? 50 : 100;
	}

	/**
	 * The address key of a stored billing or shipping field.
	 *
	 * @param string $field_key Stored key, such as `billing_first_name`.
	 * @return string Key without the section prefix, or an empty string for any other field.
	 */
	public static function address_key( string $field_key ): string {
		foreach ( array( 'billing_', 'shipping_' ) as $prefix ) {
			if ( str_starts_with( $field_key, $prefix ) ) {
				return substr( $field_key, strlen( $prefix ) );
			}
		}

		return '';
	}

	/**
	 * Width the editor shows for a field that has none stored.
	 *
	 * @param string $field_key Stored key.
	 * @param bool   $custom    Whether the field is a custom field.
	 * @return int Percentage: the block's own width on a block store, otherwise full width.
	 */
	public function unset_width( string $field_key, bool $custom ): int {
		if ( $custom || ! $this->blocks->in_use() ) {
			return 100;
		}

		return self::block_default( self::address_key( $field_key ) );
	}
}
