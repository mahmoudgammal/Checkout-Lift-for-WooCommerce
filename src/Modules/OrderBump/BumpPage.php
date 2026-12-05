<?php
/**
 * Order bump admin page.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Admin\AdminMenu;

/**
 * Registers the Order Bump screen and its React mount point.
 */
final class BumpPage {

	public const SLUG = 'scfe-order-bump';

	/**
	 * Register the submenu.
	 */
	public function register_menu(): void {
		add_submenu_page(
			AdminMenu::PARENT,
			__( 'Order Bump', 'checkout-lift-for-woocommerce' ),
			__( 'Order Bump', 'checkout-lift-for-woocommerce' ),
			AdminMenu::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Render the accessible loading fallback.
	 */
	public function render(): void {
		printf(
			'<div class="wrap"><div id="%s">%s</div></div>',
			esc_attr( self::SLUG ),
			esc_html__( 'Loading…', 'checkout-lift-for-woocommerce' )
		);
	}

	/**
	 * Load the media library on this screen, for the bump's own image.
	 *
	 * @param string $hook_suffix Current admin screen.
	 */
	public function enqueue_media( string $hook_suffix ): void {
		if ( str_contains( $hook_suffix, self::SLUG ) ) {
			wp_enqueue_media();
		}
	}
}
