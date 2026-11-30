<?php
/**
 * Custom order-field rendering.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CustomOrderFields;

use WC_Order;

/**
 * Renders base custom fields in admin and customer order views.
 */
final class OrderFieldsRenderer {

	/**
	 * Create the order fields renderer.
	 *
	 * @param OrderFieldRows $field_rows Order display rows.
	 */
	public function __construct( private OrderFieldRows $field_rows ) {
	}

	/**
	 * Register order display hooks.
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'render_admin' ) );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'render_customer' ) );
		// Same hook and priority WooCommerce uses for block checkout answers (`WC_Emails::init()`).
		add_action( 'woocommerce_email_customer_details', array( $this, 'render_email' ), 30, 3 );
	}

	/**
	 * Rows this plugin should list for an order.
	 *
	 * WooCommerce lists the answers to the fields it registered on a block
	 * order itself, on every surface this class covers: the admin order screen
	 * (`CheckoutFieldsAdmin`), the customer's order view
	 * (`CheckoutFieldsFrontend`) and the emails
	 * (`WC_Emails::additional_checkout_fields()`). Listing those here too showed
	 * each answer twice, so a block order gets only the answers WooCommerce
	 * does not know, which an add-on's block saved under the plugin's own key.
	 *
	 * @param WC_Order $order Order.
	 * @return list<array{label: string, value: string}>
	 */
	private function rows_for( WC_Order $order ): array {
		return 'store-api' === $order->get_created_via() ? $this->field_rows->for_block_order( $order ) : $this->field_rows->for_order( $order );
	}

	/**
	 * Render a classic order's answers in its emails.
	 *
	 * The action is public, so what it passes is checked rather than trusted
	 * to be an order.
	 *
	 * @param mixed $order         Order the email is about.
	 * @param bool  $sent_to_admin Whether the email goes to the store.
	 * @param bool  $plain_text    Whether the email is plain text.
	 */
	public function render_email( $order, $sent_to_admin = false, $plain_text = false ): void {
		unset( $sent_to_admin );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$rows = $this->rows_for( $order );

		if ( array() === $rows ) {
			return;
		}

		$heading = esc_html( __( 'Additional Information', 'checkout-lift-for-woocommerce' ) );

		if ( $plain_text ) {
			echo "\n" . $heading . "\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.

			foreach ( $rows as $row ) {
				echo esc_html( $row['label'] ) . ': ' . esc_html( $row['value'] ) . "\n";
			}

			return;
		}

		echo '<h2>' . $heading . '</h2><ul class="scfe-custom-fields" style="margin-bottom: 40px;">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.

		foreach ( $rows as $row ) {
			echo '<li><strong>' . esc_html( $row['label'] ) . '</strong>: ' . esc_html( $row['value'] ) . '</li>';
		}

		echo '</ul>';
	}

	/**
	 * Render fields once in the admin billing column.
	 *
	 * @param WC_Order $order Current order.
	 */
	public function render_admin( WC_Order $order ): void {
		$rows = $this->rows_for( $order );

		if ( array() === $rows ) {
			return;
		}

		echo '<div class="scfe-custom-fields"><h3>';
		esc_html_e( 'Custom Fields', 'checkout-lift-for-woocommerce' );
		echo '</h3>';

		foreach ( $rows as $row ) {
			$this->render_admin_row( $row );
		}

		echo '</div>';
	}

	/**
	 * Render fields after customer order details.
	 *
	 * @param WC_Order $order Current order.
	 */
	public function render_customer( WC_Order $order ): void {
		$rows = $this->rows_for( $order );

		if ( array() === $rows ) {
			return;
		}

		echo '<section class="woocommerce-customer-details scfe-custom-fields-thankyou"><h2>';
		esc_html_e( 'Additional Information', 'checkout-lift-for-woocommerce' );
		echo '</h2><table class="woocommerce-table woocommerce-table--customer-details shop_table customer_details"><tbody>';

		foreach ( $rows as $row ) {
			$this->render_customer_row( $row );
		}

		echo '</tbody></table></section>';
	}

	/**
	 * Render one admin row.
	 *
	 * @param array{label: string, value: string} $row Display row.
	 */
	private function render_admin_row( array $row ): void {
		echo '<p><strong>' . esc_html( $row['label'] ) . ':</strong> ' . esc_html( $row['value'] ) . '</p>';
	}

	/**
	 * Render one customer table row.
	 *
	 * @param array{label: string, value: string} $row Display row.
	 */
	private function render_customer_row( array $row ): void {
		echo '<tr><th>' . esc_html( $row['label'] ) . '</th><td>' . esc_html( $row['value'] ) . '</td></tr>';
	}
}
