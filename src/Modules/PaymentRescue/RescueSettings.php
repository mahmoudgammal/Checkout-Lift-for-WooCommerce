<?php
/**
 * The merchant's failed-payment reminder settings.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\RecoverySettingsExtension;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\ModuleSettings;

/**
 * Two keys of the recovery option: whether reminders are on, and how long
 * after the failure the first one goes.
 *
 * It is a section of the recovery settings route, so the merchant saves it
 * with the rest of the Checkout Recovery tab.
 */
final class RescueSettings implements RecoverySettingsExtension {

	private const OPTION_NAME = 'scfe_recovery';

	public const DEFAULT_DELAY_MINUTES = 60;

	/**
	 * The worker runs every 15 minutes, so a shorter delay could not be kept.
	 */
	public const MIN_DELAY_MINUTES = 15;

	public const MAX_DELAY_MINUTES = 4320;

	/**
	 * Create the settings.
	 *
	 * @param ModuleSettings $modules Which parts of the plugin the merchant runs.
	 */
	public function __construct( private ModuleSettings $modules ) {
	}

	/**
	 * Whether reminders start and go out now: switched on, and the Checkout
	 * Recovery part of the plugin, whose tab holds the switch, is running.
	 */
	public function active(): bool {
		return $this->enabled() && $this->modules->enabled( 'recovery' );
	}

	/**
	 * Whether the merchant turned reminders on. Off until they do.
	 */
	public function enabled(): bool {
		return true === ( $this->stored()['rescue_enabled'] ?? false );
	}

	/**
	 * Minutes after the failure that the first reminder is due.
	 */
	public function delay_minutes(): int {
		return $this->clamp( $this->stored()['rescue_delay_minutes'] ?? null );
	}

	/**
	 * {@inheritDoc}
	 */
	public function values(): array {
		return array(
			'rescue_enabled'       => $this->enabled(),
			'rescue_delay_minutes' => $this->delay_minutes(),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function args(): array {
		return array(
			'rescue_enabled'       => array( 'type' => 'boolean' ),
			'rescue_delay_minutes' => array(
				'type'    => 'integer',
				'minimum' => self::MIN_DELAY_MINUTES,
				'maximum' => self::MAX_DELAY_MINUTES,
			),
		);
	}

	/**
	 * Save the keys this section owns; a key left out keeps its value.
	 *
	 * The option is read again here because other sections of the same
	 * option may have been saved earlier in this request.
	 *
	 * @param array<string, mixed> $values Submitted values.
	 */
	public function replace( array $values ): bool {
		$stored  = $this->stored();
		$updated = $stored;

		if ( array_key_exists( 'rescue_enabled', $values ) && null !== $values['rescue_enabled'] ) {
			$updated['rescue_enabled'] = (bool) $values['rescue_enabled'];
		}

		if ( array_key_exists( 'rescue_delay_minutes', $values ) && null !== $values['rescue_delay_minutes'] ) {
			$updated['rescue_delay_minutes'] = $this->clamp( $values['rescue_delay_minutes'] );
		}

		if ( $updated === $stored ) {
			return true;
		}

		return update_option( self::OPTION_NAME, $updated );
	}

	/**
	 * Keep a delay inside the range the worker can honour.
	 *
	 * @param mixed $value Submitted or stored delay.
	 */
	private function clamp( $value ): int {
		if ( ! is_numeric( $value ) ) {
			return self::DEFAULT_DELAY_MINUTES;
		}

		return max( self::MIN_DELAY_MINUTES, min( self::MAX_DELAY_MINUTES, (int) $value ) );
	}

	/**
	 * The stored recovery option.
	 *
	 * @return array<string, mixed>
	 */
	private function stored(): array {
		$stored = get_option( self::OPTION_NAME, array() );

		return is_array( $stored ) ? $stored : array();
	}
}
