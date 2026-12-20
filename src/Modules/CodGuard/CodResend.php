<?php
/**
 * Sending the confirmation request again, from the order screen.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

use WC_Order;

/**
 * A store manager may send the request again while the customer has not
 * answered: once an hour at most and 3 times per order (owner decision D8,
 * 2026-12-20). The new message has a new link; the old one stops working.
 */
final class CodResend {

	public const ACTION = 'scfe_cod_resend';

	public const RESULT_ARG = 'scfe_cod_resend';

	public const MAX_RESENDS = 3;

	public const GAP = HOUR_IN_SECONDS;

	public const COUNT_META = '_scfe_cod_resends';

	public const TIME_META = '_scfe_cod_resent_at';

	public const SENT = 'sent';

	public const QUEUED = 'queued';

	public const WAIT = 'wait';

	public const LIMIT = 'limit';

	public const CLOSED = 'closed';

	/**
	 * Create the resend action.
	 *
	 * @param CodRepository $orders Confirmation rows.
	 * @param CodWorker     $worker Sends the request.
	 */
	public function __construct(
		private CodRepository $orders,
		private CodWorker $worker
	) {
	}

	/**
	 * Why the request cannot be sent again now, or an empty string.
	 *
	 * @param WC_Order             $order Order.
	 * @param array<string, mixed> $row   Confirmation row.
	 */
	public function refusal( WC_Order $order, array $row ): string {
		// The same rule as CodRepository::reopen(): nobody answered, and the
		// request went out or ran out of attempts.
		$open     = '' === $row['answer'] && '' === $row['outcome'];
		$finished = null !== $row['sent_at'] || (int) $row['attempts'] >= CodRepository::MAX_ATTEMPTS;

		if ( ! $open || ! $finished ) {
			return self::CLOSED;
		}

		if ( $this->count( $order ) >= self::MAX_RESENDS ) {
			return self::LIMIT;
		}

		return $this->next_time( $order ) > time() ? self::WAIT : '';
	}

	/**
	 * Times the request was sent again.
	 *
	 * @param WC_Order $order Order.
	 */
	public function count( WC_Order $order ): int {
		return absint( $order->get_meta( self::COUNT_META ) );
	}

	/**
	 * Earliest time it may be sent again.
	 *
	 * @param WC_Order $order Order.
	 */
	public function next_time( WC_Order $order ): int {
		$last = absint( $order->get_meta( self::TIME_META ) );

		return 0 === $last ? 0 : $last + self::GAP;
	}

	/**
	 * Link of the box's button.
	 *
	 * @param WC_Order $order Order.
	 */
	public function url( WC_Order $order ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'   => self::ACTION,
					'order_id' => $order->get_id(),
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION . '_' . $order->get_id()
		);
	}

	/**
	 * `admin_post_scfe_cod_resend`: send again, then go back to the order.
	 */
	public function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only to name the nonce, which is checked next.
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;

		check_admin_referer( self::ACTION . '_' . $order_id );

		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own per-order capability, which its order screen checks.
		if ( $order_id <= 0 || ! ( current_user_can( 'edit_shop_order', $order_id ) || current_user_can( 'manage_woocommerce' ) ) ) {
			wp_die( esc_html__( 'You are not allowed to change this order.', 'checkout-lift-for-woocommerce' ), '', array( 'response' => 403 ) );
		}

		$order = wc_get_order( $order_id );
		$row   = $order instanceof WC_Order ? $this->orders->find_by_order( $order_id ) : null;

		if ( ! $order instanceof WC_Order || null === $row ) {
			wp_die( esc_html__( 'This order no longer exists.', 'checkout-lift-for-woocommerce' ), '', array( 'response' => 404 ) );
		}

		wp_safe_redirect( add_query_arg( self::RESULT_ARG, $this->resend( $order, $row ), $order->get_edit_order_url() ) );
		exit;
	}

	/**
	 * Send again when allowed.
	 *
	 * @param WC_Order             $order Order.
	 * @param array<string, mixed> $row   Confirmation row.
	 * @return string One of the result constants.
	 */
	private function resend( WC_Order $order, array $row ): string {
		$refusal = $this->refusal( $order, $row );

		if ( '' !== $refusal ) {
			return $refusal;
		}

		if ( ! $this->orders->reopen( (int) $row['id'] ) ) {
			return self::CLOSED;
		}

		$order->update_meta_data( self::COUNT_META, (string) ( $this->count( $order ) + 1 ) );
		$order->update_meta_data( self::TIME_META, (string) time() );
		$order->save();

		$this->worker->send( $order->get_id() );

		$after = $this->orders->find_by_order( $order->get_id() );

		// A send that failed now is retried by the 15-minute run.
		return null !== $after && null !== $after['sent_at'] ? self::SENT : self::QUEUED;
	}
}
