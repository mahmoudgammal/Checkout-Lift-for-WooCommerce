<?php
/**
 * Site secret for unsubscribe hashes and links.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe;

/**
 * Hashes an email address and signs unsubscribe links with one site secret.
 *
 * The opt-out record holds only a keyed hash, so the address cannot be read
 * back from it, nor guessed by hashing candidate addresses, without this
 * secret. The secret is created on first use and kept in an option that is
 * not autoloaded. Deleting that option orphans every stored opt-out.
 */
final class SuppressionKey {

	/**
	 * Option holding the secret.
	 */
	public const OPTION = 'scfe_pro_suppression_key';

	/**
	 * Secret for this request.
	 *
	 * @var string|null
	 */
	private ?string $secret = null;

	/**
	 * Keyed hash of an email address.
	 *
	 * @param string $email Email address.
	 * @return string 64 hex characters.
	 */
	public function email_hash( string $email ): string {
		return hash_hmac( 'sha256', 'email|' . strtolower( trim( $email ) ), $this->secret() );
	}

	/**
	 * Signature of an email hash for an unsubscribe link.
	 *
	 * @param string $email_hash Keyed email hash.
	 * @return string 64 hex characters.
	 */
	public function signature( string $email_hash ): string {
		return hash_hmac( 'sha256', 'unsubscribe|' . $email_hash, $this->secret() );
	}

	/**
	 * The stored secret, created when missing.
	 */
	private function secret(): string {
		if ( null !== $this->secret ) {
			return $this->secret;
		}

		$stored = get_option( self::OPTION, '' );

		if ( ! is_string( $stored ) || ! preg_match( '/^[a-f0-9]{64}$/', $stored ) ) {
			$stored = bin2hex( random_bytes( 32 ) );
			// A concurrent request may have created it first; keep whichever won.
			if ( ! add_option( self::OPTION, $stored, '', false ) ) {
				$existing = get_option( self::OPTION, '' );

				if ( is_string( $existing ) && preg_match( '/^[a-f0-9]{64}$/', $existing ) ) {
					$stored = $existing;
				} else {
					update_option( self::OPTION, $stored, false );
				}
			}
		}

		$this->secret = $stored;

		return $this->secret;
	}
}
