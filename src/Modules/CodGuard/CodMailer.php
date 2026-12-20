<?php
/**
 * Send the confirmation email.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

use WC_Order;

/**
 * Sends to the order's billing email through `wp_mail()`.
 */
final class CodMailer {

	/**
	 * Create the mailer.
	 *
	 * @param CodEmail $email Email builder.
	 */
	public function __construct( private CodEmail $email ) {
	}

	/**
	 * Send one request.
	 *
	 * @param WC_Order $order       The order.
	 * @param string   $confirm_url Confirm link.
	 * @param string   $cancel_url  Cancel link.
	 */
	public function send( WC_Order $order, string $confirm_url, string $cancel_url ): bool {
		$to = (string) $order->get_billing_email();

		if ( ! is_email( $to ) ) {
			return false;
		}

		$message = $this->email->build( $order, $confirm_url, $cancel_url );

		return (bool) wp_mail(
			$to,
			wp_specialchars_decode( $message['subject'], ENT_QUOTES ),
			$message['html'],
			array( 'Content-Type: text/html; charset=UTF-8' )
		);
	}
}
