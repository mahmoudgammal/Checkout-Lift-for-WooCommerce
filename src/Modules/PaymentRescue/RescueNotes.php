<?php
/**
 * Order notes about payment reminders.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use WC_Order;

/**
 * Writes a private order note on each send, cancel and stop, through
 * WC_Order::add_order_note(), so it works with either order storage.
 */
final class RescueNotes {

	/**
	 * A reminder went out.
	 *
	 * @param WC_Order $order Order.
	 * @param int      $step  Reminder number.
	 */
	public function sent( WC_Order $order, int $step ): void {
		/* translators: %d: reminder number. */
		$order->add_order_note( sprintf( __( 'Checkout Lift sent payment reminder %d.', 'checkout-lift-for-woocommerce' ), $step ) );
	}

	/**
	 * A reminder was not sent.
	 *
	 * @param WC_Order $order  Order.
	 * @param int      $step   Reminder number.
	 * @param string   $reason Reason code.
	 */
	public function cancelled( WC_Order $order, int $step, string $reason ): void {
		/* translators: 1: reminder number, 2: why it was not sent. */
		$order->add_order_note( sprintf( __( 'Checkout Lift did not send payment reminder %1$d: %2$s', 'checkout-lift-for-woocommerce' ), $step, $this->words( $reason ) ) );
	}

	/**
	 * No more reminders will go for this order.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $reason Reason code.
	 */
	public function stopped( WC_Order $order, string $reason ): void {
		/* translators: %s: why reminders stopped. */
		$order->add_order_note( sprintf( __( 'Checkout Lift stopped payment reminders for this order: %s', 'checkout-lift-for-woocommerce' ), $this->words( $reason ) ) );
	}

	/**
	 * A reason in words.
	 *
	 * @param string $reason Reason code.
	 */
	public function words( string $reason ): string {
		$words = array(
			RescueEligibility::NOT_FAILED_NOW   => __( 'a payment for the order was in progress.', 'checkout-lift-for-woocommerce' ),
			RescueEligibility::ITEM_UNAVAILABLE => __( 'an item is out of stock.', 'checkout-lift-for-woocommerce' ),
			RescueEligibility::OFFLINE_METHOD   => __( 'the order now uses an offline payment method.', 'checkout-lift-for-woocommerce' ),
			RescueEligibility::NO_EMAIL         => __( 'the order has no valid email address.', 'checkout-lift-for-woocommerce' ),
			RescueEligibility::UNSUBSCRIBED     => __( 'the customer unsubscribed.', 'checkout-lift-for-woocommerce' ),
			RescueEligibility::PAID_ELSEWHERE   => __( 'the customer paid for another order after this one failed.', 'checkout-lift-for-woocommerce' ),
			RescueEligibility::TEST_ORDER       => __( 'the order was paid through a gateway in test mode.', 'checkout-lift-for-woocommerce' ),
			RescueEligibility::CANCELLED        => __( 'the order was cancelled.', 'checkout-lift-for-woocommerce' ),
			RescueEligibility::REFUNDED         => __( 'the order was refunded.', 'checkout-lift-for-woocommerce' ),
			RescueEligibility::OTHER_STATUS     => __( 'the order status changed.', 'checkout-lift-for-woocommerce' ),
			RescueOutcome::MERCHANT             => __( 'a store manager stopped them.', 'checkout-lift-for-woocommerce' ),
			RescueOutcome::SEND_FAILED          => __( 'the email could not be sent.', 'checkout-lift-for-woocommerce' ),
		);

		return $words[ $reason ] ?? __( 'the order can no longer get reminders.', 'checkout-lift-for-woocommerce' );
	}
}
