<?php
/**
 * Checkout friction capture module.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module;

/**
 * Records checkout friction events on both checkouts, for the attempts the
 * Revenue Analytics module keeps.
 */
final class CheckoutFrictionModule implements Module {

	/**
	 * Create the module.
	 *
	 * @param ClassicFrictionCapture   $classic    Classic checkout hooks.
	 * @param BlockFrictionCapture     $block      Checkout block hooks on the server.
	 * @param CheckoutEventsController $controller Route for what only the browser sees.
	 * @param FrictionAssets           $assets     Browser script on the block checkout.
	 */
	public function __construct(
		private ClassicFrictionCapture $classic,
		private BlockFrictionCapture $block,
		private CheckoutEventsController $controller,
		private FrictionAssets $assets
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'checkout-friction';
	}

	/**
	 * {@inheritDoc}
	 */
	public function dependencies(): array {
		return array( 'revenue-analytics' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		$this->classic->register_hooks();
		$this->block->register_hooks();
		add_action( 'rest_api_init', array( $this->controller, 'register_routes' ) );
		add_action( 'wp_enqueue_scripts', array( $this->assets, 'enqueue' ) );
	}
}
