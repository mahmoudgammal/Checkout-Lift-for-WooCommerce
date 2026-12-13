<?php
/**
 * The order bump's script on the classic checkout.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * Loads the script that tells a screen reader what an answer did to the
 * order, and keeps the keyboard on the control WooCommerce redraws. It is
 * loaded by the offer itself, so a checkout that draws none never gets it.
 */
final class ClassicBumpScript {

	public const HANDLE = 'scfe-order-bump-classic';

	/**
	 * Create the loader.
	 *
	 * @param BumpAnnouncement $announcement What a screen reader is told.
	 * @param string           $plugin_url   Plugin directory URL with trailing slash.
	 * @param string           $version      Plugin version.
	 */
	public function __construct(
		private BumpAnnouncement $announcement,
		private string $plugin_url,
		private string $version
	) {
	}

	/**
	 * Enqueue the script in the footer of the page that draws an offer.
	 */
	public function enqueue(): void {
		wp_enqueue_script( self::HANDLE, $this->plugin_url . 'assets/js/order-bump-classic.js', array( 'jquery', 'wp-a11y' ), $this->version, true );
		wp_localize_script( self::HANDLE, 'scfeOrderBumpMessages', $this->announcement->messages() );
	}
}
