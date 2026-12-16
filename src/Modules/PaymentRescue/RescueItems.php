<?php
/**
 * Whether the items of a failed order can still be paid for.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use WC_Order;

/**
 * Applies the stock rules of WooCommerce's order-pay page to a failed order,
 * with WooCommerce's own filters, so a reminder never sends the shopper to a
 * page that refuses the payment.
 *
 * Mirrors `WC_Shortcode_Checkout::order_pay()` in WooCommerce 11.3: products
 * that no longer exist are skipped, and nothing is checked once the order's
 * stock has been reduced.
 */
final class RescueItems {

	/**
	 * Whether every item of the order can be paid for now.
	 *
	 * @param WC_Order $order Failed order.
	 */
	public function payable( WC_Order $order ): bool {
		$data_store = $order->get_data_store();

		if ( is_object( $data_store ) && method_exists( $data_store, 'get_stock_reduced' ) && $data_store->get_stock_reduced( $order->get_id() ) ) {
			return true;
		}

		$needed = $this->quantities( $order );

		foreach ( $order->get_items() as $item ) {
			$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;

			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, applied as its order-pay page applies it.
			if ( ! apply_filters( 'woocommerce_pay_order_product_in_stock', $product->is_in_stock(), $product, $order ) ) {
				return false;
			}

			if ( ! $product->managing_stock() || $product->backorders_allowed() ) {
				continue;
			}

			$held     = wc_get_held_stock_quantity( $product, $order->get_id() );
			$required = $needed[ $product->get_stock_managed_by_id() ] ?? 0;

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, applied as its order-pay page applies it.
			if ( ! apply_filters( 'woocommerce_pay_order_product_has_enough_stock', ( $product->get_stock_quantity() >= ( $held + $required ) ), $product, $order ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Quantity the order needs of each stock-managing product.
	 *
	 * @param WC_Order $order Order.
	 * @return array<int, float|int>
	 */
	private function quantities( WC_Order $order ): array {
		$quantities = array();

		foreach ( $order->get_items() as $item ) {
			$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;

			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			$id                = $product->get_stock_managed_by_id();
			$quantities[ $id ] = ( $quantities[ $id ] ?? 0 ) + $item->get_quantity();
		}

		return $quantities;
	}
}
