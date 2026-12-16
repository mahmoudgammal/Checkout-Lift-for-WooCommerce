<?php
/**
 * Sends one payment reminder.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\UnsubscribeList;
use WC_Order;

/**
 * Mails a reminder through wp_mail() with the same headers as the recovery
 * emails: HTML, and the List-Unsubscribe headers that let mail apps offer a
 * one-click unsubscribe.
 */
final class RescueMailer {

	/**
	 * Create the mailer.
	 *
	 * @param RescueEmail     $email        Subject and HTML.
	 * @param RescueLink      $link         Reminder links.
	 * @param UnsubscribeList $unsubscribes Unsubscribe links.
	 */
	public function __construct(
		private RescueEmail $email,
		private RescueLink $link,
		private UnsubscribeList $unsubscribes
	) {
	}

	/**
	 * Send a reminder carrying a token.
	 *
	 * @param WC_Order $order Failed order.
	 * @param int      $step  Reminder number.
	 * @param string   $token Link token of this reminder.
	 * @return bool Whether wp_mail() accepted it.
	 */
	public function send( WC_Order $order, int $step, string $token ): bool {
		$to          = (string) $order->get_billing_email();
		$unsubscribe = $this->unsubscribes->link( $to );
		$message     = $this->email->build( $order, $step, $this->link->url( $token ), $unsubscribe );

		return (bool) wp_mail(
			$to,
			wp_specialchars_decode( $message['subject'], ENT_QUOTES ),
			$message['html'],
			array(
				'Content-Type: text/html; charset=UTF-8',
				'List-Unsubscribe: <' . esc_url_raw( $unsubscribe ) . '>',
				'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
			)
		);
	}
}
