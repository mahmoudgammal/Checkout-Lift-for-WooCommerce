<?php
/**
 * The "Returned on delivery" order status.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

/**
 * WooCommerce has no status for a parcel the customer refused or never
 * collected. This one is set by the merchant, puts the stock back the way
 * a cancellation does, and counts as a return.
 *
 * It is registered from the first time the merchant saves these settings
 * and stays registered after the feature is turned off, so orders already
 * in it keep showing in the order list.
 */
final class ReturnedStatus {

	public const SLUG = 'scfe-returned';

	public const KEY = 'wc-scfe-returned';

	/**
	 * Create the status.
	 *
	 * @param CodSettings $settings Merchant settings.
	 */
	public function __construct( private CodSettings $settings ) {
	}

	/**
	 * `woocommerce_register_shop_order_post_statuses`.
	 *
	 * @param mixed $statuses Status arguments by key.
	 * @return mixed
	 */
	public function register( $statuses ) {
		if ( ! is_array( $statuses ) || ! $this->settings->ever_saved() ) {
			return $statuses;
		}

		$statuses[ self::KEY ] = array(
			'label'                     => _x( 'Returned on delivery', 'Order status', 'checkout-lift-for-woocommerce' ),
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: number of orders. */
			'label_count'               => _n_noop( 'Returned on delivery <span class="count">(%s)</span>', 'Returned on delivery <span class="count">(%s)</span>', 'checkout-lift-for-woocommerce' ),
		);

		return $statuses;
	}

	/**
	 * `wc_order_statuses`: offered after Completed.
	 *
	 * @param mixed $statuses Labels by key.
	 * @return mixed
	 */
	public function add_to_list( $statuses ) {
		if ( ! is_array( $statuses ) || ! $this->settings->ever_saved() ) {
			return $statuses;
		}

		$label = _x( 'Returned on delivery', 'Order status', 'checkout-lift-for-woocommerce' );
		$list  = array();

		foreach ( $statuses as $key => $name ) {
			$list[ $key ] = $name;

			if ( 'wc-completed' === $key ) {
				$list[ self::KEY ] = $label;
			}
		}

		if ( ! isset( $list[ self::KEY ] ) ) {
			$list[ self::KEY ] = $label;
		}

		return $list;
	}

	/**
	 * `woocommerce_order_status_scfe-returned`: put the stock back. WooCommerce
	 * does it only for orders whose stock it reduced, and only once.
	 *
	 * @param mixed $order_id Order ID.
	 */
	public function restore_stock( $order_id ): void {
		if ( function_exists( 'wc_maybe_increase_stock_levels' ) ) {
			wc_maybe_increase_stock_levels( (int) $order_id );
		}
	}

	/**
	 * A parcel that came back was never paid, so WooCommerce Analytics leaves
	 * it out of revenue, as it does cancelled orders.
	 * `woocommerce_analytics_excluded_order_statuses`.
	 *
	 * @param mixed $statuses Statuses left out, without the `wc-` prefix.
	 * @return mixed
	 */
	public function exclude_from_reports( $statuses ) {
		if ( is_array( $statuses ) && ! in_array( self::SLUG, $statuses, true ) ) {
			$statuses[] = self::SLUG;
		}

		return $statuses;
	}
}
