<?php
/**
 * A bump's cart line at its offer price.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use WC_Cart;
use WC_Product;

/**
 * Charges a bump's line the offer price, when there is one, at every cart
 * calculation on both checkouts. A line belongs to the switched-on bump that
 * offers its product, so a line left from a bump since switched off, or
 * restored from a recovered cart after the offer changed, is charged the
 * price of the bump as it is now (plan O7).
 *
 * WooCommerce has one price per line, so an offer price cannot cover one
 * unit of several: a line at an offer price is held at one unit (plan O4).
 * Should a line still hold more, it is charged the product's own price.
 */
final class BumpLines {

	/**
	 * Whether this request is calculating again after removing lines.
	 *
	 * @var bool
	 */
	private bool $dropping = false;

	/**
	 * Create the lines.
	 *
	 * @param BumpList  $bumps The store's bumps.
	 * @param BumpPrice $price The offer price of a bump's product.
	 */
	public function __construct(
		private BumpList $bumps,
		private BumpPrice $price
	) {
	}

	/**
	 * Hook into cart calculation and the quantity controls of both carts.
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'set_prices' ) );
		add_action( 'woocommerce_after_calculate_totals', array( $this, 'drop_unqualified' ) );
		add_filter( 'woocommerce_store_api_product_quantity_maximum', array( $this, 'maximum' ), 10, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_editable', array( $this, 'editable' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_quantity', array( $this, 'classic_quantity' ), 10, 3 );
		add_filter( 'woocommerce_update_cart_validation', array( $this, 'keep_one' ), 10, 4 );
	}

	/**
	 * Set each bump line of one unit to its offer price.
	 *
	 * @param mixed $cart Cart being calculated.
	 */
	public function set_prices( $cart ): void {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}

		foreach ( $cart->get_cart() as $line ) {
			$offer = $this->offer( $line );

			if ( null !== $offer && 1 === (int) $line['quantity'] && $line['data'] instanceof WC_Product ) {
				$line['data']->set_price( $offer );
			}
		}
	}

	/**
	 * Remove the line of each bump the cart no longer qualifies for, then
	 * calculate again without it (owner decision, 2026-12-05). A line whose
	 * bump is switched off or offers another product is left as it is.
	 *
	 * @param mixed $cart Cart just calculated.
	 */
	public function drop_unqualified( $cart ): void {
		if ( ! $cart instanceof WC_Cart || $this->dropping ) {
			return;
		}

		$dropped = false;

		foreach ( $cart->get_cart() as $key => $line ) {
			$bump = empty( $line[ BumpCart::MARKER ] ) ? null : $this->bumps->offering( absint( $line['product_id'] ?? 0 ) );

			if ( null !== $bump && ! $this->bumps->eligible( $bump ) ) {
				$dropped = $cart->remove_cart_item( (string) $key ) || $dropped;
			}
		}

		if ( $dropped ) {
			$this->dropping = true;
			$cart->calculate_totals();
			$this->dropping = false;
		}
	}

	/**
	 * Allow one unit of a line at an offer price in the Store API cart.
	 *
	 * @param mixed $value   Most units allowed.
	 * @param mixed $product Product, unused.
	 * @param mixed $line    Cart line, or null.
	 * @return mixed
	 */
	public function maximum( $value, $product, $line ) {
		unset( $product );

		return $this->held( $line ) ? 1 : $value;
	}

	/**
	 * Lock the quantity of a line at an offer price in the Store API cart.
	 *
	 * @param mixed $value   Whether the quantity may be changed.
	 * @param mixed $product Product, unused.
	 * @param mixed $line    Cart line, or null.
	 * @return mixed
	 */
	public function editable( $value, $product, $line ) {
		unset( $product );

		return $this->held( $line ) ? false : $value;
	}

	/**
	 * Show a line at an offer price on the classic cart page as one unit,
	 * the way WooCommerce shows a product sold individually.
	 *
	 * @param mixed $html Quantity field.
	 * @param mixed $key  Cart line key.
	 * @param mixed $line Cart line.
	 * @return mixed
	 */
	public function classic_quantity( $html, $key, $line ) {
		if ( ! $this->held( $line ) ) {
			return $html;
		}

		return sprintf( '1 <input type="hidden" name="cart[%s][qty]" value="1" />', esc_attr( (string) $key ) );
	}

	/**
	 * Refuse more than one unit of a line at an offer price from the classic
	 * cart form.
	 *
	 * @param mixed $passed   Whether the update passed so far.
	 * @param mixed $key      Cart line key, unused.
	 * @param mixed $line     Cart line.
	 * @param mixed $quantity Quantity asked for.
	 * @return mixed
	 */
	public function keep_one( $passed, $key, $line, $quantity ) {
		unset( $key );

		if ( ! $this->held( $line ) || ! is_numeric( $quantity ) || (float) $quantity <= 1 ) {
			return $passed;
		}

		wc_add_notice( __( 'An offer from checkout is added once. To buy more, add the product from its page.', 'checkout-lift-for-woocommerce' ), 'error' );

		return false;
	}

	/**
	 * Whether a cart line is a bump's line at an offer price.
	 *
	 * @param mixed $line Cart line.
	 */
	private function held( $line ): bool {
		return null !== $this->offer( $line );
	}

	/**
	 * The offer price of a bump's cart line; null for any other line, and
	 * for a line whose bump offers its product at its own price.
	 *
	 * @param mixed $line Cart line.
	 */
	private function offer( $line ): ?string {
		if ( ! is_array( $line ) || empty( $line[ BumpCart::MARKER ] ) ) {
			return null;
		}

		$bump = $this->bumps->offering( absint( $line['product_id'] ?? 0 ) );

		if ( null === $bump || ! $this->bumps->eligible( $bump ) ) {
			return null;
		}

		// Read fresh: the line's own product carries the price set at the last calculation.
		$variation_id = absint( $line['variation_id'] ?? 0 );
		$product      = wc_get_product( 0 !== $variation_id ? $variation_id : $bump['product_id'] );

		return $product instanceof WC_Product ? $this->price->offer( $bump, $product ) : null;
	}
}
