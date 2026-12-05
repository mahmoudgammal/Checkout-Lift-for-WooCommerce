<?php
/**
 * Which of the store's bumps a checkout shows.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * One offer per stored bump, and the ones this shopper is shown.
 *
 * A checkout shows the bumps the shopper already accepted, then the first
 * others their cart may take, in the merchant's order, up to the shown limit
 * (plan section 7). An accepted bump is always shown, so it can be unticked.
 * A yes for a bump the checkout does not show adds nothing.
 */
final class BumpOffers {

	/**
	 * Offers by bump id, made once per request.
	 *
	 * @var array<string, BumpOffer>
	 */
	private array $offers = array();

	/**
	 * Create the offers.
	 *
	 * @param BumpList    $bumps    The store's bumps.
	 * @param BumpProduct $products Which products may be offered.
	 * @param BumpCart    $cart     Bumps as cart lines.
	 */
	public function __construct(
		private BumpList $bumps,
		private BumpProduct $products,
		private BumpCart $cart
	) {
	}

	/**
	 * The offer of one bump; a bump the store does not have is never offered.
	 *
	 * @param string $id Bump id.
	 */
	public function get( string $id ): BumpOffer {
		if ( ! isset( $this->offers[ $id ] ) ) {
			$this->offers[ $id ] = new BumpOffer( $this->bumps, $id, $this->products, $this->cart );
		}

		return $this->offers[ $id ];
	}

	/**
	 * Whether the store offers any bump today, whatever the cart holds.
	 */
	public function configured(): bool {
		foreach ( $this->bumps->all() as $bump ) {
			if ( $this->get( $bump['id'] )->configured() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The offers this shopper is shown, in the merchant's order.
	 *
	 * @return list<BumpOffer>
	 */
	public function shown(): array {
		$available = array();

		foreach ( $this->bumps->all() as $bump ) {
			$offer = $this->get( $bump['id'] );

			if ( $offer->available() ) {
				$available[] = $offer;
			}
		}

		$room  = $this->bumps->shown_limit() - count( array_filter( $available, static fn( BumpOffer $offer ): bool => $offer->accepted() ) );
		$shown = array();

		foreach ( $available as $offer ) {
			if ( $offer->accepted() ) {
				$shown[] = $offer;
			} elseif ( $room > 0 ) {
				$shown[] = $offer;
				--$room;
			}
		}

		return $shown;
	}

	/**
	 * Apply a shopper's answer to one bump. A yes counts only for a bump the
	 * checkout shows; a no always takes the bump out.
	 *
	 * @param string                $id           Bump id.
	 * @param bool                  $wanted       Whether the shopper ticked it.
	 * @param int                   $variation_id Variation chosen, for a variable product.
	 * @param array<string, string> $values       Values chosen for open attributes.
	 */
	public function choose( string $id, bool $wanted, int $variation_id = 0, array $values = array() ): void {
		$offer = $this->get( $id );

		if ( $wanted && ! in_array( $offer, $this->shown(), true ) ) {
			return;
		}

		$offer->choose( $wanted, $variation_id, $values );
	}
}
