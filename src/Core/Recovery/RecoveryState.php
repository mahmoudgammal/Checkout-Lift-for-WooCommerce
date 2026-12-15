<?php
/**
 * The states of a captured checkout on its way to recovery.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery;

/**
 * Names where a captured checkout stands and which status changes are allowed.
 *
 * A cart row stores one of four statuses. The recovery states are read from
 * that row here; the states of a single message are its own stored status:
 * queued is `pending` or `sending`, sent is `sent`, failed is `failed`, and a
 * `cancelled` message is suppressed. A resumed cart is one with a row in the
 * add-on's resumes table; following a link does not change the cart's status.
 */
final class RecoveryState {

	/**
	 * The shopper is still at the checkout, or left less than the idle time ago.
	 */
	public const CAPTURED = 'captured';

	/**
	 * Abandoned, with consent and an address to write to.
	 */
	public const ELIGIBLE = 'eligible';

	/**
	 * Abandoned, but the shopper may not be contacted.
	 */
	public const SUPPRESSED = 'suppressed';

	/**
	 * Past its retention deadline; the sweep has not removed it yet.
	 */
	public const EXPIRED = 'expired';

	/**
	 * Ended in an order, recovered or not.
	 */
	public const CONVERTED = 'converted';

	/**
	 * Stored statuses a cart may move to, by the status it holds.
	 *
	 * `recovered` and `completed` are outcomes: a cart that has one keeps it.
	 * The one exception is in CartRepository::mark_recovered().
	 *
	 * @var array<string, list<string>>
	 */
	private const MOVES = array(
		'open'      => array( 'abandoned', 'completed', 'recovered' ),
		'abandoned' => array( 'open', 'completed', 'recovered' ),
		'completed' => array(),
		'recovered' => array(),
	);

	/**
	 * Return the statuses a cart may hold just before it takes the given one.
	 *
	 * @param string $status Status the cart is about to take.
	 * @return list<string>
	 */
	public static function sources( string $status ): array {
		$sources = array();

		foreach ( self::MOVES as $from => $targets ) {
			if ( in_array( $status, $targets, true ) ) {
				$sources[] = $from;
			}
		}

		return $sources;
	}

	/**
	 * Return the statuses of a cart that has not ended in an order.
	 *
	 * @return list<string>
	 */
	public static function unfinished(): array {
		return array_keys( array_filter( self::MOVES ) );
	}

	/**
	 * Return where a stored cart stands.
	 *
	 * @param array<string, mixed> $cart Stored cart row.
	 * @param int                  $now  Current Unix time.
	 */
	public static function of_cart( array $cart, int $now ): string {
		$status = (string) ( $cart['status'] ?? '' );

		if ( ! in_array( $status, self::unfinished(), true ) ) {
			return self::CONVERTED;
		}

		$expires = (string) ( $cart['expires_at'] ?? '' );

		if ( '' !== $expires && $expires <= gmdate( 'Y-m-d H:i:s', $now ) ) {
			return self::EXPIRED;
		}

		if ( 'abandoned' !== $status ) {
			return self::CAPTURED;
		}

		// Consent was the basis for contacting them at all.
		$contactable = ! empty( $cart['consent'] ) && '' !== (string) ( $cart['email'] ?? '' );

		return $contactable ? self::ELIGIBLE : self::SUPPRESSED;
	}
}
