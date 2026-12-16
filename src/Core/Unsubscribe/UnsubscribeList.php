<?php
/**
 * Unsubscribe checks and links for the recovery mailer.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe;

/**
 * What the mailer needs to know about unsubscribes for one recipient.
 */
final class UnsubscribeList {

	/**
	 * Create the list.
	 *
	 * @param SuppressionKey   $key   Site secret.
	 * @param SuppressionTable $table Opt-out storage.
	 * @param UnsubscribeLink  $link  Link builder.
	 */
	public function __construct(
		private SuppressionKey $key,
		private SuppressionTable $table,
		private UnsubscribeLink $link
	) {
	}

	/**
	 * Whether the address unsubscribed.
	 *
	 * @param string $email Recipient address.
	 */
	public function excludes( string $email ): bool {
		return null !== $this->table->added_at( $this->key->email_hash( $email ) );
	}

	/**
	 * The unsubscribe link for the address.
	 *
	 * @param string $email Recipient address.
	 */
	public function link( string $email ): string {
		return $this->link->url( $email );
	}
}
