<?php
/**
 * What a screen reader is told when a shopper answers an order bump.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * The words spoken once the order has followed the shopper's answer: the
 * offer went in or out, and the order's new total. The same on the classic
 * checkout and on the Checkout block; each puts the total it shows in the
 * message.
 */
final class BumpAnnouncement {

	/**
	 * The two messages, each with a place for the order total.
	 *
	 * @return array{added: string, removed: string}
	 */
	public function messages(): array {
		return array(
			/* translators: %s: the order total with its currency, for example "EGP 370.00". */
			'added'   => __( 'Added to your order. Order total: %s', 'checkout-lift-for-woocommerce' ),
			/* translators: %s: the order total with its currency, for example "EGP 250.00". */
			'removed' => __( 'Removed from your order. Order total: %s', 'checkout-lift-for-woocommerce' ),
		);
	}
}
