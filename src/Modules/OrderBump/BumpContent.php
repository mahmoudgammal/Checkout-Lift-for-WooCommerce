<?php
/**
 * What an order bump says to the shopper.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * The offer's title, description, price and image, the same on the classic
 * checkout and on the Checkout block.
 *
 * Price and image are WooCommerce's and WordPress's own markup. They are
 * returned as given: each checkout filters them where it prints them.
 */
final class BumpContent {

	/**
	 * Create the content.
	 *
	 * @param BumpProduct $products The offered product's name, variations and image.
	 * @param BumpPrice   $price    The offer's price, at the bump's offer price when it has one.
	 */
	public function __construct(
		private BumpProduct $products,
		private BumpPrice $price
	) {
	}

	/**
	 * The offer's four parts. The title is the merchant's, or the product's
	 * name when they wrote none; the image follows the merchant's choice and
	 * is empty when there is none to show. For a variable product the parts
	 * also list the variations to choose from, and the price is the selected
	 * variation's.
	 *
	 * @param BumpOffer $offer    The offer.
	 * @param int       $selected Variation shown selected; 0 for a product without variations.
	 * @return array{title: string, description: string, price: string, image: string, choices: list<array{id: int, label: string, price: string, open: list<array{key: string, label: string, options: list<array{value: string, label: string}>}>}>}
	 */
	public function parts( BumpOffer $offer, int $selected = 0 ): array {
		$bump       = $offer->bump();
		$product_id = $bump['product_id'];
		$choices    = array_map(
			fn( array $choice ): array => array(
				'id'    => $choice['id'],
				'label' => $choice['label'],
				'price' => $this->price_html( $bump, $choice['id'] ),
				'open'  => $choice['open'],
			),
			$this->products->choices( $product_id )
		);
		$prices     = array_column( $choices, 'price', 'id' );

		return array(
			'title'       => '' !== $bump['title'] ? $bump['title'] : $this->products->name( $product_id ),
			'description' => $bump['description'],
			'price'       => $prices[ $selected ] ?? $this->price_html( $bump, $product_id ),
			'image'       => $this->image( $bump['image'], $bump['image_id'], $product_id ),
			'choices'     => $choices,
		);
	}

	/**
	 * A product's or variation's price as the offer shows it.
	 *
	 * @param array{id: string, enabled: bool, product_id: int, title: string, description: string, image: string, image_id: int} $bump       The bump.
	 * @param int                                                                                                                 $product_id Product or variation.
	 */
	private function price_html( array $bump, int $product_id ): string {
		$product = $this->products->product( $product_id );

		return null === $product ? '' : $this->price->html( $bump, $product );
	}

	/**
	 * The image the merchant chose for the offer, as markup.
	 *
	 * @param string $choice     One of BumpSettings::IMAGES.
	 * @param int    $image_id   Media library image, for a custom image.
	 * @param int    $product_id Offered product.
	 */
	private function image( string $choice, int $image_id, int $product_id ): string {
		if ( BumpSettings::IMAGE_NONE === $choice ) {
			return '';
		}

		if ( BumpSettings::IMAGE_CUSTOM === $choice ) {
			return wp_get_attachment_image( $image_id, 'thumbnail' );
		}

		return $this->products->image_html( $product_id );
	}
}
