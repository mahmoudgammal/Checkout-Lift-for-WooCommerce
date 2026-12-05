<?php
/**
 * The order bump's figures for the Revenue Analytics page.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\ModuleSettings;

/**
 * Four plain counts for one period and currency. No rate is derived here:
 * a store with a handful of impressions would read a rate as a finding.
 */
final class BumpFigures {

	/**
	 * Create the figures.
	 *
	 * @param BumpFiguresQuery $query   Reads the figures.
	 * @param ModuleSettings   $modules Module switches.
	 */
	public function __construct(
		private BumpFiguresQuery $query,
		private ModuleSettings $modules
	) {
	}

	/**
	 * Return the figures, or null while the order bump is switched off.
	 *
	 * @param array{from: string, to: string, currency: string} $filters Period in UTC and currency.
	 * @return array{shown: int, accepted: int, orders: int, revenue: string}|null
	 */
	public function for_filters( array $filters ): ?array {
		if ( ! $this->modules->enabled( 'bumps' ) ) {
			return null;
		}

		return $this->query->attempts( $filters ) + $this->query->orders( $filters );
	}
}
