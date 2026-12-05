<?php
/**
 * Whether one bump is offered to this shopper, and their answer.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * Joins one stored bump, the product rule and the cart into one answer.
 *
 * Every checkout that shows the bump asks here, so the classic checkout and
 * the Checkout block cannot disagree about who is offered what. The product
 * always comes from the stored bump: a request says yes or no and, for a
 * variable product, which of the offered variations. Which bumps a checkout
 * shows, when the store has several, is `BumpOffers`'s question.
 */
final class BumpOffer {

	/**
	 * The variation this request asked for, kept so an offer redrawn in the
	 * same request shows it selected.
	 *
	 * @var int
	 */
	private int $asked = 0;

	/**
	 * The values this request asked for, for attributes a variation leaves
	 * open, kept for the same reason.
	 *
	 * @var array<string, string>
	 */
	private array $asked_values = array();

	/**
	 * Create the offer.
	 *
	 * @param BumpList    $bumps    The store's bumps.
	 * @param string      $id       This offer's bump.
	 * @param BumpProduct $products Which products may be offered.
	 * @param BumpCart    $cart     The bump as a cart line.
	 */
	public function __construct(
		private BumpList $bumps,
		private string $id,
		private BumpProduct $products,
		private BumpCart $cart
	) {
	}

	/**
	 * The bump's id.
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * The stored bump; a bump the store no longer has is switched off.
	 *
	 * @return array{id: string, enabled: bool, product_id: int, title: string, description: string, image: string, image_id: int}
	 */
	public function bump(): array {
		return $this->bumps->find( $this->id ) ?? array(
			'id'          => $this->id,
			'enabled'     => false,
			'product_id'  => 0,
			'title'       => '',
			'description' => '',
			'image'       => BumpSettings::IMAGE_PRODUCT,
			'image_id'    => 0,
		);
	}

	/**
	 * Whether the store offers this bump today, whatever the cart holds.
	 */
	public function configured(): bool {
		$bump = $this->bump();

		return $bump['enabled'] && $bump['product_id'] > 0 && '' === $this->products->problem( $bump['product_id'] );
	}

	/**
	 * Whether this shopper is shown the bump: they accepted it already, or
	 * their cart may take it.
	 */
	public function available(): bool {
		if ( ! $this->configured() ) {
			return false;
		}

		if ( ! $this->bumps->eligible( $this->bump() ) ) {
			return false;
		}

		return $this->accepted() || $this->cart->can_take( $this->product_id() );
	}

	/**
	 * Whether the shopper has accepted the bump the store offers today.
	 */
	public function accepted(): bool {
		return $this->cart->accepted( $this->product_id() );
	}

	/**
	 * The variation the offer shows selected: the one in the cart, else the
	 * one this request asked for, else the first offered. 0 for a product
	 * without variations.
	 */
	public function selected(): int {
		$offered = array_column( $this->products->choices( $this->product_id() ), 'id' );

		foreach ( array( $this->cart->variation( $this->product_id() ), $this->asked ) as $candidate ) {
			if ( in_array( $candidate, $offered, true ) ) {
				return $candidate;
			}
		}

		return $offered[0] ?? 0;
	}

	/**
	 * The values the offer shows selected for the attributes the selected
	 * variation leaves open: the cart's, else this request's, else each
	 * attribute's first value. None for a variation without open attributes.
	 *
	 * @return array<string, string>
	 */
	public function selected_values(): array {
		$choice = $this->choice( $this->selected() );

		if ( null === $choice ) {
			return array();
		}

		$product_id = $this->product_id();
		$in_cart    = $this->cart->variation( $product_id ) === $choice['id'] ? $this->cart->attributes( $product_id ) : array();
		$values     = array();

		foreach ( $choice['open'] as $open ) {
			$allowed = array_column( $open['options'], 'value' );
			$asked   = array_values( array_intersect( array( $in_cart[ $open['key'] ] ?? '', $this->asked_values[ $open['key'] ] ?? '' ), $allowed ) );

			$values[ $open['key'] ] = $asked[0] ?? $allowed[0];
		}

		return $values;
	}

	/**
	 * Record the shopper's answer in the cart.
	 *
	 * A no always removes the line. A yes adds it only while the bump is
	 * still offered to this shopper, and changes nothing when it is already
	 * in the cart as chosen. For a variable product a yes must name an
	 * offered variation and, for each attribute it leaves open, one of the
	 * values the product allows; a value not sent is the first allowed, as
	 * the offer shows it, and a value sent but not allowed refuses the yes.
	 * Another choice than the cart holds replaces the line.
	 *
	 * @param bool                  $wanted       Whether the shopper ticked the bump.
	 * @param int                   $variation_id Variation the shopper chose, for a variable product.
	 * @param array<string, string> $values       Values chosen for the attributes that variation leaves open.
	 */
	public function choose( bool $wanted, int $variation_id = 0, array $values = array() ): void {
		$this->asked        = $variation_id;
		$this->asked_values = $values;

		if ( ! $wanted ) {
			$this->cart->remove( $this->product_id() );

			return;
		}

		// A product without variations takes no choice.
		if ( array() === $this->products->choices( $this->product_id() ) ) {
			$this->put( 0, array() );

			return;
		}

		$choice     = $this->choice( $variation_id );
		$attributes = null === $choice ? null : $this->completed( $choice, $values );

		if ( null !== $attributes ) {
			$this->put( $variation_id, $attributes );
		}
	}

	/**
	 * Put the bump in the cart, replacing another choice of it.
	 *
	 * @param int                   $variation_id Offered variation, or 0 for a product without variations.
	 * @param array<string, string> $attributes   Every attribute of that variation, open ones filled in.
	 */
	private function put( int $variation_id, array $attributes ): void {
		$product_id = $this->product_id();
		$accepted   = $this->accepted();

		if ( ! $this->available() || ( $accepted && $this->holds( $variation_id, $attributes ) ) ) {
			return;
		}

		$this->cart->remove( $product_id );

		if ( $this->cart->add( $product_id, $variation_id, $attributes, $this->id ) && ! $accepted ) {
			/**
			 * Fires when a shopper's yes put the order bump in the cart.
			 *
			 * @param string $bump_id Bump id.
			 */
			do_action( 'scfe_order_bump_accepted', $this->id );
		}
	}

	/**
	 * Whether the cart's bump line is this variation with these values.
	 *
	 * @param int                   $variation_id Variation.
	 * @param array<string, string> $attributes   Its attributes.
	 */
	private function holds( int $variation_id, array $attributes ): bool {
		$product_id = $this->product_id();
		$in_cart    = $this->cart->attributes( $product_id );

		ksort( $in_cart );
		ksort( $attributes );

		return $this->cart->variation( $product_id ) === $variation_id && $in_cart === $attributes;
	}

	/**
	 * The variation's attributes with the open ones filled in from the
	 * shopper's values, the first allowed where none was sent; null when a
	 * value sent is not allowed.
	 *
	 * @param array{id: int, label: string, open: list<array{key: string, label: string, options: list<array{value: string, label: string}>}>} $choice Offered variation.
	 * @param array<string, string>                                                                                                            $values Values the shopper chose.
	 * @return array<string, string>|null
	 */
	private function completed( array $choice, array $values ): ?array {
		$attributes = $this->products->attributes( $choice['id'] );

		foreach ( $choice['open'] as $open ) {
			$allowed = array_column( $open['options'], 'value' );
			$value   = $values[ $open['key'] ] ?? $allowed[0];

			if ( ! in_array( $value, $allowed, true ) ) {
				return null;
			}

			$attributes[ $open['key'] ] = $value;
		}

		return $attributes;
	}

	/**
	 * An offered variation of the stored product, when this is one.
	 *
	 * @param int $variation_id Variation id.
	 * @return array{id: int, label: string, open: list<array{key: string, label: string, options: list<array{value: string, label: string}>}>}|null
	 */
	private function choice( int $variation_id ): ?array {
		foreach ( $this->products->choices( $this->product_id() ) as $choice ) {
			if ( $choice['id'] === $variation_id ) {
				return $choice;
			}
		}

		return null;
	}

	/**
	 * The product the store offers, always from the stored bump.
	 */
	private function product_id(): int {
		return $this->bump()['product_id'];
	}
}
