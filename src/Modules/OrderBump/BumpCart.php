<?php
/**
 * The order bump as a line in the cart.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use WC_Cart;

/**
 * Adds, finds and removes the cart line a shopper accepted as a bump.
 *
 * The bump is an ordinary WooCommerce cart line with a marker in its item
 * data, so totals, tax, shipping, stock and coupons treat it as any other
 * line. A marked line counts as the bump only while it holds the product the
 * store offers today, in any of its variations: after the merchant offers another product, an older
 * marked line is a line like the rest.
 *
 * The marker holds the id of the bump that added the line; carts marked
 * before a store could have several bumps hold `true`, which stands for Lite's
 * `main`. A line belongs to whichever bump offers its product, since a product
 * is offered by one bump only.
 */
final class BumpCart {

	/**
	 * Cart item data key that marks the bump's line.
	 */
	public const MARKER = 'scfe_order_bump';

	/**
	 * Whether the cart holds this product as an accepted bump.
	 *
	 * @param int $product_id Product the store offers.
	 */
	public function accepted( int $product_id ): bool {
		return array() !== $this->bump_keys( $product_id );
	}

	/**
	 * Whether the product may be offered to this cart: the shopper is buying
	 * something, and it is not this product already.
	 *
	 * @param int $product_id Product the store offers.
	 */
	public function can_take( int $product_id ): bool {
		$lines = $this->lines();

		foreach ( $lines as $line ) {
			if ( $this->product_of( $line ) === $product_id ) {
				return false;
			}
		}

		return array() !== $lines;
	}

	/**
	 * The variation the accepted bump holds; 0 when the bump is not in the
	 * cart or the product has no variations.
	 *
	 * @param int $product_id Product the store offers.
	 */
	public function variation( int $product_id ): int {
		$line = $this->bump_line( $product_id );

		return null === $line ? 0 : absint( $line['variation_id'] ?? 0 );
	}

	/**
	 * The attribute values the accepted bump holds, as the cart keys them;
	 * none when the bump is not in the cart or the product has no variations.
	 *
	 * @param int $product_id Product the store offers.
	 * @return array<string, string>
	 */
	public function attributes( int $product_id ): array {
		$line       = $this->bump_line( $product_id );
		$attributes = null !== $line && is_array( $line['variation'] ?? null ) ? $line['variation'] : array();

		return array_map( 'strval', array_filter( $attributes, 'is_scalar' ) );
	}

	/**
	 * The accepted bump's cart line, when the cart holds it.
	 *
	 * @param int $product_id Product the store offers.
	 * @return array<string, mixed>|null
	 */
	private function bump_line( int $product_id ): ?array {
		$keys = $this->bump_keys( $product_id );
		$line = array() === $keys ? null : $this->lines()[ $keys[0] ];

		return is_array( $line ) ? $line : null;
	}

	/**
	 * Add one unit of the product as the bump, unless it is already there.
	 *
	 * @param int                   $product_id   Product the store offers.
	 * @param int                   $variation_id Variation the shopper chose, for a variable product.
	 * @param array<string, string> $attributes   That variation's attributes.
	 * @param string                $bump_id      The bump that adds it.
	 */
	public function add( int $product_id, int $variation_id = 0, array $attributes = array(), string $bump_id = BumpSettings::BUMP_ID ): bool {
		$cart = $this->cart();

		if ( null === $cart ) {
			return false;
		}

		if ( $this->accepted( $product_id ) ) {
			return true;
		}

		$key = $cart->add_to_cart( $product_id, 1, $variation_id, $attributes, array( self::MARKER => $bump_id ) );

		return is_string( $key ) && '' !== $key;
	}

	/**
	 * Take the bump out of the cart.
	 *
	 * @param int $product_id Product the store offers.
	 */
	public function remove( int $product_id ): void {
		$cart = $this->cart();

		if ( null === $cart ) {
			return;
		}

		foreach ( $this->bump_keys( $product_id ) as $key ) {
			$cart->remove_cart_item( $key );
		}
	}

	/**
	 * Whether a cart line is this product's accepted bump.
	 *
	 * @param mixed $line       Cart line.
	 * @param int   $product_id Product the store offers.
	 */
	public function is_bump( $line, int $product_id ): bool {
		return is_array( $line ) && ! empty( $line[ self::MARKER ] ) && $product_id > 0 && $this->product_of( $line ) === $product_id;
	}

	/**
	 * Keys of the cart lines that are this product's accepted bump.
	 *
	 * @param int $product_id Product the store offers.
	 * @return list<string>
	 */
	private function bump_keys( int $product_id ): array {
		$keys = array();

		foreach ( $this->lines() as $key => $line ) {
			if ( $this->is_bump( $line, $product_id ) ) {
				$keys[] = (string) $key;
			}
		}

		return $keys;
	}

	/**
	 * The product a cart line holds.
	 *
	 * @param mixed $line Cart line.
	 */
	private function product_of( $line ): int {
		return is_array( $line ) ? absint( $line['product_id'] ?? 0 ) : 0;
	}

	/**
	 * The cart's lines by key; none when there is no cart in this request.
	 *
	 * @return array<int|string, mixed>
	 */
	private function lines(): array {
		$cart = $this->cart();

		return null === $cart ? array() : $cart->get_cart();
	}

	/**
	 * The shopper's cart, when this request has one.
	 */
	private function cart(): ?WC_Cart {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;

		return $cart instanceof WC_Cart ? $cart : null;
	}
}
