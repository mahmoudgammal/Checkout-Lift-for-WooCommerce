<?php
/**
 * The merchant's cash on delivery confirmation settings.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

/**
 * Whether cash on delivery orders ask the customer to confirm, how long the
 * customer has, whether the order waits on hold meanwhile, and which extra
 * order statuses mean the parcel came back.
 */
final class CodSettings {

	public const OPTION = 'scfe_cod_guard';

	public const DEFAULT_HOURS = 24;

	public const MIN_HOURS = 1;

	public const MAX_HOURS = 168;

	/**
	 * Statuses that already mean something else and cannot count as a return.
	 */
	private const CORE_STATUSES = array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed', 'checkout-draft' );

	/**
	 * Whether the merchant turned confirmation on. Off until they do.
	 */
	public function enabled(): bool {
		return true === ( $this->stored()['enabled'] ?? false );
	}

	/**
	 * Whether the merchant ever saved these settings, so orders may already
	 * carry the returned status this feature adds.
	 */
	public function ever_saved(): bool {
		return array() !== $this->stored();
	}

	/**
	 * Hours the customer has to confirm before the order is flagged.
	 */
	public function confirm_hours(): int {
		return $this->clamp( $this->stored()['confirm_hours'] ?? null );
	}

	/**
	 * Whether an order waits on hold until the customer confirms.
	 */
	public function hold(): bool {
		return true === ( $this->stored()['hold'] ?? false );
	}

	/**
	 * Extra status slugs, without `wc-`, that count as a returned parcel.
	 *
	 * @return list<string>
	 */
	public function return_statuses(): array {
		$stored = $this->stored()['return_statuses'] ?? array();

		return is_array( $stored ) ? array_values( array_filter( $stored, 'is_string' ) ) : array();
	}

	/**
	 * Every value, for the settings screen.
	 *
	 * @return array{enabled: bool, confirm_hours: int, hold: bool, return_statuses: list<string>}
	 */
	public function values(): array {
		return array(
			'enabled'         => $this->enabled(),
			'confirm_hours'   => $this->confirm_hours(),
			'hold'            => $this->hold(),
			'return_statuses' => $this->return_statuses(),
		);
	}

	/**
	 * Order statuses another plugin added that the merchant may count as a return.
	 *
	 * @return array<string, string> Label by slug without `wc-`.
	 */
	public function return_choices(): array {
		$choices = array();

		foreach ( wc_get_order_statuses() as $key => $label ) {
			$slug = str_starts_with( (string) $key, 'wc-' ) ? substr( (string) $key, 3 ) : (string) $key;

			if ( ! in_array( $slug, self::CORE_STATUSES, true ) && ReturnedStatus::SLUG !== $slug ) {
				$choices[ $slug ] = (string) $label;
			}
		}

		return $choices;
	}

	/**
	 * Save the submitted values; a key left out keeps its value.
	 *
	 * @param array<string, mixed> $values Submitted values, already checked against the route schema.
	 */
	public function replace( array $values ): bool {
		$stored  = $this->stored();
		$updated = array_merge( $this->values(), $stored );

		foreach ( array( 'enabled', 'hold' ) as $key ) {
			if ( isset( $values[ $key ] ) ) {
				$updated[ $key ] = (bool) $values[ $key ];
			}
		}

		if ( isset( $values['confirm_hours'] ) ) {
			$updated['confirm_hours'] = $this->clamp( $values['confirm_hours'] );
		}

		if ( isset( $values['return_statuses'] ) && is_array( $values['return_statuses'] ) ) {
			$updated['return_statuses'] = array_values( array_intersect( array_keys( $this->return_choices() ), array_map( 'strval', $values['return_statuses'] ) ) );
		}

		if ( $updated === $stored ) {
			return true;
		}

		// Read on every request (the returned status is registered on `init`), so kept with the autoloaded options.
		return update_option( self::OPTION, $updated, true );
	}

	/**
	 * Keep the confirmation time inside the allowed range.
	 *
	 * @param mixed $value Submitted or stored hours.
	 */
	private function clamp( $value ): int {
		if ( ! is_numeric( $value ) ) {
			return self::DEFAULT_HOURS;
		}

		return max( self::MIN_HOURS, min( self::MAX_HOURS, (int) $value ) );
	}

	/**
	 * The stored option.
	 *
	 * @return array<string, mixed>
	 */
	private function stored(): array {
		$stored = get_option( self::OPTION, array() );

		return is_array( $stored ) ? $stored : array();
	}
}
