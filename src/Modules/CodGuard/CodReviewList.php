<?php
/**
 * Unconfirmed orders in the WooCommerce orders list.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

use WC_Order;

/**
 * A filter that shows only the orders not confirmed in time and still
 * open, and a column with each cash on delivery order's confirmation
 * state (owner decision D9, 2026-12-20). Works on the HPOS orders list and
 * on the posts list. Shown only while confirmation is switched on.
 */
final class CodReviewList {

	public const FILTER_ARG = 'scfe_cod_filter';

	public const UNCONFIRMED = 'unconfirmed';

	public const COLUMN = 'scfe_cod_confirmation';

	/**
	 * Most orders the filter lists, so the ID list stays bounded.
	 */
	private const MAX_IDS = 1000;

	/**
	 * Create the list additions.
	 *
	 * @param CodRepository $orders   Confirmation rows.
	 * @param CodSettings   $settings Merchant settings.
	 */
	public function __construct( private CodRepository $orders, private CodSettings $settings ) {
	}

	/**
	 * The filter's dropdown. `woocommerce_order_list_table_restrict_manage_orders`
	 * and `restrict_manage_posts`.
	 *
	 * @param mixed $order_type Order or post type of the list.
	 */
	public function dropdown( $order_type = '' ): void {
		if ( 'shop_order' !== $order_type || ! $this->settings->enabled() ) {
			return;
		}

		printf(
			'<label for="scfe-cod-filter" class="screen-reader-text">%6$s</label><select name="%1$s" id="scfe-cod-filter"><option value="">%2$s</option><option value="%3$s"%4$s>%5$s</option></select>',
			esc_attr( self::FILTER_ARG ),
			esc_html__( 'All cash on delivery confirmations', 'checkout-lift-for-woocommerce' ),
			esc_attr( self::UNCONFIRMED ),
			$this->filtering() ? ' selected="selected"' : '',
			esc_html__( 'Not confirmed in time', 'checkout-lift-for-woocommerce' ),
			esc_html__( 'Filter by cash on delivery confirmation', 'checkout-lift-for-woocommerce' )
		);
	}

	/**
	 * HPOS list. `woocommerce_shop_order_list_table_prepare_items_query_args`.
	 *
	 * @param mixed $args Arguments for `wc_get_orders()`.
	 * @return mixed
	 */
	public function hpos_args( $args ) {
		if ( ! is_array( $args ) || ! $this->filtering() ) {
			return $args;
		}

		$args['id'] = $this->ids();

		return $args;
	}

	/**
	 * Posts list. `request`, on the orders screen only.
	 *
	 * @param mixed $vars Query vars.
	 * @return mixed
	 */
	public function posts_vars( $vars ) {
		global $pagenow;

		if ( ! is_array( $vars ) || 'edit.php' !== $pagenow || 'shop_order' !== ( $vars['post_type'] ?? '' ) || ! $this->filtering() ) {
			return $vars;
		}

		$vars['post__in'] = $this->ids();

		return $vars;
	}

	/**
	 * Add the column after the order status.
	 *
	 * @param mixed $columns Columns.
	 * @return mixed
	 */
	public function columns( $columns ) {
		if ( ! is_array( $columns ) || ! $this->settings->enabled() ) {
			return $columns;
		}

		$added = array();

		foreach ( $columns as $key => $label ) {
			$added[ $key ] = $label;

			if ( 'order_status' === $key ) {
				$added[ self::COLUMN ] = __( 'COD confirmation', 'checkout-lift-for-woocommerce' );
			}
		}

		if ( ! isset( $added[ self::COLUMN ] ) ) {
			$added[ self::COLUMN ] = __( 'COD confirmation', 'checkout-lift-for-woocommerce' );
		}

		return $added;
	}

	/**
	 * HPOS cell. `woocommerce_shop_order_list_table_custom_column`.
	 *
	 * @param mixed $column Column key.
	 * @param mixed $order  Order of the row.
	 */
	public function hpos_cell( $column, $order ): void {
		if ( self::COLUMN === $column && $order instanceof WC_Order ) {
			$this->cell( $order );
		}
	}

	/**
	 * Posts cell. `manage_shop_order_posts_custom_column`.
	 *
	 * @param mixed $column  Column key.
	 * @param mixed $post_id Order ID.
	 */
	public function posts_cell( $column, $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}

		$order = wc_get_order( absint( $post_id ) );

		if ( $order instanceof WC_Order ) {
			$this->cell( $order );
		}
	}

	/**
	 * The state of one order; only cash on delivery orders are looked up.
	 *
	 * @param WC_Order $order Order.
	 */
	private function cell( WC_Order $order ): void {
		if ( CodStarter::GATEWAY !== $order->get_payment_method() ) {
			return;
		}

		$row = $this->orders->find_by_order( $order->get_id() );

		if ( null !== $row ) {
			echo esc_html( CodState::label( CodState::of( $row ) ) );
		}
	}

	/**
	 * Order IDs the filter shows; 0 keeps an empty list empty.
	 *
	 * @return list<int>
	 */
	private function ids(): array {
		return array_merge( $this->orders->unconfirmed_order_ids( self::MAX_IDS ), array( 0 ) );
	}

	/**
	 * Whether the filter is chosen.
	 */
	private function filtering(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A list filter, like WooCommerce's own; it changes nothing.
		return $this->settings->enabled() && isset( $_GET[ self::FILTER_ARG ] ) && self::UNCONFIRMED === sanitize_key( wp_unslash( (string) $_GET[ self::FILTER_ARG ] ) );
	}
}
