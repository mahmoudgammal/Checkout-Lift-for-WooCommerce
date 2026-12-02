<?php
/**
 * Records field labels when an order is placed.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CustomOrderFields;

use WC_Order;

/**
 * Keeps the labels of the answered custom fields on each new order, on both checkouts.
 */
final class OrderFieldLabelRecorder {

	/**
	 * Runs after the answers are on the order: this plugin's and its add-ons'
	 * checkout hooks write them at the default priority.
	 */
	private const AFTER_ANSWERS = 20;

	/**
	 * Create the recorder.
	 *
	 * @param OrderFieldRows   $field_rows Reader of the answers on an order.
	 * @param OrderFieldLabels $labels     Labels kept with an order.
	 */
	public function __construct(
		private OrderFieldRows $field_rows,
		private OrderFieldLabels $labels
	) {
	}

	/**
	 * Register the order hooks of both checkouts.
	 *
	 * WooCommerce saves the order after each of these actions, so nothing is
	 * saved here. On the Checkout block the action comes after WooCommerce has
	 * put its own additional-field answers on the order
	 * (`CheckoutTrait::update_order_from_request()`).
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_checkout_create_order', array( $this, 'record' ), self::AFTER_ANSWERS );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'record' ), self::AFTER_ANSWERS );
	}

	/**
	 * Keep the labels of the fields this order answers.
	 *
	 * The actions are public, so what they pass is checked rather than
	 * trusted to be an order.
	 *
	 * @param mixed $order Order being created.
	 */
	public function record( $order ): void {
		if ( $order instanceof WC_Order ) {
			$this->labels->remember( $order, $this->field_rows->answered( $order ) );
		}
	}
}
