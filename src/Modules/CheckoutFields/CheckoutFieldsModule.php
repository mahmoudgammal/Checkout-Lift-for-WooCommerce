<?php
/**
 * Base classic checkout fields module.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module;

/**
 * Registers the classic checkout field adapter.
 */
final class CheckoutFieldsModule implements Module {

	/**
	 * Create the checkout fields module.
	 *
	 * Seven parameters, over the four-argument ceiling (clean-code-guard rule 3):
	 * each is an independent hook adapter, and grouping them into one object
	 * would only rename this list.
	 *
	 * @param ClassicCheckoutAdapter       $classic_checkout Classic checkout hooks.
	 * @param ClassicFieldFormatValidation $classic_formats  Classic checkout answer formats.
	 * @param BlocksLocaleAdapter          $block_checkout   Block checkout hooks.
	 * @param BlocksCustomFields           $block_fields     Block checkout custom fields.
	 * @param CheckoutFieldsAssets         $assets           Checkout field assets.
	 * @param StoreApiRequiredFields       $store_api        Required fields on a classic store's Store API route.
	 * @param BlockWidthMigration          $width_migration  One-time width correction on block stores.
	 */
	public function __construct(
		private ClassicCheckoutAdapter $classic_checkout,
		private ClassicFieldFormatValidation $classic_formats,
		private BlocksLocaleAdapter $block_checkout,
		private BlocksCustomFields $block_fields,
		private CheckoutFieldsAssets $assets,
		private StoreApiRequiredFields $store_api,
		private BlockWidthMigration $width_migration
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'checkout-fields';
	}

	/**
	 * {@inheritDoc}
	 */
	public function dependencies(): array {
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		// Each adapter hooks only the checkout type it supports.
		$this->classic_checkout->register_hooks();
		$this->classic_formats->register_hooks();
		$this->block_checkout->register_hooks();
		$this->assets->register_hooks();
		$this->store_api->register_hooks();

		// Writes settings once, so it runs on an admin page, not a customer request.
		add_action( 'admin_init', array( $this->width_migration, 'run' ) );

		// Additional fields must register here to enter the Store API schema.
		add_action( 'woocommerce_init', array( $this->block_fields, 'register' ) );
	}
}
