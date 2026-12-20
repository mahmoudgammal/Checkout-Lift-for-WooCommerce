<?php
/**
 * Resolved names of the plugin's custom tables.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Database;

/**
 * Single source of truth for custom table names.
 *
 * Names are resolved through `$wpdb->prefix` so multisite installs and
 * prefixed databases keep working. Nothing else in the plugin may build a
 * table name by hand.
 */
final class TableNames {

	/**
	 * Abandoned and in-progress checkouts.
	 */
	public const CARTS = 'scfe_carts';

	/**
	 * Queued and delivered recovery messages.
	 */
	public const MESSAGES = 'scfe_messages';

	/**
	 * Privacy-minimized checkout attempt lifecycle.
	 */
	public const ATTEMPTS = 'scfe_checkout_attempts';

	/**
	 * Checkout friction events of an attempt, without any entered value.
	 */
	public const EVENTS = 'scfe_checkout_events';

	/**
	 * Revenue of accepted order bumps, one row per order and bump.
	 */
	public const BUMP_ORDERS = 'scfe_bump_orders';

	/**
	 * One row per failed order that may get payment reminders.
	 */
	public const RESCUES = 'scfe_payment_rescues';

	/**
	 * Payment reminders, one row per reminder of a rescue.
	 */
	public const RESCUE_MESSAGES = 'scfe_payment_rescue_messages';

	/**
	 * Cash on delivery orders waiting for, or past, the customer's confirmation.
	 */
	public const COD_ORDERS = 'scfe_cod_orders';

	/**
	 * Return every table this plugin owns.
	 *
	 * @return list<string> Unprefixed table names.
	 */
	public static function all(): array {
		return array( self::CARTS, self::MESSAGES, self::ATTEMPTS, self::EVENTS, self::BUMP_ORDERS, self::RESCUES, self::RESCUE_MESSAGES, self::COD_ORDERS );
	}

	/**
	 * Return the prefixed name of one table.
	 *
	 * @param string $table Unprefixed table name.
	 */
	public function name( string $table ): string {
		global $wpdb;

		return $wpdb->prefix . $table;
	}

	/**
	 * Return prefixed names for every table this plugin owns.
	 *
	 * @return list<string>
	 */
	public function all_names(): array {
		return array_map( array( $this, 'name' ), self::all() );
	}
}
