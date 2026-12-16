<?php
/**
 * The page an unsubscribe link opens.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe;

/**
 * Answers unsubscribe links with a short WordPress message page.
 */
final class UnsubscribePage {

	/**
	 * Create the page.
	 *
	 * @param UnsubscribeRequest $request Outcome of the visit.
	 */
	public function __construct( private UnsubscribeRequest $request ) {
	}

	/**
	 * Answer a request that carries an unsubscribe token; ignore others.
	 */
	public function maybe_answer(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The signed token is the credential; see UnsubscribeRequest.
		if ( ! isset( $_GET[ UnsubscribeLink::QUERY_ARG ] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The signed token is the credential; see UnsubscribeRequest.
		$token  = sanitize_text_field( wp_unslash( (string) $_GET[ UnsubscribeLink::QUERY_ARG ] ) );
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) : 'GET';

		$this->answer( $this->request->handle( $method, $token ) );
	}

	/**
	 * Show the page for an outcome and stop.
	 *
	 * @param string $outcome One of the UnsubscribeRequest constants.
	 */
	private function answer( string $outcome ): void {
		switch ( $outcome ) {
			case UnsubscribeRequest::CONFIRM:
				$message = $this->confirmation_form();
				$status  = 200;
				break;

			case UnsubscribeRequest::DONE:
			case UnsubscribeRequest::ALREADY:
				$message = esc_html__( 'You are unsubscribed. This store will not send you any more emails about orders you did not finish at checkout.', 'checkout-lift-for-woocommerce' );
				$status  = 200;
				break;

			case UnsubscribeRequest::FAILED:
				$message = esc_html__( 'Your request could not be saved. Please try again later.', 'checkout-lift-for-woocommerce' );
				$status  = 500;
				break;

			default:
				$message = esc_html__( 'This unsubscribe link is not valid. Please use the link from the most recent email.', 'checkout-lift-for-woocommerce' );
				$status  = 400;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every message is escaped above or built from escaped parts in confirmation_form().
		wp_die( $message, esc_html__( 'Unsubscribe', 'checkout-lift-for-woocommerce' ), array( 'response' => $status ) );
	}

	/**
	 * The confirmation question and button, posting back to this link.
	 */
	private function confirmation_form(): string {
		$action = esc_url( add_query_arg( array() ) );

		return '<p>' . esc_html__( 'Stop emails from this store about orders you did not finish at checkout?', 'checkout-lift-for-woocommerce' ) . '</p>'
			. '<form method="post" action="' . $action . '">'
			. '<button type="submit" class="button">' . esc_html__( 'Unsubscribe', 'checkout-lift-for-woocommerce' ) . '</button>'
			. '</form>';
	}
}
