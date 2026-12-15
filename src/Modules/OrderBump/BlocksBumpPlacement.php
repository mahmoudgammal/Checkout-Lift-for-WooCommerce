<?php
/**
 * Where the order bump sits on the Checkout block.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * Puts the bump directly above the Place order block.
 *
 * WooCommerce does not let a block name the Place order area as its parent,
 * and a block forced into the fields area is drawn below the button. So the
 * bump's empty element is added in front of the Place order block when the
 * page is rendered (owner decision, 2026-12-05). The stored Checkout page is
 * not changed, and the bump is not seen in the page editor.
 */
final class BlocksBumpPlacement {

	/**
	 * Name of the bump's checkout block.
	 */
	public const BLOCK = 'checkout-lift/order-bump';

	private const MARKUP = '<div data-block-name="checkout-lift/order-bump" class="wp-block-checkout-lift-order-bump"></div>';

	/**
	 * Create the placement.
	 *
	 * @param BumpOffers $offers Whether the store offers a bump today, and which are shown.
	 * @param BumpStyles $styles The offer's stylesheet.
	 * @param BumpPlaces $places Which place this request draws the bump in.
	 */
	public function __construct(
		private BumpOffers $offers,
		private BumpStyles $styles,
		private BumpPlaces $places
	) {
	}

	/**
	 * Add the bump's element beside a rendered checkout block, when that
	 * block is where this request draws the bump, and its stylesheet to the
	 * page.
	 *
	 * @param mixed  $block_content Rendered checkout block.
	 * @param string $place         Place the block stands for.
	 * @param bool   $after         Whether the bump goes after the block.
	 * @return mixed
	 */
	public function place( $block_content, string $place = BumpPlaces::BEFORE_SUBMIT, bool $after = false ) {
		if ( ! is_string( $block_content ) || $this->places->current() !== $place || ! $this->offers->configured() ) {
			return $block_content;
		}

		$this->styles->enqueue();

		// The block draws the offers this shopper is shown.
		foreach ( $this->offers->shown() as $offer ) {
			/** This action is documented in ClassicBumpField::render(). */
			do_action( 'scfe_order_bump_shown', $offer->id() );
		}

		return $after ? $block_content . self::MARKUP : self::MARKUP . $block_content;
	}
}
