<?php
/**
 * Table of email addresses that unsubscribed from recovery emails.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe;

/**
 * Creates, writes and reads the opt-out table.
 *
 * One row per keyed email hash (SuppressionKey) with the time it was added.
 * The address itself is never stored. Rows are kept until the plugin's data
 * is deleted on uninstall, including through personal-data erasure, so an
 * opt-out keeps being honoured.
 */
final class SuppressionTable {

	/**
	 * Table name without the site prefix.
	 */
	public const SUFFIX = 'scfe_email_suppressions';

	/**
	 * Option holding the installed table version.
	 */
	public const VERSION_OPTION = 'scfe_pro_suppression_db_version';

	/**
	 * Current table version.
	 */
	private const VERSION = 1;

	/**
	 * Create the table when it is missing or outdated.
	 */
	public function migrate(): void {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) >= self::VERSION ) {
			return;
		}

		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta(
			"CREATE TABLE {$this->name()} (
			email_hash char(64) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (email_hash)
		) {$wpdb->get_charset_collate()};"
		);

		update_option( self::VERSION_OPTION, self::VERSION, false );
	}

	/**
	 * Record an opt-out; recording it again keeps the first time.
	 *
	 * @param string $email_hash Keyed email hash.
	 * @return bool Whether the opt-out is now recorded.
	 */
	public function add( string $email_hash ): bool {
		if ( ! $this->valid( $email_hash ) ) {
			return false;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A custom table has no WordPress API; an insert has nothing to cache.
		$written = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (email_hash, created_at) VALUES (%s, %s)',
				$this->name(),
				$email_hash,
				gmdate( 'Y-m-d H:i:s' )
			)
		);

		return false !== $written;
	}

	/**
	 * When the address opted out, if it did.
	 *
	 * @param string $email_hash Keyed email hash.
	 * @return string|null UTC time, or null when it has not opted out.
	 */
	public function added_at( string $email_hash ): ?string {
		if ( ! $this->valid( $email_hash ) ) {
			return null;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A custom table has no WordPress API; the answer must be current before each send.
		$added_at = $wpdb->get_var(
			$wpdb->prepare( 'SELECT created_at FROM %i WHERE email_hash = %s', $this->name(), $email_hash )
		);

		return is_string( $added_at ) ? $added_at : null;
	}

	/**
	 * Prefixed table name.
	 */
	private function name(): string {
		global $wpdb;

		return $wpdb->prefix . self::SUFFIX;
	}

	/**
	 * Whether a value is a keyed email hash.
	 *
	 * @param string $email_hash Candidate hash.
	 */
	private function valid( string $email_hash ): bool {
		return 1 === preg_match( '/^[a-f0-9]{64}\z/', $email_hash );
	}
}
