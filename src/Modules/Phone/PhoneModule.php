<?php
/**
 * Phone feature composition entry.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\Phone;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module;

/**
 * Registers the Phone module's adapters for both checkouts.
 */
final class PhoneModule implements Module {

	/**
	 * Create the Phone module.
	 *
	 * @param PhoneAssets              $assets Phone asset adapter.
	 * @param ClassicCheckoutValidator $validator Classic checkout validation adapter.
	 * @param BlocksCheckoutValidator  $block_validator Checkout block validation adapter.
	 */
	public function __construct(
		private PhoneAssets $assets,
		private ClassicCheckoutValidator $validator,
		private BlocksCheckoutValidator $block_validator
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'phone';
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
		$this->assets->register_hooks();
		$this->validator->register_hooks();
		$this->block_validator->register_hooks();
	}
}
