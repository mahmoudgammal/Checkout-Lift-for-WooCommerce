<?php
/**
 * Keyed codes for a customer's email and phone.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\StoredKey;

/**
 * Turns an email or phone into a keyed code, so cash on delivery records
 * and Pro's block list can match a customer without storing the value.
 *
 * A phone is reduced to its last 9 digits, so the same number written with
 * or without the country code or a leading zero gives the same code.
 */
final class CodIdentity {

	public const KEY_OPTION = 'scfe_cod_key';

	private const PHONE_DIGITS = 9;

	private const MIN_PHONE_DIGITS = 7;

	/**
	 * Key read for this request.
	 *
	 * @var string|null
	 */
	private ?string $key = null;

	/**
	 * Keyed code of an email, or empty for a value that is not an email.
	 *
	 * @param string $email Email address.
	 * @return string 64 hex characters, or empty.
	 */
	public function email( string $email ): string {
		$email = strtolower( trim( $email ) );

		return '' === $email || ! is_email( $email ) ? '' : hash_hmac( 'sha256', 'email|' . $email, $this->key() );
	}

	/**
	 * Keyed code of a phone, or empty when it has too few digits.
	 *
	 * @param string $phone Phone as typed.
	 * @return string 64 hex characters, or empty.
	 */
	public function phone( string $phone ): string {
		$digits = (string) preg_replace( '/\D+/', '', $phone );

		if ( strlen( $digits ) < self::MIN_PHONE_DIGITS ) {
			return '';
		}

		return hash_hmac( 'sha256', 'phone|' . substr( $digits, -self::PHONE_DIGITS ), $this->key() );
	}

	/**
	 * The stored key, created when missing.
	 */
	private function key(): string {
		$this->key ??= StoredKey::get( self::KEY_OPTION );

		return $this->key;
	}
}
