<?php
/**
 * What a bump's product costs in the offer.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use WC_Product;

/**
 * Lite offers a bump at the product's own price. Pro sets an offer price
 * through the `scfe_order_bump_price` filter (owner decision, 2026-12-05:
 * Pro discounts every bump, Lite's first included). The price is asked for
 * on the server, from the product's current price, every time it is shown
 * or charged; the browser never sends one.
 */
final class BumpPrice {

	/**
	 * The offer price of one product of a bump, or null when it is offered
	 * at its own price. A filter value that is not a number of zero or more
	 * counts as no offer price.
	 *
	 * @param array{id: string, enabled: bool, product_id: int, title: string, description: string, image: string, image_id: int} $bump    The bump.
	 * @param WC_Product                                                                                                          $product The simple product or variation offered, as stored.
	 */
	public function offer( array $bump, WC_Product $product ): ?string {
		/**
		 * Filters the price a bump offers its product at.
		 *
		 * Return null to keep the product's own price. The product is read
		 * fresh for each call, so its price is the store's current price.
		 *
		 * @param string|null $price   Offer price, or null for the product's own price.
		 * @param array       $bump    The bump: id, product and what the shopper sees.
		 * @param WC_Product  $product The simple product or variation offered.
		 */
		$price = apply_filters( 'scfe_order_bump_price', null, $bump, $product );

		if ( ! is_numeric( $price ) || (float) $price < 0 ) {
			return null;
		}

		return wc_format_decimal( (string) $price, wc_get_price_decimals() );
	}

	/**
	 * The price as the offer shows it: the product's own price, or that
	 * price struck through beside the offer price, both as the shop shows
	 * prices (with or without tax).
	 *
	 * @param array{id: string, enabled: bool, product_id: int, title: string, description: string, image: string, image_id: int} $bump    The bump.
	 * @param WC_Product                                                                                                          $product The simple product or variation offered.
	 */
	public function html( array $bump, WC_Product $product ): string {
		$offer = $this->offer( $bump, $product );

		if ( null === $offer ) {
			return (string) $product->get_price_html();
		}

		return wc_format_sale_price(
			wc_format_decimal( wc_get_price_to_display( $product ) ),
			wc_format_decimal( wc_get_price_to_display( $product, array( 'price' => $offer ) ) )
		) . $product->get_price_suffix( $offer );
	}
}
