<?php
/**
 * The order bump's script on the Checkout block.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

/**
 * Hands the bump's block script to the Checkout block.
 *
 * WooCommerce loads a checkout block's script only through its integration
 * registry: an ordinary footer script runs after the checkout has read the
 * registry and nothing is drawn. The script is registered only for a store
 * that offers a bump today, and gets the words it tells a screen reader as
 * its script data.
 */
final class BlocksBumpIntegration implements IntegrationInterface {

	private const HANDLE = 'scfe-order-bump-block';

	/**
	 * Create the integration.
	 *
	 * @param BumpOffers       $offers       Whether the store offers a bump today.
	 * @param BumpAnnouncement $announcement What a screen reader is told.
	 * @param string           $plugin_url   Plugin directory URL with trailing slash.
	 * @param string           $version      Plugin version.
	 */
	public function __construct(
		private BumpOffers $offers,
		private BumpAnnouncement $announcement,
		private string $plugin_url,
		private string $version
	) {
	}

	/**
	 * Join the Checkout block's integrations.
	 *
	 * @param mixed $registry WooCommerce's integration registry.
	 */
	public function join( $registry ): void {
		if ( is_object( $registry ) && method_exists( $registry, 'register' ) ) {
			$registry->register( $this );
		}
	}

	/** {@inheritDoc} */
	public function get_name() {
		return BlocksBumpCart::NAMESPACE;
	}

	/** {@inheritDoc} */
	public function initialize() {
		if ( ! $this->offers->configured() ) {
			return;
		}

		wp_register_script(
			self::HANDLE,
			$this->plugin_url . 'assets/js/order-bump-block.js',
			array( 'wc-blocks-checkout', 'wc-price-format', 'wc-settings', 'wp-a11y', 'wp-data', 'wp-element' ),
			$this->version,
			true
		);
	}

	/** {@inheritDoc} */
	public function get_script_handles() {
		return wp_script_is( self::HANDLE, 'registered' ) ? array( self::HANDLE ) : array();
	}

	/** {@inheritDoc} */
	public function get_editor_script_handles() {
		return array();
	}

	/** {@inheritDoc} */
	public function get_script_data() {
		return $this->offers->configured() ? $this->announcement->messages() : array();
	}
}
