<?php
/**
 * Custom order-field display rows.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CustomOrderFields;

use DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\BlocksCustomFields;
use WC_Order;

/**
 * Reads displayable base custom-field values through WooCommerce CRUD.
 *
 * An order can carry the same answer under either of two keys, depending on
 * which checkout took it. The classic checkout writes `_order_gift_note`, the
 * key this plugin knows the field by. The block checkout goes through
 * WooCommerce's additional checkout fields, which build their own key from the
 * field's group and id: `_wc_other/scfe/gift-note`.
 *
 * Both are read here. Without the second, a merchant who configured a field
 * and then took an order on the block checkout would find their own panel
 * empty and have to know to go looking elsewhere for the answer.
 */
final class OrderFieldRows {

	/**
	 * Prefix WooCommerce stores an order-location field under.
	 *
	 * Taken from `CheckoutFields::get_group_key()`, which returns the leading
	 * underscore and the trailing slash as part of the prefix. `_wc_additional`
	 * is the same idea under its old name and is deprecated.
	 */
	private const OTHER_PREFIX = '_wc_other/';

	/**
	 * Present from Lite 1.1.1, which lists block order answers saved under the
	 * plugin's own key (`for_block_order()`). An add-on checks for it before
	 * saving answers there, since an older Lite would show them nowhere.
	 */
	public const LISTS_BLOCK_ORDER_ANSWERS = true;

	/**
	 * Prefixes for a field WooCommerce keeps with an address.
	 *
	 * An address field is offered under both addresses, and there is no telling
	 * from here which one the customer answered on.
	 */
	private const ADDRESS_PREFIXES = array( '_wc_billing/', '_wc_shipping/' );

	/**
	 * Create the order row reader.
	 *
	 * @param CustomFieldDefinitions $definitions Base custom field definitions.
	 * @param BlocksCustomFields     $block_fields Block checkout field ids.
	 * @param OrderFieldLabels       $labels Labels kept with an order.
	 */
	public function __construct(
		private CustomFieldDefinitions $definitions,
		private BlocksCustomFields $block_fields,
		private OrderFieldLabels $labels
	) {
	}

	/**
	 * Return the definitions of the configured fields an order answers.
	 *
	 * @param WC_Order $order Current order.
	 * @return array<string, array{label: string, type: string, choices?: array<string, string>}>
	 */
	public function answered( WC_Order $order ): array {
		return array_filter(
			$this->definitions->all(),
			fn( string $field_key ): bool => '' !== $this->value( $order, $this->meta_keys( $field_key ) ),
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Return populated rows for an order.
	 *
	 * @param WC_Order $order Current order.
	 * @return list<array{label: string, value: string}>
	 */
	public function for_order( WC_Order $order ): array {
		return $this->rows( $order, false );
	}

	/**
	 * Return the rows of a block checkout order that WooCommerce does not list.
	 *
	 * WooCommerce lists the answers to the fields it registered, which it
	 * stores under its own keys. An answer under the plugin's own key comes
	 * from an add-on's block, such as a Pro time picker, and only this lists it.
	 *
	 * @param WC_Order $order Block checkout order.
	 * @return list<array{label: string, value: string}>
	 */
	public function for_block_order( WC_Order $order ): array {
		return $this->rows( $order, true );
	}

	/**
	 * Return populated rows, from every key a field could use or the plugin's own only.
	 *
	 * @param WC_Order $order    Current order.
	 * @param bool     $own_only Whether to read the plugin's own key only.
	 * @return list<array{label: string, value: string}>
	 */
	private function rows( WC_Order $order, bool $own_only ): array {
		$rows    = array();
		$current = $this->definitions->all();

		foreach ( $current as $field_key => $definition ) {
			$keys   = $own_only ? array( '_' . $field_key ) : $this->meta_keys( (string) $field_key );
			$rows[] = $this->row( $order, $keys, $definition, (string) $field_key );
		}

		// A field deleted from the settings since the order: WooCommerce no
		// longer lists its block answer either, so every key is read.
		foreach ( array_diff_key( $this->labels->of( $order ), $current ) as $field_key => $kept ) {
			$rows[] = $this->row( $order, $this->meta_keys( $field_key ), $kept, $field_key );
		}

		return array_values( array_filter( $rows ) );
	}

	/**
	 * Build the row of one field, or nothing when the order has no answer to it.
	 *
	 * @param WC_Order             $order      Current order.
	 * @param array<int, string>   $meta_keys  Keys to read, in order.
	 * @param array<string, mixed> $definition Field definition, with `label` and `type`.
	 * @param string               $field_key  Field identifier.
	 * @return array{label: string, value: string}|null
	 */
	private function row( WC_Order $order, array $meta_keys, array $definition, string $field_key ): ?array {
		$value = $this->value( $order, $meta_keys );

		if ( '' === $value ) {
			return null;
		}

		return array(
			'label' => (string) $definition['label'],
			'value' => $this->display_value( $value, $definition, $field_key ),
		);
	}

	/**
	 * Present one stored answer.
	 *
	 * A select shows its choice label; a key no longer among the choices is
	 * still the customer's answer. The result passes through
	 * `scfe_order_field_display_value`, so an add-on can present the answers
	 * of the field types it owns, such as dates in the site's date format.
	 *
	 * @param string               $value      Stored answer.
	 * @param array<string, mixed> $definition Field definition.
	 * @param string               $field_key  Field identifier.
	 */
	private function display_value( string $value, array $definition, string $field_key ): string {
		$display = (string) ( $definition['choices'][ $value ] ?? $value );

		/**
		 * Filter how a custom field's answer is shown on order screens and in emails.
		 *
		 * @param string               $display    Answer as Lite would show it.
		 * @param array<string, mixed> $definition Field definition, with `label` and `type`.
		 * @param string               $field_key  Field identifier.
		 */
		$filtered = apply_filters( 'scfe_order_field_display_value', $display, $definition, $field_key );

		return is_string( $filtered ) && '' !== $filtered ? $filtered : $display;
	}

	/**
	 * Read one field's answer from the first of its keys that holds one.
	 *
	 * @param WC_Order           $order     Current order.
	 * @param array<int, string> $meta_keys Keys to read, in order.
	 */
	private function value( WC_Order $order, array $meta_keys ): string {
		foreach ( $meta_keys as $meta_key ) {
			$value = $order->get_meta( $meta_key, true );

			if ( is_scalar( $value ) && '' !== (string) $value ) {
				return (string) $value;
			}
		}

		return '';
	}

	/**
	 * Return the keys an answer to this field could be stored under.
	 *
	 * @param string $field_key Stored field key.
	 * @return list<string>
	 */
	private function meta_keys( string $field_key ): array {
		// The classic key first: it is the one this plugin writes, and on a
		// classic store it is the only one that will ever hold anything.
		$keys = array( '_' . $field_key );

		$section  = $this->section( $field_key );
		$block_id = $this->block_fields->field_id( $section, $field_key );

		if ( '' === $block_id ) {
			return $keys;
		}

		$prefixes = 'order' === $section ? array( self::OTHER_PREFIX ) : self::ADDRESS_PREFIXES;

		foreach ( $prefixes as $prefix ) {
			// The prefix already carries its own leading underscore.
			$keys[] = $prefix . $block_id;
		}

		return $keys;
	}

	/**
	 * Work out which section a stored key belongs to.
	 *
	 * @param string $field_key Stored field key.
	 */
	private function section( string $field_key ): string {
		foreach ( array( 'billing', 'shipping' ) as $section ) {
			if ( str_starts_with( $field_key, $section . '_' ) ) {
				return $section;
			}
		}

		return 'order';
	}
}
