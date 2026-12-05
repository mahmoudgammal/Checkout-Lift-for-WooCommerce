<?php
/**
 * The order bump's line in an order.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use WC_Order;
use WC_Order_Item_Product;

/**
 * Marks the order line that came from an accepted bump, and finds it again.
 *
 * WooCommerce builds order lines from cart lines on both checkouts through
 * the same hook, so one marker serves the classic checkout and the Store
 * API. The key starts with an underscore, which hides it from the customer;
 * the admin's order screen lists every key it is not told to hide, so the
 * key is added to WooCommerce's hidden keys too, and the line reads as an
 * ordinary product everywhere.
 */
final class BumpOrderLine {

	/**
	 * Order item meta key holding the bump's id.
	 */
	public const META = '_scfe_order_bump';

	/**
	 * Create the marker.
	 *
	 * @param BumpList $bumps The store's bumps.
	 * @param BumpCart $cart  Bumps as cart lines.
	 */
	public function __construct(
		private BumpList $bumps,
		private BumpCart $cart
	) {
	}

	/**
	 * Mark an order line built from a bump's cart line with that bump's id.
	 *
	 * A cart line marked for a product the store no longer offers, or left
	 * from a bump that has since been switched off, is an ordinary line.
	 *
	 * @param mixed $item          Order line being built.
	 * @param mixed $cart_item_key Cart line key, unused.
	 * @param mixed $values        Cart line.
	 */
	public function mark( $item, $cart_item_key, $values ): void {
		unset( $cart_item_key );

		if ( ! $item instanceof WC_Order_Item_Product ) {
			return;
		}

		foreach ( $this->bumps->all() as $bump ) {
			if ( $bump['enabled'] && $this->cart->is_bump( $values, $bump['product_id'] ) ) {
				$item->add_meta_data( self::META, $bump['id'], true );

				return;
			}
		}
	}

	/**
	 * Add the marker to the order item meta keys WooCommerce does not show on
	 * the admin's order screen.
	 *
	 * @param mixed $keys Hidden keys.
	 * @return mixed The keys with the marker, or what was given if it is not a list.
	 */
	public function hide( $keys ) {
		if ( ! is_array( $keys ) ) {
			return $keys;
		}

		$keys[] = self::META;

		return $keys;
	}

	/**
	 * The order's bump lines.
	 *
	 * @param WC_Order $order Order.
	 * @return array<int, array{bump: string, item: WC_Order_Item_Product}> By order item id.
	 */
	public function of( WC_Order $order ): array {
		$lines = array();

		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			$bump_id = $item instanceof WC_Order_Item_Product ? $item->get_meta( self::META, true ) : '';

			if ( is_string( $bump_id ) && '' !== $bump_id ) {
				$lines[ (int) $item_id ] = array(
					'bump' => $bump_id,
					'item' => $item,
				);
			}
		}

		return $lines;
	}
}
