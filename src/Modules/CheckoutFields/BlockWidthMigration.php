<?php
/**
 * One-time width correction for block stores.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\BlockFieldWidths;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository;

/**
 * Makes stored widths match what a block store already shows.
 *
 * Before 1.2.1 a stored width of 100% wrote no rule on the Checkout block, so
 * fields the block lays out at half width stayed at half width while the
 * editor said 100%. From 1.2.1 the block follows a stored 100%. So that no
 * store's checkout changes on update, each such field stored at 100% is set
 * to the block's own width once. Classic stores are left alone; a store that
 * switches to the block later is corrected then.
 *
 * The option records the fields changed and when, so the change can be
 * undone by hand: set each listed field's width back to 100.
 */
final class BlockWidthMigration {

	/**
	 * Option marking the correction as done.
	 */
	public const OPTION = 'scfe_block_width_migration';

	/**
	 * Create the migration.
	 *
	 * @param CheckoutFieldsRepository $checkout_fields Stored field settings.
	 * @param CheckoutBlocks           $blocks          Which checkout is configured.
	 */
	public function __construct(
		private CheckoutFieldsRepository $checkout_fields,
		private CheckoutBlocks $blocks
	) {
	}

	/**
	 * Whether the correction has run on this store.
	 */
	public static function done(): bool {
		return false !== get_option( self::OPTION, false );
	}

	/**
	 * Correct the stored widths once, on a block store.
	 */
	public function run(): void {
		if ( self::done() || ! $this->blocks->in_use() ) {
			return;
		}

		$stored  = $this->checkout_fields->fields();
		$changed = array();

		foreach ( array( 'billing', 'shipping' ) as $section ) {
			foreach ( $stored[ $section ] ?? array() as $field_key => $settings ) {
				if ( ! is_array( $settings ) || ! empty( $settings['custom'] ) || ! isset( $settings['width'] ) || 100 !== (int) $settings['width'] ) {
					continue;
				}

				$block_width = BlockFieldWidths::block_default( BlockFieldWidths::address_key( (string) $field_key ) );

				if ( 100 !== $block_width ) {
					$stored[ $section ][ $field_key ]['width'] = $block_width;
					$changed[]                                 = (string) $field_key;
				}
			}
		}

		// A failed save is retried on the next admin page instead of being marked done.
		if ( array() !== $changed && ! $this->checkout_fields->replace( $stored ) ) {
			return;
		}

		update_option(
			self::OPTION,
			array(
				'version' => 1,
				'changed' => $changed,
				'at'      => gmdate( 'Y-m-d H:i:s' ),
			),
			true // Autoloaded: the block checkout reads it on every page view.
		);
	}
}
