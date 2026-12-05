<?php
/**
 * Where a checkout attempt comes from.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks;
use WC_Geolocation;

/**
 * Describes the request that starts an attempt in three coarse groups: the
 * checkout it uses, a phone or a computer, and a country.
 *
 * The User-Agent and the IP address are read to decide the group and are
 * never stored (owner decisions, 2026-12-03).
 */
final class AttemptOrigin {

	/**
	 * Create the origin reader.
	 *
	 * @param CheckoutBlocks $blocks Runtime detector.
	 */
	public function __construct( private CheckoutBlocks $blocks ) {
	}

	/**
	 * The groups the current request belongs to.
	 *
	 * @return array{runtime: string, device: string, country: string}
	 */
	public function of_request(): array {
		return array(
			'runtime' => $this->blocks->in_use() ? 'blocks' : 'classic',
			'device'  => wp_is_mobile() ? 'mobile' : 'desktop',
			'country' => $this->country(),
		);
	}

	/**
	 * The visitor's country as WooCommerce works it out on this server, or
	 * empty when it cannot.
	 *
	 * Both fallbacks are off: the second one sends the visitor's IP address
	 * to an outside lookup service. Country headers and the lookup filters
	 * can carry values that are not countries (`XX`, `T1`), so only a code
	 * WooCommerce lists is kept.
	 */
	private function country(): string {
		$country = WC_Geolocation::geolocate_ip( '', false, false )['country'];

		return is_string( $country ) && isset( WC()->countries->get_countries()[ $country ] ) ? $country : '';
	}
}
