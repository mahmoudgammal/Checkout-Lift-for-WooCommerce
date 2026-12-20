<?php
/**
 * Site secret for unsubscribe hashes and links.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\StoredKey;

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
		$this->secret ??= StoredKey::get( self::OPTION );

		return $this->secret;
	}
}
