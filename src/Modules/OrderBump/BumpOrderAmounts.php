<?php
/**
 * What an order's bump lines brought in, and what was refunded of it.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\OrderRefunds;
use WC_Order;
use WC_Order_Item_Product;

/**
 * Adds up bump revenue per bump, from the order's own lines.
 *
 * Bump revenue is the line's total after discounts plus its tax, as recovery
 * revenue is counted (owner decision, 2026-12-05). Sums are made in the
 * currency's smallest unit with WooCommerce's precision functions.
 */
final class BumpOrderAmounts {

	/**
	 * Create the calculator.
	 *
	 * @param BumpOrderLine $lines Finds the order's bump lines.
	 */
	public function __construct( private BumpOrderLine $lines ) {
	}

	/**
	 * Revenue of each bump in the order.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, string> Amount by bump id, as a decimal string.
	 */
	public function placed( WC_Order $order ): array {
		return array_map( array( $this, 'decimal' ), $this->sold( $this->lines->of( $order ) ) );
	}

	/**
	 * What has been refunded of each bump in the order.
	 *
	 * Only refunds made against the bump's own line are counted; a refund of
	 * an amount with no line cannot be said to be the bump's. An order whose
	 * status is refunded has every bump refunded in full. A refund never
	 * counts for more than the bump brought in.
	 *
	 * @param WC_Order $order   Order.
	 * @param int      $created Refund that is being created, if any; see OrderRefunds.
	 * @return array<string, string> Refunded amount by bump id, as a decimal string.
	 */
	public function refunded( WC_Order $order, int $created = 0 ): array {
		$lines  = $this->lines->of( $order );
		$placed = $this->sold( $lines );
		$minor  = array_fill_keys( array_keys( $placed ), 0 );

		if ( $order->has_status( 'refunded' ) ) {
			return array_map( array( $this, 'decimal' ), $placed );
		}

		foreach ( OrderRefunds::of( $order, $created ) as $refund ) {
			foreach ( $refund->get_items( 'line_item' ) as $refund_item ) {
				$of = absint( $refund_item->get_meta( '_refunded_item_id', true ) );

				if ( $refund_item instanceof WC_Order_Item_Product && isset( $lines[ $of ] ) ) {
					$minor[ $lines[ $of ]['bump'] ] += abs( $this->minor( $refund_item->get_total(), $refund_item->get_total_tax() ) );
				}
			}
		}

		foreach ( $minor as $bump_id => $refunded ) {
			$minor[ $bump_id ] = min( $refunded, $placed[ $bump_id ] );
		}

		return array_map( array( $this, 'decimal' ), $minor );
	}

	/**
	 * What each bump's lines sold for, in the currency's smallest unit.
	 *
	 * @param array<int, array{bump: string, item: WC_Order_Item_Product}> $lines Bump lines by item id.
	 * @return array<string, int>
	 */
	private function sold( array $lines ): array {
		$minor = array();

		foreach ( $lines as $line ) {
			$minor[ $line['bump'] ] = ( $minor[ $line['bump'] ] ?? 0 ) + $this->minor( $line['item']->get_total(), $line['item']->get_total_tax() );
		}

		return $minor;
	}

	/**
	 * A line's total and tax together, in the currency's smallest unit.
	 *
	 * @param mixed $total Line total.
	 * @param mixed $tax   Line tax.
	 */
	private function minor( $total, $tax ): int {
		return (int) round( wc_add_number_precision( (float) $total ) + wc_add_number_precision( (float) $tax ) );
	}

	/**
	 * An amount in the smallest unit as a storable decimal, never negative.
	 *
	 * @param int $minor Amount in the smallest unit.
	 */
	private function decimal( int $minor ): string {
		return (string) wc_format_decimal( wc_remove_number_precision( max( 0, $minor ) ), 4 );
	}
}
