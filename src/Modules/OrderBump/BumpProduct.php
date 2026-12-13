<?php
/**
 * Which products an order bump may offer.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use WC_Product;
use WC_Product_Attribute;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_Term;

/**
 * Says whether a product can be offered as a bump right now, and if not, why.
 *
 * A bump adds one unit of a product at checkout, so the product must be one
 * a shopper could buy and receive today: a simple product, or a variable
 * product with at least one variation that can be. A product or variation on
 * backorder is not offered; a variation left open to any value of an
 * attribute is offered with a choice of that value (owner decisions,
 * 2026-12-05).
 *
 * The type is the product's own, exactly: a subscription, a bundle or any
 * other type an extension adds is not offered, also when its class answers
 * to "simple" or "variable" as well. A product sold individually is offered
 * like any other: a bump adds one unit, and is not shown while the product
 * is already in the cart (owner decisions, 2026-12-13).
 */
final class BumpProduct {

	/**
	 * No product is chosen, or it no longer exists.
	 */
	public const MISSING = 'missing';

	/**
	 * The product is neither a simple nor a variable product.
	 */
	public const WRONG_TYPE = 'type';

	/**
	 * The product cannot be bought and received today.
	 */
	public const UNAVAILABLE = 'unavailable';

	/**
	 * Variations offered per product, as read for this request.
	 *
	 * @var array<int, list<array{id: int, label: string, open: list<array{key: string, label: string, options: list<array{value: string, label: string}>}>}>>
	 */
	private array $choices = array();

	/**
	 * Why a product cannot be offered, or an empty string when it can.
	 *
	 * @param int $product_id Product id.
	 */
	public function problem( int $product_id ): string {
		$product = $this->product( $product_id );

		if ( null === $product ) {
			return self::MISSING;
		}

		$type = $product->get_type();

		if ( 'variable' === $type ) {
			return 'publish' === $product->get_status() && array() !== $this->choices( $product_id ) ? '' : self::UNAVAILABLE;
		}

		if ( 'simple' !== $type ) {
			return self::WRONG_TYPE;
		}

		return $this->buyable( $product ) ? '' : self::UNAVAILABLE;
	}

	/**
	 * The variations of a variable product a shopper may choose from, in the
	 * product's own order. A product without variations has none.
	 *
	 * A variation that leaves an attribute open ("any") lists, under `open`,
	 * each such attribute with the values the product allows for it: the
	 * shopper picks one more value for it (owner decision, 2026-12-05).
	 *
	 * @param int $product_id Product id.
	 * @return list<array{id: int, label: string, open: list<array{key: string, label: string, options: list<array{value: string, label: string}>}>}>
	 */
	public function choices( int $product_id ): array {
		if ( ! isset( $this->choices[ $product_id ] ) ) {
			$this->choices[ $product_id ] = $this->offered_variations( $product_id );
		}

		return $this->choices[ $product_id ];
	}

	/**
	 * A variation's attributes as the cart takes them; none for anything
	 * that is not a variation.
	 *
	 * @param int $variation_id Variation id.
	 * @return array<string, string>
	 */
	public function attributes( int $variation_id ): array {
		$variation = $this->product( $variation_id );

		return $variation instanceof WC_Product_Variation ? $variation->get_variation_attributes() : array();
	}

	/**
	 * The product's name, or an empty string when it does not exist.
	 *
	 * @param int $product_id Product id.
	 */
	public function name( int $product_id ): string {
		$product = $this->product( $product_id );

		return null === $product ? '' : $product->get_name();
	}

	/**
	 * The address of the product's own image at thumbnail size, WooCommerce's
	 * placeholder when it has none, or an empty string for no product.
	 *
	 * @param int $product_id Product id.
	 */
	public function image_url( int $product_id ): string {
		$product = $this->product( $product_id );

		if ( null === $product ) {
			return '';
		}

		$url = $product->get_image_id() ? wp_get_attachment_image_url( (int) $product->get_image_id(), 'thumbnail' ) : false;

		return is_string( $url ) ? $url : wc_placeholder_img_src( 'thumbnail' );
	}

	/**
	 * The price the shop shows for the product, as plain text with its
	 * currency: the current price (the lowest of a variable product), without
	 * the struck-through regular price or the screen-reader words WooCommerce
	 * adds to its price markup. Empty for no product.
	 *
	 * @param int $product_id Product id.
	 */
	public function price_text( int $product_id ): string {
		$product = $this->product( $product_id );

		return null === $product ? '' : trim( html_entity_decode( wp_strip_all_tags( wc_price( wc_get_price_to_display( $product ) ) ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * The product's own image as markup, or an empty string when it has none.
	 *
	 * @param int $product_id Product id.
	 */
	public function image_html( int $product_id ): string {
		$product = $this->product( $product_id );

		return null === $product ? '' : (string) $product->get_image( 'woocommerce_gallery_thumbnail', array(), false );
	}

	/**
	 * Read the variations a shopper may choose from.
	 *
	 * @param int $product_id Product id.
	 * @return list<array{id: int, label: string, open: list<array{key: string, label: string, options: list<array{value: string, label: string}>}>}>
	 */
	private function offered_variations( int $product_id ): array {
		$product = $this->product( $product_id );
		$choices = array();

		if ( ! $product instanceof WC_Product_Variable || 'variable' !== $product->get_type() ) {
			return $choices;
		}

		$allowed = $this->allowed_values( $product );

		foreach ( $product->get_visible_children() as $variation_id ) {
			$variation = $this->product( (int) $variation_id );

			if ( ! $variation instanceof WC_Product_Variation || ! $this->buyable( $variation ) ) {
				continue;
			}

			$open = array();

			foreach ( $variation->get_variation_attributes() as $key => $value ) {
				if ( '' !== $value ) {
					continue;
				}

				// An open attribute the product no longer lists values for cannot be completed.
				if ( ! isset( $allowed[ $key ] ) ) {
					continue 2;
				}

				$open[] = array_merge( array( 'key' => (string) $key ), $allowed[ $key ] );
			}

			// The set attribute values alone, as text: "Red, Large".
			$label = (string) wc_get_formatted_variation( $variation, true, false );

			$choices[] = array(
				'id'    => (int) $variation_id,
				// A variation with every attribute open is named by the attributes still to choose.
				'label' => '' !== $label ? $label : implode( ', ', array_column( $open, 'label' ) ),
				'open'  => $open,
			);
		}

		return $choices;
	}

	/**
	 * The values a variable product allows for each attribute it varies by,
	 * keyed as the cart keys them. Values are what the cart takes (a term's
	 * slug, or the text of a custom attribute); labels are what the shop shows.
	 *
	 * @param WC_Product_Variable $product Variable product.
	 * @return array<string, array{label: string, options: list<array{value: string, label: string}>}>
	 */
	private function allowed_values( WC_Product_Variable $product ): array {
		$allowed = array();

		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof WC_Product_Attribute || ! $attribute->get_variation() ) {
				continue;
			}

			$name    = $attribute->get_name();
			$names   = $attribute->is_taxonomy() ? $this->term_names( $product->get_id(), $name ) : array();
			$options = array();

			foreach ( $attribute->get_slugs() as $value ) {
				$options[] = array(
					'value' => (string) $value,
					'label' => $names[ $value ] ?? (string) $value,
				);
			}

			if ( array() !== $options ) {
				$allowed[ 'attribute_' . sanitize_title( $name ) ] = array(
					'label'   => (string) wc_attribute_label( $name, $product ),
					'options' => $options,
				);
			}
		}

		return $allowed;
	}

	/**
	 * Names of a product's terms in an attribute taxonomy, by slug.
	 *
	 * @param int    $product_id Product id.
	 * @param string $taxonomy   Attribute taxonomy.
	 * @return array<string, string>
	 */
	private function term_names( int $product_id, string $taxonomy ): array {
		$names = array();

		foreach ( wc_get_product_terms( $product_id, $taxonomy, array( 'fields' => 'all' ) ) as $term ) {
			if ( $term instanceof WP_Term ) {
				$names[ $term->slug ] = $term->name;
			}
		}

		return $names;
	}

	/**
	 * Whether a product or variation can be bought and received today.
	 *
	 * @param WC_Product $product Product or variation.
	 */
	private function buyable( WC_Product $product ): bool {
		return 'publish' === $product->get_status() && $product->is_purchasable() && $product->is_in_stock() && ! $product->is_on_backorder( 1 );
	}

	/**
	 * The product, when WooCommerce has one under this id.
	 *
	 * @param int $product_id Product id.
	 */
	public function product( int $product_id ): ?WC_Product {
		$product = $product_id > 0 && function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

		return $product instanceof WC_Product ? $product : null;
	}
}
