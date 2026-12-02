<?php
/**
 * Checkout block friction script loading.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks;
use DesignTich\SimpleCheckoutFieldsEditor\Modules\CartTracking\CaptureController;

/**
 * Loads the friction script only where it reports anything: the checkout
 * page, when the store uses the Checkout block and the visitor is recorded.
 */
final class FrictionAssets {

	private const HANDLE = 'scfe-checkout-friction';

	/**
	 * Create the loader.
	 *
	 * @param RecordingPolicy $policy     Who is recorded.
	 * @param CheckoutBlocks  $blocks     Checkout runtime.
	 * @param string          $plugin_url Plugin URL.
	 * @param string          $version    Plugin version.
	 */
	public function __construct(
		private RecordingPolicy $policy,
		private CheckoutBlocks $blocks,
		private string $plugin_url,
		private string $version
	) {
	}

	/**
	 * Enqueue the script on the block checkout for a recorded visitor.
	 */
	public function enqueue(): void {
		if ( ! is_checkout() || is_order_received_page() || is_checkout_pay_page() || ! $this->blocks->in_use() || ! $this->policy->records_visitor() ) {
			return;
		}

		wp_enqueue_script( self::HANDLE, $this->plugin_url . 'assets/js/checkout-friction.js', array( 'wp-data' ), $this->version, true );
		wp_localize_script(
			self::HANDLE,
			'scfe_friction',
			array(
				'endpoint' => rest_url( CaptureController::NAMESPACE . CheckoutEventsController::ROUTE ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
			)
		);
	}
}
