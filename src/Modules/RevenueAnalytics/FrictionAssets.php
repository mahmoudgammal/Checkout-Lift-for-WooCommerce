<?php
/**
 * Checkout friction script loading.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks;
use DesignTich\SimpleCheckoutFieldsEditor\Modules\CartTracking\CaptureController;

/**
 * Loads the friction script only where it reports anything: the checkout
 * page, on either checkout, when the visitor is recorded.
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
	 * Enqueue the script on the checkout page for a recorded visitor.
	 *
	 * The classic checkout gets it without the block's data stores: there it
	 * reports only returns to a field and the visit's source, and the
	 * server's own hooks record the rest.
	 */
	public function enqueue(): void {
		if ( ! is_checkout() || is_order_received_page() || is_checkout_pay_page() || ! $this->policy->records_visitor() ) {
			return;
		}

		$block = $this->blocks->in_use();

		wp_enqueue_script( self::HANDLE, $this->plugin_url . 'assets/js/checkout-friction.js', $block ? array( 'wp-data' ) : array(), $this->version, true );
		wp_localize_script(
			self::HANDLE,
			'scfe_friction',
			array(
				'endpoint'   => rest_url( CaptureController::NAMESPACE . CheckoutEventsController::ROUTE ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'checkout'   => $block ? 'block' : 'classic',
				'fieldLimit' => CheckoutEventRepository::MAX_SAME_FAILURE,
				// The source is asked of the browser only when something keeps it.
				'source'     => false !== has_action( CheckoutEventRecorder::SOURCE_HOOK ),
			)
		);
	}
}
