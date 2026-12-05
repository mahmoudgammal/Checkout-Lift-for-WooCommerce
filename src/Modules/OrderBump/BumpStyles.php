<?php
/**
 * Stylesheet for the order bump at checkout.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * Loads the bump's stylesheet where the offer is drawn, and nowhere else: on
 * the store's checkout page, and wherever a Checkout block is rendered (a
 * page holding the block need not be the store's checkout page).
 */
final class BumpStyles {

	private const HANDLE = 'scfe-order-bump';

	/**
	 * Create the loader.
	 *
	 * @param BumpOffers $offers     Whether the store offers a bump today.
	 * @param string     $plugin_url Plugin directory URL with trailing slash.
	 * @param string     $version    Plugin version.
	 */
	public function __construct(
		private BumpOffers $offers,
		private string $plugin_url,
		private string $version
	) {
	}

	/**
	 * Enqueue the stylesheet on the checkout page of a store that offers a
	 * bump today.
	 */
	public function enqueue_on_checkout(): void {
		if ( ! is_checkout() || is_order_received_page() || is_checkout_pay_page() || ! $this->offers->configured() ) {
			return;
		}

		$this->enqueue();
	}

	/**
	 * Enqueue the stylesheet for an offer that is being drawn.
	 */
	public function enqueue(): void {
		wp_enqueue_style( self::HANDLE, $this->plugin_url . 'assets/css/order-bump.css', array(), $this->version );
	}
}
