<?php
/**
 * Order bump module.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module;
use DesignTich\SimpleCheckoutFieldsEditor\Modules\RecoveryDashboard\DashboardAssets;

/**
 * Registers the Order Bump screen and the endpoint behind it.
 *
 * On both checkouts the offer is drawn above the Place order button and the
 * shopper's answer becomes a cart line: the classic checkout reads its form,
 * the Checkout block uses the Store API cart. The order line that comes of
 * it is marked, and its revenue, impressions and acceptances are stored for
 * the Revenue Analytics screen.
 */
final class OrderBumpModule implements Module {

	/**
	 * Create the module.
	 *
	 * @param BumpPage              $page       Order Bump screen.
	 * @param DashboardAssets       $assets     Admin bundle, on that screen only.
	 * @param BumpController        $controller Protected settings endpoint.
	 * @param BumpArchiveController $archive    Protected endpoint of deleted bumps.
	 * @param ClassicBumpField      $field      The offer on the classic checkout.
	 * @param ClassicBumpChoice     $choice     The shopper's answer on the classic checkout.
	 * @param BumpStyles            $styles     Stylesheet, on the checkout page only.
	 * @param BlocksBump            $blocks     The offer on the Checkout block.
	 * @param BumpTracking          $tracking   Order line marker, stored revenue and events.
	 * @param BumpLines             $lines      Bump lines at their offer price, one unit each.
	 */
	public function __construct(
		private BumpPage $page,
		private DashboardAssets $assets,
		private BumpController $controller,
		private BumpArchiveController $archive,
		private ClassicBumpField $field,
		private ClassicBumpChoice $choice,
		private BumpStyles $styles,
		private BlocksBump $blocks,
		private BumpTracking $tracking,
		private BumpLines $lines
	) {
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'order-bump';
	}

	/** {@inheritDoc} */
	public function dependencies(): array {
		// The bump's revenue table is part of the plugin's schema.
		return array( 'database' );
	}

	/** {@inheritDoc} */
	public function boot(): void {
		// In the submenu after Revenue Analytics (21) and before Settings (30).
		add_action( 'admin_menu', array( $this->page, 'register_menu' ), 22 );
		add_action( 'admin_enqueue_scripts', array( $this->page, 'enqueue_media' ) );
		add_action( 'admin_enqueue_scripts', array( $this->assets, 'enqueue' ) );
		add_action( 'rest_api_init', array( $this->controller, 'register_routes' ) );
		add_action( 'rest_api_init', array( $this->archive, 'register_routes' ) );

		add_action( 'wp_enqueue_scripts', array( $this->styles, 'enqueue_on_checkout' ) );
		add_action( 'woocommerce_review_order_before_submit', array( $this->field, 'render' ) );
		add_action( 'woocommerce_checkout_update_order_review', array( $this->choice, 'from_review' ) );
		// After WooCommerce verified the checkout nonce, before it reads the cart.
		add_action( 'woocommerce_before_checkout_process', array( $this->choice, 'from_order' ) );

		$this->blocks->register_hooks();
		$this->tracking->register_hooks();
		$this->lines->register_hooks();
	}
}
