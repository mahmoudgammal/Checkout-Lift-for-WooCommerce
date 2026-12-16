<?php
/**
 * Signed unsubscribe links for recovery emails.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe;

/**
 * Builds and reads the link that unsubscribes one email address.
 *
 * The link carries the address's keyed hash and a signature of it, so it
 * names no address, cannot be forged for another one, and keeps working
 * after the abandoned cart it was sent for is deleted.
 */
final class UnsubscribeLink {

	/**
	 * Query argument carrying the token.
	 */
	public const QUERY_ARG = 'scfe_unsubscribe';

	/**
	 * Create the link builder.
	 *
	 * @param SuppressionKey $key Site secret.
	 */
	public function __construct( private SuppressionKey $key ) {
	}

	/**
	 * The unsubscribe URL for an email address.
	 *
	 * @param string $email Recipient address.
	 */
	public function url( string $email ): string {
		$email_hash = $this->key->email_hash( $email );

		return add_query_arg(
			array( self::QUERY_ARG => $email_hash . '.' . $this->key->signature( $email_hash ) ),
			home_url( '/' )
		);
	}

	/**
	 * The email hash a token names, when its signature is valid.
	 *
	 * @param string $token Token from the link.
	 * @return string|null Keyed email hash, or null for a malformed or forged token.
	 */
	public function email_hash( string $token ): ?string {
		if ( 1 !== preg_match( '/^([a-f0-9]{64})\.([a-f0-9]{64})\z/', $token, $parts ) ) {
			return null;
		}

		return hash_equals( $this->key->signature( $parts[1] ), $parts[2] ) ? $parts[1] : null;
	}
}
