<?php
/**
 * The order bump on the Checkout block.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * Registers the three parts the Checkout block needs: the bump in the Store
 * API cart, the block's script, and its place above the Place order block.
 */
final class BlocksBump {

	/**
	 * Create the block support.
	 *
	 * @param BlocksBumpCart        $cart        The bump in the Store API cart.
	 * @param BlocksBumpIntegration $integration The block's script.
	 * @param BlocksBumpPlacement   $placement   Where the block sits.
	 */
	public function __construct(
		private BlocksBumpCart $cart,
		private BlocksBumpIntegration $integration,
		private BlocksBumpPlacement $placement
	) {
	}

	/**
	 * Register the Checkout block hooks.
	 */
	public function register_hooks(): void {
		// WooCommerce may have loaded its blocks before this plugin's modules boot.
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->cart->register();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this->cart, 'register' ) );
		}

		add_action( 'woocommerce_blocks_checkout_block_registration', array( $this->integration, 'join' ) );
		foreach ( BumpPlaces::all() as $place => $where ) {
			add_filter(
				'render_block_' . $where['block'],
				fn( $block_content ) => $this->placement->place( $block_content, $place, $where['after'] )
			);
		}
	}
}
