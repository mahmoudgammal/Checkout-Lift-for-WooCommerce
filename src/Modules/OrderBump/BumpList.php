<?php
/**
 * The bumps a store offers, in the merchant's order.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * Lite offers one bump, `main`. Pro adds its own through the
 * `scfe_order_bumps` filter and raises how many are shown at once through
 * `scfe_order_bumps_shown` (owner decision, 2026-12-05: Lite handles a list,
 * Pro supplies it).
 *
 * What a filter returns is cleaned again here: each bump needs an id of its
 * own and a product no earlier bump offers, and Lite's own bump stays first.
 */
final class BumpList {

	/**
	 * The bumps as read for this request.
	 *
	 * @var list<array{id: string, enabled: bool, product_id: int, title: string, description: string, image: string, image_id: int}>|null
	 */
	private ?array $cached = null;

	/**
	 * Create the list.
	 *
	 * @param BumpSettings $settings Lite's own bump.
	 */
	public function __construct( private BumpSettings $settings ) {
	}

	/**
	 * Every bump, Lite's first, in the merchant's order.
	 *
	 * @return list<array{id: string, enabled: bool, product_id: int, title: string, description: string, image: string, image_id: int}>
	 */
	public function all(): array {
		if ( null !== $this->cached ) {
			return $this->cached;
		}

		$main     = array_merge( array( 'id' => BumpSettings::BUMP_ID ), $this->settings->bump() );
		$supplied = apply_filters( 'scfe_order_bumps', array( $main ) );
		$bumps    = array( $main );
		$ids      = array( BumpSettings::BUMP_ID => true );
		$products = $main['product_id'] > 0 ? array( $main['product_id'] => true ) : array();

		foreach ( is_array( $supplied ) ? $supplied : array() as $raw ) {
			$id = is_array( $raw ) && is_string( $raw['id'] ?? null ) ? sanitize_key( $raw['id'] ) : '';

			if ( '' === $id || isset( $ids[ $id ] ) ) {
				continue;
			}

			$bump = array_merge( array( 'id' => $id ), $this->settings->clean( $raw ) );

			// A product is offered by one bump only (owner decision, 2026-12-05).
			if ( $bump['product_id'] < 1 || isset( $products[ $bump['product_id'] ] ) ) {
				continue;
			}

			$bumps[]                         = $bump;
			$ids[ $id ]                      = true;
			$products[ $bump['product_id'] ] = true;
		}

		$this->cached = $bumps;

		return $this->cached;
	}

	/**
	 * One bump by id; null when the store has no such bump.
	 *
	 * @param string $id Bump id.
	 * @return array{id: string, enabled: bool, product_id: int, title: string, description: string, image: string, image_id: int}|null
	 */
	public function find( string $id ): ?array {
		foreach ( $this->all() as $bump ) {
			if ( $bump['id'] === $id ) {
				return $bump;
			}
		}

		return null;
	}

	/**
	 * The switched-on bump that offers a product; null when none does.
	 *
	 * @param int $product_id Product id (a variable product's own id).
	 * @return array{id: string, enabled: bool, product_id: int, title: string, description: string, image: string, image_id: int}|null
	 */
	public function offering( int $product_id ): ?array {
		foreach ( $this->all() as $bump ) {
			if ( $bump['enabled'] && $product_id > 0 && $bump['product_id'] === $product_id ) {
				return $bump;
			}
		}

		return null;
	}

	/**
	 * Whether this shopper's cart qualifies for a bump. Always in Lite; an
	 * add-on may narrow it through `scfe_order_bump_eligible`, which must
	 * answer true for the bump to be shown and to keep its line.
	 *
	 * @param array{id: string, enabled: bool, product_id: int, title: string, description: string, image: string, image_id: int} $bump The bump.
	 */
	public function eligible( array $bump ): bool {
		return true === apply_filters( 'scfe_order_bump_eligible', true, $bump );
	}

	/**
	 * How many bumps one checkout shows at most: one in Lite.
	 */
	public function shown_limit(): int {
		$limit = apply_filters( 'scfe_order_bumps_shown', 1 );

		return is_int( $limit ) && $limit > 0 ? $limit : 1;
	}
}
