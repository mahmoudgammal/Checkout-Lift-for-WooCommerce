<?php
/**
 * A random site key kept in one option.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy;

/**
 * Reads a 64-character hex key from an option that is not autoloaded, and
 * creates it on first use. The key is random, never derived from WordPress
 * salts, so rotating salts does not break the codes made with it. Deleting
 * the option breaks every code already stored.
 */
final class StoredKey {

	private const PATTERN = '/^[a-f0-9]{64}$/';

	/**
	 * The key stored in an option, created when missing.
	 *
	 * @param string $option Option name.
	 * @return string 64 hex characters.
	 */
	public static function get( string $option ): string {
		$stored = get_option( $option, '' );

		if ( self::valid( $stored ) ) {
			return $stored;
		}

		$created = bin2hex( random_bytes( 32 ) );

		if ( add_option( $option, $created, '', false ) ) {
			return $created;
		}

		// Another request stored one first; use it so both agree.
		$existing = get_option( $option, '' );

		if ( self::valid( $existing ) ) {
			return $existing;
		}

		update_option( $option, $created, false );

		return $created;
	}

	/**
	 * Whether a stored value is a key.
	 *
	 * @param mixed $value Stored value.
	 * @phpstan-assert-if-true string $value
	 */
	private static function valid( $value ): bool {
		return is_string( $value ) && 1 === preg_match( self::PATTERN, $value );
	}
}
