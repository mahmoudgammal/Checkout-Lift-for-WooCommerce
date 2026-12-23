<?php
/**
 * Settings an extension has locked against saving.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Settings;

use WP_Error;

/**
 * Asks, before a settings screen saves, whether the save is refused.
 *
 * Pro refuses changes to what a running A/B test compares (owner decision
 * G15, 2026-12-15), so the test keeps measuring one thing.
 */
final class SettingsLock {

	/**
	 * The checkout fields.
	 */
	public const CHECKOUT_FIELDS = 'checkout_fields';

	/**
	 * Lite's order bump.
	 */
	public const ORDER_BUMP = 'order_bump';

	/**
	 * Pro's further order bumps.
	 */
	public const PRO_ORDER_BUMPS = 'pro_order_bumps';

	/**
	 * Checkout recovery and its emails.
	 */
	public const RECOVERY = 'recovery';

	/**
	 * The refusal of a save, or null when it may go ahead.
	 *
	 * @param string       $area     One of this class's areas.
	 * @param array<mixed> $incoming The settings about to be saved.
	 */
	public function refusal( string $area, array $incoming ): ?WP_Error {
		/**
		 * Filter whether a settings save is refused.
		 *
		 * @since 1.5.0
		 *
		 * @param WP_Error|null $refusal  An error with the reason, or null.
		 * @param string        $area     checkout_fields, order_bump, pro_order_bumps, recovery, or exit_offers (Pro's exit offers screen).
		 * @param array         $incoming The settings about to be saved.
		 */
		$refusal = apply_filters( 'scfe_settings_save_blocked', null, $area, $incoming );

		return $refusal instanceof WP_Error ? $refusal : null;
	}
}
