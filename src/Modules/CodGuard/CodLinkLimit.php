<?php
/**
 * A limit on wrong confirmation links from one device.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

/**
 * A device that opened many links that are not valid is asked to wait
 * before the next one is looked up (owner decision D10, 2026-12-20). Only
 * wrong links count; a valid link is answered once anyway.
 *
 * The device is its address as WooCommerce reads it, kept only as a keyed
 * hash in a counter that expires within the hour.
 */
final class CodLinkLimit {

	/**
	 * Wrong links one device may open per hour.
	 */
	public const MAX_MISSES = 20;

	private const PREFIX = 'scfe_cod_miss_';

	/**
	 * Whether this device must wait.
	 */
	public function blocked(): bool {
		$key = $this->key();

		return '' !== $key && $this->misses( $key ) >= self::MAX_MISSES;
	}

	/**
	 * Count one wrong link from this device.
	 */
	public function miss(): void {
		$key = $this->key();

		if ( '' !== $key ) {
			set_transient( $key, $this->misses( $key ) + 1, HOUR_IN_SECONDS );
		}
	}

	/**
	 * Wrong links counted for a key.
	 *
	 * @param string $key Transient key.
	 */
	private function misses( string $key ): int {
		$count = get_transient( $key );

		return is_numeric( $count ) ? (int) $count : 0;
	}

	/**
	 * Transient key of this device, or empty when it has no address.
	 */
	private function key(): string {
		$address = class_exists( '\WC_Geolocation' ) ? (string) \WC_Geolocation::get_ip_address() : '';

		return '' === $address ? '' : self::PREFIX . substr( wp_hash( 'cod-link|' . $address ), 0, 32 );
	}
}
