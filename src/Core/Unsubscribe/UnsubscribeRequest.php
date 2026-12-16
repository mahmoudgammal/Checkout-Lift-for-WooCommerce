<?php
/**
 * What an unsubscribe request does.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe;

/**
 * Decides and applies the outcome of one visit to an unsubscribe link.
 *
 * Opening the link only asks for confirmation, because mail scanners open
 * links on their own. The address is unsubscribed by a POST to the same link:
 * the confirmation button, or a mail app's one-click unsubscribe (RFC 8058).
 * The signed token is the only credential; a shopper who is not signed in
 * has no nonce to send, and a mail app sends none.
 */
final class UnsubscribeRequest {

	/**
	 * The token is malformed or forged.
	 */
	public const INVALID = 'invalid';

	/**
	 * Ask the visitor to confirm.
	 */
	public const CONFIRM = 'confirm';

	/**
	 * The address had already unsubscribed.
	 */
	public const ALREADY = 'already';

	/**
	 * The address is now unsubscribed.
	 */
	public const DONE = 'done';

	/**
	 * The opt-out could not be recorded.
	 */
	public const FAILED = 'failed';

	/**
	 * Create the request handler.
	 *
	 * @param UnsubscribeLink  $link  Token reader.
	 * @param SuppressionTable $table Opt-out storage.
	 */
	public function __construct(
		private UnsubscribeLink $link,
		private SuppressionTable $table
	) {
	}

	/**
	 * Handle one request.
	 *
	 * @param string $method HTTP method.
	 * @param string $token  Token from the link.
	 * @return string One of the outcome constants.
	 */
	public function handle( string $method, string $token ): string {
		$email_hash = $this->link->email_hash( $token );

		if ( null === $email_hash ) {
			return self::INVALID;
		}

		$this->table->migrate();

		if ( null !== $this->table->added_at( $email_hash ) ) {
			return self::ALREADY;
		}

		if ( 'POST' !== strtoupper( $method ) ) {
			return self::CONFIRM;
		}

		if ( ! $this->table->add( $email_hash ) ) {
			return self::FAILED;
		}

		/**
		 * Fires once an address has been added to the unsubscribe list.
		 *
		 * @since 1.4.3
		 *
		 * @param string $email_hash Keyed hash of the address (SuppressionKey::email_hash()).
		 */
		do_action( 'scfe_email_unsubscribed', $email_hash );

		return self::DONE;
	}
}
