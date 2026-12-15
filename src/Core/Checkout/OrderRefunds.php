<?php
/**
 * An order's refunds, including the one being created.
 *
 * @package CheckoutLift
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout;

use WC_Order;
use WC_Order_Refund;

/**
 * Reads an order's refunds for a `woocommerce_order_refunded` handler.
 *
 * Inside that hook the refund that fired it may not be in the order's list:
 * on WooCommerce 10.9.4 neither `WC_Order::get_refunds()` (its cached id
 * list) nor a fresh `wc_get_orders()` query returned it, so a refunded order
 * bump line stayed counted as revenue (Playground reconciliation, HANDOFF
 * 2026-12-14). The hook passes the refund's id, so that refund is read by id
 * and added when the list lacks it.
 */
final class OrderRefunds {

	/**
	 * The order's refunds.
	 *
	 * @param WC_Order $order   Order.
	 * @param int      $created Refund that fired the hook; 0 when there is none, such as after a deletion.
	 * @return array<int, object> Refund objects.
	 */
	public static function of( WC_Order $order, int $created = 0 ): array {
		$refunds = wc_get_orders(
			array(
				'type'   => 'shop_order_refund',
				'parent' => $order->get_id(),
				'limit'  => -1,
			)
		);
		$refunds = is_array( $refunds ) ? $refunds : array();

		if ( $created > 0 && ! self::listed( $refunds, $created ) ) {
			$refund = wc_get_order( $created );

			if ( $refund instanceof WC_Order_Refund && $refund->get_parent_id() === $order->get_id() ) {
				$refunds[] = $refund;
			}
		}

		return $refunds;
	}

	/**
	 * Whether a refund is in the list.
	 *
	 * @param array<int, object> $refunds Refunds.
	 * @param int                $id      Refund id.
	 */
	private static function listed( array $refunds, int $id ): bool {
		foreach ( $refunds as $refund ) {
			if ( $refund instanceof WC_Order_Refund && $refund->get_id() === $id ) {
				return true;
			}
		}

		return false;
	}
}
