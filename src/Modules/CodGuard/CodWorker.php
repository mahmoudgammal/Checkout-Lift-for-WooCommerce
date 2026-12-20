<?php
/**
 * Send confirmation requests and flag orders nobody confirmed.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\ResumeToken;
use DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueWorker;
use WC_Order;

/**
 * A request is sent once, right after the order, by a single cron event; the
 * 15-minute run retries a failed send (3 attempts in all) and flags orders
 * whose time to confirm passed. Nothing is cancelled automatically.
 *
 * Each attempt makes a new token, so only the link of the message that went
 * out works.
 */
final class CodWorker {

	public const HOOK = 'scfe_cod_guard_run';

	public const SEND_HOOK = 'scfe_cod_guard_send';

	private const BATCH = 25;

	/**
	 * Create the worker.
	 *
	 * @param CodRepository $orders   Confirmation rows.
	 * @param CodSettings   $settings Merchant settings.
	 * @param CodMailer     $mailer   Email.
	 * @param CodLink       $link     Links.
	 * @param ResumeToken   $tokens   Token maker.
	 */
	public function __construct(
		private CodRepository $orders,
		private CodSettings $settings,
		private CodMailer $mailer,
		private CodLink $link,
		private ResumeToken $tokens
	) {
	}

	/**
	 * Keep the 15-minute run scheduled exactly while confirmation is on.
	 */
	public function sync_schedule(): void {
		$next = wp_next_scheduled( self::HOOK );

		if ( $this->settings->enabled() && false === $next ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, RescueWorker::SCHEDULE, self::HOOK );
		} elseif ( ! $this->settings->enabled() && false !== $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * The 15-minute run.
	 */
	public function run(): void {
		foreach ( $this->orders->due_to_send( self::BATCH ) as $row ) {
			$this->send_row( $row );
		}

		foreach ( $this->orders->due_to_flag( self::BATCH ) as $row ) {
			$this->flag( $row );
		}
	}

	/**
	 * The event scheduled when the order was placed.
	 *
	 * @param mixed $order_id Order ID.
	 */
	public function send( $order_id ): void {
		$row = $this->orders->find_by_order( (int) $order_id );

		if ( null !== $row ) {
			$this->send_row( $row );
		}
	}

	/**
	 * One attempt to send one request.
	 *
	 * @param array<string, mixed> $row Confirmation row.
	 */
	private function send_row( array $row ): void {
		$id = (int) $row['id'];

		if ( ! $this->orders->claim( $id ) ) {
			return;
		}

		$order = wc_get_order( (int) $row['order_id'] );

		if ( ! $order instanceof WC_Order ) {
			$this->orders->delete_for_order( (int) $row['order_id'] );

			return;
		}

		$token = $this->tokens->create();

		// A link whose token was not stored would only show "not valid".
		if ( ! $this->orders->set_token( $id, $this->tokens->hash( $token ) ) ) {
			$this->orders->release( $id );

			return;
		}

		$last = (int) $row['attempts'] + 1 >= CodRepository::MAX_ATTEMPTS;

		/**
		 * Send the confirmation request another way than email.
		 *
		 * Return true when it was sent, false to try again later, or leave
		 * null for the email.
		 *
		 * @since 1.5.0
		 *
		 * @param bool|null $delivered Null by default.
		 * @param WC_Order  $order     The order.
		 * @param string    $link      Link to the page where the customer confirms or cancels.
		 * @param bool      $last      Whether this is the last attempt.
		 */
		$delivered = apply_filters( 'scfe_cod_guard_deliver', null, $order, $this->link->url( $token ), $last );
		$by_email  = ! is_bool( $delivered );
		$sent      = $by_email ? $this->mailer->send( $order, $this->link->url( $token, CodLink::CONFIRM ), $this->link->url( $token, CodLink::CANCEL ) ) : $delivered;

		if ( $sent ) {
			$this->orders->mark_sent( $id, $by_email ? 'email' : 'message' );
			$order->add_order_note(
				$by_email
					? __( 'Checkout Lift: asked the customer by email to confirm this cash on delivery order.', 'checkout-lift-for-woocommerce' )
					: __( 'Checkout Lift: asked the customer by WhatsApp or SMS to confirm this cash on delivery order.', 'checkout-lift-for-woocommerce' )
			);

			return;
		}

		$this->orders->release( $id );

		if ( $last ) {
			$order->add_order_note( __( 'Checkout Lift: the request to confirm this cash on delivery order could not be sent. Please contact the customer before shipping.', 'checkout-lift-for-woocommerce' ) );
		}
	}

	/**
	 * Flag one order nobody confirmed in time.
	 *
	 * @param array<string, mixed> $row Confirmation row.
	 */
	private function flag( array $row ): void {
		if ( ! $this->orders->flag( (int) $row['id'] ) ) {
			return;
		}

		$order = wc_get_order( (int) $row['order_id'] );

		if ( $order instanceof WC_Order ) {
			$order->add_order_note( __( 'Checkout Lift: the customer did not confirm this cash on delivery order in time. Please check with the customer before shipping.', 'checkout-lift-for-woocommerce' ) );
		}
	}
}
