<?php
/**
 * Subjects of checkout events.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository;
use DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\BlocksCustomFields;

/**
 * Turns the field, payment method or shipping rate an event names into a
 * stored subject, and refuses what it cannot vouch for.
 *
 * Posted forms and the browser are untrusted: a field must be one of the
 * checkout's fields, a payment method one of the store's gateways, and a
 * shipping rate the one the session holds as chosen. The block names a field by
 * its address group and field id (`shipping_first_name`, or
 * `shipping_scfe/custom-amv1sv9sh` for this plugin's fields); this plugin's
 * fields are stored under their settings key, as the classic checkout stores
 * them, so both checkouts count the same field together.
 */
final class CheckoutEventSubjects {

	/**
	 * Groups the block puts before a field id. `billing` and `shipping` were
	 * seen in the block's validation store (R05-WP00); `contact` and `order`
	 * are WooCommerce's other field locations and were not seen.
	 */
	private const GROUPS = array( 'billing', 'shipping', 'contact', 'order' );

	/**
	 * Create the resolver.
	 *
	 * @param CheckoutFieldsRepository $checkout_fields Stored field settings.
	 * @param BlocksCustomFields       $block_fields    Block ids of this plugin's fields.
	 */
	public function __construct(
		private CheckoutFieldsRepository $checkout_fields,
		private BlocksCustomFields $block_fields
	) {
	}

	/**
	 * The stored subject of a field the block reports, or `other`.
	 *
	 * @param string $reported Field id from the block's validation store.
	 */
	public function field( string $reported ): string {
		if ( in_array( $reported, $this->checkout_field_keys(), true ) ) {
			return $reported;
		}

		return $this->own_fields()[ $this->without_group( $reported ) ] ?? CheckoutEvent::SUBJECT_OTHER;
	}

	/**
	 * Whether a payment method is one of the store's gateways.
	 *
	 * @param string $method Gateway id.
	 */
	public function is_gateway( string $method ): bool {
		if ( ! function_exists( 'WC' ) || null === WC()->payment_gateways() ) {
			return false;
		}

		return in_array( $method, array_map( 'strval', array_keys( WC()->payment_gateways()->payment_gateways() ) ), true );
	}

	/**
	 * Whether a shipping rate is the one WooCommerce holds as chosen for the
	 * first package of this session's cart, the package the classic checkout
	 * is read for.
	 *
	 * @param string $rate_id Rate id, such as `flat_rate:1`.
	 */
	public function is_chosen_rate( string $rate_id ): bool {
		$session = function_exists( 'WC' ) ? WC()->session : null;
		$chosen  = is_object( $session ) ? $session->get( 'chosen_shipping_methods', array() ) : array();
		$first   = is_array( $chosen ) ? reset( $chosen ) : false;

		return '' !== $rate_id && is_string( $first ) && $first === $rate_id;
	}

	/**
	 * Remove a known group prefix from a block field id.
	 *
	 * @param string $reported Field id from the block.
	 */
	private function without_group( string $reported ): string {
		foreach ( self::GROUPS as $group ) {
			if ( str_starts_with( $reported, $group . '_' ) ) {
				return substr( $reported, strlen( $group ) + 1 );
			}
		}

		return '';
	}

	/**
	 * This plugin's custom fields, block id => settings key.
	 *
	 * @return array<string, string>
	 */
	private function own_fields(): array {
		$fields = array();

		foreach ( $this->checkout_fields->fields() as $section => $section_fields ) {
			foreach ( $section_fields as $key => $settings ) {
				if ( empty( $settings['custom'] ) ) {
					continue;
				}

				$block_id = $this->block_fields->field_id( (string) $section, (string) $key );

				if ( '' !== $block_id ) {
					$fields[ $block_id ] = (string) $key;
				}
			}
		}

		return $fields;
	}

	/**
	 * Keys of the checkout's fields, from every section.
	 *
	 * @return array<string>
	 */
	private function checkout_field_keys(): array {
		if ( ! function_exists( 'WC' ) || ! is_callable( array( WC(), 'checkout' ) ) ) {
			return array();
		}

		$keys = array();

		foreach ( WC()->checkout()->get_checkout_fields() as $section ) {
			$keys = array_merge( $keys, is_array( $section ) ? array_map( 'strval', array_keys( $section ) ) : array() );
		}

		return $keys;
	}
}
