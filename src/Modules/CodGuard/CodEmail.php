<?php
/**
 * The email asking a customer to confirm a cash on delivery order.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Email\BrandedEmailTemplate;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Email\EmailMessage;
use WC_Order;

/**
 * Same branded layout as payment reminders: Confirm is the main button and
 * Cancel a plain link under the order. It is about an order the customer
 * just placed, so it carries no unsubscribe link.
 */
final class CodEmail {

	/**
	 * Create the email.
	 *
	 * @param BrandedEmailTemplate $layout Shared email layout.
	 */
	public function __construct( private BrandedEmailTemplate $layout ) {
	}

	/**
	 * Subject and HTML.
	 *
	 * @param WC_Order $order       The order.
	 * @param string   $confirm_url Link that opens the page to confirm.
	 * @param string   $cancel_url  Link that opens the page to cancel.
	 * @return array{subject: string, html: string}
	 */
	public function build( WC_Order $order, string $confirm_url, string $cancel_url ): array {
		$colors = $this->layout->palette( 'conversion' );
		$number = (string) $order->get_order_number();
		$name   = trim( (string) $order->get_billing_first_name() );

		return array(
			/* translators: %s: order number. */
			'subject' => sprintf( __( 'Please confirm your order #%s', 'checkout-lift-for-woocommerce' ), $number ),
			'html'    => $this->layout->render(
				new EmailMessage(
					$colors,
					__( 'One click confirms your cash on delivery order.', 'checkout-lift-for-woocommerce' ),
					/* translators: %s: customer first name. */
					'' !== $name ? sprintf( __( 'Hi %s,', 'checkout-lift-for-woocommerce' ), $name ) : __( 'Hi,', 'checkout-lift-for-woocommerce' ),
					__( 'Please confirm your order', 'checkout-lift-for-woocommerce' ),
					/* translators: %s: order number. */
					sprintf( __( 'You chose to pay for order #%s in cash on delivery. Please confirm you still want it, so the store can prepare it.', 'checkout-lift-for-woocommerce' ), $number ),
					$this->summary( $order, $colors ) . $this->cancel_line( $cancel_url, $colors ),
					$confirm_url,
					__( 'Confirm my order', 'checkout-lift-for-woocommerce' ),
					__( 'If you did not place this order, you can cancel it with the link above or ignore this email.', 'checkout-lift-for-woocommerce' ),
					array(),
					'',
					''
				)
			),
		);
	}

	/**
	 * Order number and total.
	 *
	 * @param WC_Order              $order  The order.
	 * @param array<string, string> $colors Palette.
	 */
	private function summary( WC_Order $order, array $colors ): string {
		return sprintf(
			'<table role="presentation" width="100%%" cellspacing="0" cellpadding="0" border="0" style="border:1px solid %1$s;border-radius:12px;margin:20px 0 0;background-color:%2$s;" bgcolor="%2$s"><tr><td style="padding:12px 14px;font-size:15px;">%3$s</td><td style="padding:12px 14px;text-align:%4$s;white-space:nowrap;font-size:15px;"><span style="font-size:12px;color:%5$s;">%6$s</span><br><strong>%7$s</strong></td></tr></table>',
			esc_attr( $colors['border'] ),
			esc_attr( $colors['surface'] ),
			/* translators: %s: order number. */
			esc_html( sprintf( __( 'Order #%s', 'checkout-lift-for-woocommerce' ), $order->get_order_number() ) ),
			is_rtl() ? 'left' : 'right',
			esc_attr( $colors['muted'] ),
			esc_html__( 'To pay on delivery', 'checkout-lift-for-woocommerce' ),
			wp_kses_post( $order->get_formatted_order_total() )
		);
	}

	/**
	 * The plain cancel link.
	 *
	 * @param string                $cancel_url Link.
	 * @param array<string, string> $colors     Palette.
	 */
	private function cancel_line( string $cancel_url, array $colors ): string {
		return sprintf(
			'<p style="font-size:15px;line-height:1.7;margin:16px 0 0;color:%1$s;">%2$s <a href="%3$s" style="color:%4$s;">%5$s</a></p>',
			esc_attr( $colors['muted'] ),
			esc_html__( 'Changed your mind?', 'checkout-lift-for-woocommerce' ),
			esc_url( $cancel_url ),
			esc_attr( $colors['primary'] ),
			esc_html__( 'Cancel this order', 'checkout-lift-for-woocommerce' )
		);
	}
}
