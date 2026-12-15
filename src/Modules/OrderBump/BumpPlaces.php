<?php
/**
 * Where on the checkout page the order bump is drawn.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * The places a bump can take on each checkout, and the one in use.
 *
 * The place is stored only when an A/B test's winning place is applied
 * (owner decision G13, 2026-12-15); a store that never applied one keeps the
 * place every release before 1.5.0 used, above Place order.
 */
final class BumpPlaces {

	/**
	 * Option holding the applied place.
	 */
	public const OPTION = 'scfe_order_bump_placement';

	/**
	 * Above Place order: the place before 1.5.0.
	 */
	public const BEFORE_SUBMIT = 'before_submit';

	/**
	 * Under the order summary.
	 */
	public const AFTER_SUMMARY = 'after_summary';

	/**
	 * Before the payment methods.
	 */
	public const BEFORE_PAYMENT = 'before_payment';

	/**
	 * After the contact details.
	 */
	public const AFTER_CONTACT = 'after_contact';

	/**
	 * For each place: the classic checkout's action, whether WooCommerce
	 * draws that action again when the checkout updates, whether it prints
	 * inside the order review table, the Checkout block the bump is
	 * set beside, and on which side of it.
	 *
	 * @var array<string, array{classic: string, refreshed: bool, table_row: bool, block: string, after: bool}>
	 */
	private const PLACES = array(
		self::BEFORE_SUBMIT  => array(
			'classic'   => 'woocommerce_review_order_before_submit',
			'refreshed' => true,
			'table_row' => false,
			'block'     => 'woocommerce/checkout-actions-block',
			'after'     => false,
		),
		self::AFTER_SUMMARY  => array(
			'classic'   => 'woocommerce_review_order_after_order_total',
			'refreshed' => true,
			'table_row' => true,
			'block'     => 'woocommerce/checkout-order-summary-block',
			'after'     => true,
		),
		self::BEFORE_PAYMENT => array(
			'classic'   => 'woocommerce_review_order_before_payment',
			'refreshed' => false,
			'table_row' => false,
			'block'     => 'woocommerce/checkout-payment-block',
			'after'     => false,
		),
		self::AFTER_CONTACT  => array(
			'classic'   => 'woocommerce_checkout_after_customer_details',
			'refreshed' => false,
			'table_row' => false,
			'block'     => 'woocommerce/checkout-contact-information-block',
			'after'     => true,
		),
	);

	/**
	 * Every place, by name.
	 *
	 * @return array<string, array{classic: string, refreshed: bool, table_row: bool, block: string, after: bool}>
	 */
	public static function all(): array {
		return self::PLACES;
	}

	/**
	 * Whether a name is a place.
	 *
	 * @param mixed $place Value to check.
	 */
	public static function exists( $place ): bool {
		return is_string( $place ) && isset( self::PLACES[ $place ] );
	}

	/**
	 * The applied place, as stored.
	 */
	public function stored(): string {
		$stored = get_option( self::OPTION, self::BEFORE_SUBMIT );

		return self::exists( $stored ) ? (string) $stored : self::BEFORE_SUBMIT;
	}

	/**
	 * Store a place as the applied one.
	 *
	 * @param string $place Place name.
	 */
	public function store( string $place ): bool {
		if ( ! self::exists( $place ) ) {
			return false;
		}

		return $place === $this->stored() || update_option( self::OPTION, $place, false );
	}

	/**
	 * The place this request draws the bump in.
	 */
	public function current(): string {
		$stored = $this->stored();

		/**
		 * Filter where this request draws the order bump. An A/B test of the
		 * bump's place shows a shopper its version this way.
		 *
		 * @since 1.5.0
		 *
		 * @param string $place  One of before_submit, after_summary, before_payment, after_contact.
		 */
		$place = apply_filters( 'scfe_order_bump_placement', $stored );

		return self::exists( $place ) ? (string) $place : $stored;
	}
}
