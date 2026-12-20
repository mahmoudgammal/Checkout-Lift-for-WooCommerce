<?php
/**
 * Where a confirmation stands.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

/**
 * One reading of a confirmation row, used by the order screen box and the
 * orders list column, so both always say the same thing.
 */
final class CodState {

	public const RETURNED = 'returned';

	public const DELIVERED = 'delivered';

	public const CANCELLED_BY_CUSTOMER = 'cancelled_by_customer';

	public const CANCELLED = 'cancelled';

	public const CONFIRMED = 'confirmed';

	public const UNCONFIRMED = 'unconfirmed';

	public const NOT_SENT = 'not_sent';

	public const SENDING = 'sending';

	public const WAITING = 'waiting';

	/**
	 * The state of a row; the first match wins.
	 *
	 * @param array<string, mixed> $row Confirmation row.
	 */
	public static function of( array $row ): string {
		if ( CodRepository::RETURNED === $row['outcome'] ) {
			return self::RETURNED;
		}

		if ( CodRepository::DELIVERED === $row['outcome'] ) {
			return self::DELIVERED;
		}

		if ( CodRepository::CANCELLED === $row['outcome'] ) {
			return CodRepository::BY_CUSTOMER === $row['cancel_source'] ? self::CANCELLED_BY_CUSTOMER : self::CANCELLED;
		}

		if ( CodRepository::CONFIRMED === $row['answer'] ) {
			return self::CONFIRMED;
		}

		if ( null !== $row['flagged_at'] ) {
			return self::UNCONFIRMED;
		}

		if ( null === $row['sent_at'] ) {
			return (int) $row['attempts'] >= CodRepository::MAX_ATTEMPTS ? self::NOT_SENT : self::SENDING;
		}

		return self::WAITING;
	}

	/**
	 * Short label for the orders list.
	 *
	 * @param string $state A state of this class.
	 */
	public static function label( string $state ): string {
		$labels = array(
			self::RETURNED              => __( 'Returned', 'checkout-lift-for-woocommerce' ),
			self::DELIVERED             => __( 'Delivered', 'checkout-lift-for-woocommerce' ),
			self::CANCELLED_BY_CUSTOMER => __( 'Cancelled by the customer', 'checkout-lift-for-woocommerce' ),
			self::CANCELLED             => __( 'Cancelled', 'checkout-lift-for-woocommerce' ),
			self::CONFIRMED             => __( 'Confirmed', 'checkout-lift-for-woocommerce' ),
			self::UNCONFIRMED           => __( 'Not confirmed in time', 'checkout-lift-for-woocommerce' ),
			self::NOT_SENT              => __( 'Request not sent', 'checkout-lift-for-woocommerce' ),
			self::SENDING               => __( 'Sending the request', 'checkout-lift-for-woocommerce' ),
			self::WAITING               => __( 'Waiting for the customer', 'checkout-lift-for-woocommerce' ),
		);

		return $labels[ $state ] ?? '';
	}
}
