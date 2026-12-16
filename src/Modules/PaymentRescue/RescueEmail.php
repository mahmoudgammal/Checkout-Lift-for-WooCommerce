<?php
/**
 * The payment reminder email.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Email\BrandedEmailTemplate;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Email\EmailMessage;
use WC_Order;

/**
 * Builds the subject and HTML of one reminder from the order: its items,
 * quantities and total in the order's currency. No coupon is offered and the
 * total is never changed.
 */
final class RescueEmail {

	/**
	 * Items listed before "+ n more".
	 */
	private const MAX_ITEMS = 5;

	/**
	 * Create the email builder.
	 *
	 * @param BrandedEmailTemplate $layout Shared email layout.
	 */
	public function __construct( private BrandedEmailTemplate $layout ) {
	}

	/**
	 * Return the subject and HTML of a reminder.
	 *
	 * @param WC_Order $order           Failed order.
	 * @param int      $step            Reminder number.
	 * @param string   $link            Reminder link.
	 * @param string   $unsubscribe_url Unsubscribe URL.
	 * @return array{subject: string, html: string}
	 */
	public function build( WC_Order $order, int $step, string $link, string $unsubscribe_url ): array {
		$parts  = $this->parts( $order, $step );
		$colors = $this->layout->palette( $parts['palette'] );

		return array(
			'subject' => $parts['subject'],
			'html'    => $this->layout->render(
				new EmailMessage(
					$colors,
					$parts['preheader'],
					$this->greeting( $order ),
					$parts['headline'],
					$parts['lead'],
					$this->intro( $parts['intro'] ) . $this->order_panel( $order, $colors ) . $this->note( $parts['note'], $colors ),
					$link,
					__( 'Complete my payment', 'checkout-lift-for-woocommerce' ),
					__( 'If you have already paid, or no longer want this order, you can ignore this email.', 'checkout-lift-for-woocommerce' ),
					array(
						__( 'Your order and its items are saved', 'checkout-lift-for-woocommerce' ),
						__( 'You can choose any payment method this store offers', 'checkout-lift-for-woocommerce' ),
						__( 'You pay on this store\'s own checkout page', 'checkout-lift-for-woocommerce' ),
					),
					$unsubscribe_url,
					$parts['credit_source']
				)
			),
		);
	}

	/**
	 * The text of a reminder, after any add-on changes.
	 *
	 * @param WC_Order $order Failed order.
	 * @param int      $step  Reminder number.
	 * @return array{subject: string, preheader: string, headline: string, lead: string, intro: string, note: string, palette: string, credit_source: string}
	 */
	private function parts( WC_Order $order, int $step ): array {
		$number   = $order->get_order_number();
		$defaults = array(
			/* translators: %s: order number. */
			'subject'       => sprintf( __( 'Your payment for order #%s did not go through', 'checkout-lift-for-woocommerce' ), $number ),
			'preheader'     => __( 'Your order is saved. You can try the payment again.', 'checkout-lift-for-woocommerce' ),
			'headline'      => __( 'Your payment did not go through', 'checkout-lift-for-woocommerce' ),
			/* translators: %s: order number. */
			'lead'          => sprintf( __( 'We could not take the payment for order #%s, so the order is not complete yet. You can try again with the same payment method or another one.', 'checkout-lift-for-woocommerce' ), $number ),
			'intro'         => '',
			'note'          => '',
			'palette'       => 'conversion',
			'credit_source' => '',
		);

		/**
		 * Filter the text of a payment reminder.
		 *
		 * Every value is plain text; the layout escapes it. `intro` is shown
		 * above the order and `note` below it; both are empty by default.
		 * `palette` is `conversion` or `site`. `credit_source`, when not
		 * empty, adds a "Powered by Checkout Lift" line; Lite adds none.
		 *
		 * @since 1.4.3
		 *
		 * @param array<string, string> $parts Text of the reminder.
		 * @param WC_Order              $order The failed order.
		 * @param int                   $step  Reminder number, from 1.
		 */
		$filtered = apply_filters( 'scfe_payment_rescue_email', $defaults, $order, $step );
		$parts    = $defaults;

		foreach ( is_array( $filtered ) ? $filtered : array() as $key => $value ) {
			if ( array_key_exists( $key, $defaults ) && is_string( $value ) ) {
				$parts[ $key ] = $value;
			}
		}

		$parts['subject'] = '' !== trim( $parts['subject'] ) ? $parts['subject'] : $defaults['subject'];
		$parts['palette'] = 'site' === $parts['palette'] ? 'site' : 'conversion';

		return $parts;
	}

	/**
	 * "Hi Name," or "Hi,".
	 *
	 * @param WC_Order $order Order.
	 */
	private function greeting( WC_Order $order ): string {
		$name = trim( (string) $order->get_billing_first_name() );

		/* translators: %s: customer first name. */
		return '' !== $name ? sprintf( __( 'Hi %s,', 'checkout-lift-for-woocommerce' ), $name ) : __( 'Hi,', 'checkout-lift-for-woocommerce' );
	}

	/**
	 * The add-on's intro paragraph, escaped.
	 *
	 * @param string $intro Plain text.
	 */
	private function intro( string $intro ): string {
		if ( '' === trim( $intro ) ) {
			return '';
		}

		return '<div style="font-size:15px;line-height:1.7;margin:16px 0 0;">' . wpautop( esc_html( $intro ) ) . '</div>';
	}

	/**
	 * The add-on's line under the order, escaped.
	 *
	 * @param string                $note   Plain text.
	 * @param array<string, string> $colors Email colors.
	 */
	private function note( string $note, array $colors ): string {
		if ( '' === trim( $note ) ) {
			return '';
		}

		return sprintf( '<p style="font-size:15px;line-height:1.7;margin:16px 0 0;color:%1$s;">%2$s</p>', esc_attr( $colors['text'] ), esc_html( $note ) );
	}

	/**
	 * The order's items, quantities and total.
	 *
	 * @param WC_Order              $order  Order.
	 * @param array<string, string> $colors Email colors.
	 */
	private function order_panel( WC_Order $order, array $colors ): string {
		$items = array_values( $order->get_items() );
		$rows  = '';

		foreach ( array_slice( $items, 0, self::MAX_ITEMS ) as $item ) {
			$rows .= sprintf(
				'<tr><td style="padding:10px 14px;border-bottom:1px solid %1$s;font-size:15px;line-height:1.4;">%2$s<br><span style="font-size:13px;color:%3$s;">%4$s</span></td><td style="padding:10px 14px;border-bottom:1px solid %1$s;text-align:%5$s;white-space:nowrap;font-size:15px;font-weight:700;">%6$s</td></tr>',
				esc_attr( $colors['border'] ),
				esc_html( $item->get_name() ),
				esc_attr( $colors['muted'] ),
				/* translators: %s: item quantity. */
				esc_html( sprintf( __( 'Quantity: %s', 'checkout-lift-for-woocommerce' ), wc_stock_amount( $item->get_quantity() ) ) ),
				is_rtl() ? 'left' : 'right',
				wp_kses_post( $order->get_formatted_line_subtotal( $item ) )
			);
		}

		$hidden = count( $items ) - self::MAX_ITEMS;
		$more   = $hidden > 0
			/* translators: %d: number of order items not shown in the email. */
			? sprintf( _n( '+ %d more item', '+ %d more items', $hidden, 'checkout-lift-for-woocommerce' ), $hidden )
			: '';

		return sprintf(
			'<table role="presentation" width="100%%" cellspacing="0" cellpadding="0" border="0" style="border:1px solid %1$s;border-radius:12px;margin:20px 0 0;background-color:%2$s;" bgcolor="%2$s"><tr><td colspan="2" style="padding:12px 14px 4px;font-size:13px;font-weight:700;color:%3$s;">%4$s</td></tr>%5$s<tr><td style="padding:12px 14px;font-size:13px;color:%3$s;">%6$s</td><td style="padding:12px 14px;text-align:%7$s;white-space:nowrap;font-size:15px;"><span style="font-size:12px;color:%3$s;">%8$s</span><br><strong>%9$s</strong></td></tr></table>',
			esc_attr( $colors['border'] ),
			esc_attr( $colors['surface'] ),
			esc_attr( $colors['muted'] ),
			/* translators: %s: order number. */
			esc_html( sprintf( __( 'Order #%s', 'checkout-lift-for-woocommerce' ), $order->get_order_number() ) ),
			$rows,
			esc_html( $more ),
			is_rtl() ? 'left' : 'right',
			esc_html__( 'Total', 'checkout-lift-for-woocommerce' ),
			wp_kses_post( $order->get_formatted_order_total() )
		);
	}
}
