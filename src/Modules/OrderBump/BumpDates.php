<?php
/**
 * When an order bump was created and last changed.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A bump's dates are stored in UTC as `Y-m-d H:i:s`, set by the server only,
 * and empty when not known: a bump saved before dates were kept has no
 * creation date, and none is made up for it.
 */
final class BumpDates {

	/**
	 * Stored format, UTC.
	 */
	private const FORMAT = 'Y-m-d H:i:s';

	/**
	 * The current time as stored.
	 */
	public static function now(): string {
		return current_datetime()->setTimezone( new DateTimeZone( 'UTC' ) )->format( self::FORMAT );
	}

	/**
	 * A stored date, or an empty string for anything that is not one.
	 *
	 * @param mixed $value Stored value.
	 */
	public static function clean( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$date = DateTimeImmutable::createFromFormat( '!' . self::FORMAT, $value, new DateTimeZone( 'UTC' ) );

		return false !== $date && $date->format( self::FORMAT ) === $value ? $value : '';
	}

	/**
	 * A stored date in the site's time zone and date and time formats, or an
	 * empty string when there is none.
	 *
	 * @param string $stored Stored date, UTC.
	 */
	public static function label( string $stored ): string {
		if ( '' === self::clean( $stored ) ) {
			return '';
		}

		$date = DateTimeImmutable::createFromFormat( self::FORMAT, $stored, new DateTimeZone( 'UTC' ) );
		$show = trim( self::option( 'date_format', 'Y-m-d' ) . ' ' . self::option( 'time_format', 'H:i' ) );

		return false === $date ? '' : wp_date( $show, $date->getTimestamp() );
	}

	/**
	 * A date or time format the site chose, or the fallback.
	 *
	 * @param string $name     Option name.
	 * @param string $fallback Format used when the option is not text.
	 */
	private static function option( string $name, string $fallback ): string {
		$value = get_option( $name, $fallback );

		return is_string( $value ) && '' !== $value ? $value : $fallback;
	}
}
