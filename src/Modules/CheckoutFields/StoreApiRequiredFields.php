<?php
/**
 * Required custom fields on the Store API route of a classic store.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\StoreApiCheckoutValues;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository;
use WP_REST_Request;

/**
 * Refuses a Store API checkout that lacks a required field.
 *
 * A classic store's custom fields are not part of the Store API schema, so
 * that route can neither carry nor check them. Without this an order could
 * skip a field the merchant made required. A field hidden by a display
 * condition, disabled, or in the shipping section of an order that ships
 * nowhere is not demanded.
 *
 * The route does carry order notes, as `customer_note`, but WooCommerce
 * does not require them there, so a required order-notes setting is
 * checked here too. So is the billing phone, whose required setting a
 * classic store keeps out of the shared address fields (PhoneRequirement).
 * Other core address fields are left to WooCommerce, which reads the
 * plugin's required settings through those shared fields.
 */
final class StoreApiRequiredFields {

	/**
	 * Settings key of WooCommerce's order notes field.
	 */
	private const ORDER_NOTES = 'order_comments';

	/**
	 * Create the check.
	 *
	 * @param CheckoutFieldsRepository $checkout_fields Stored field settings.
	 * @param CheckoutBlocks           $blocks          Which checkout is configured.
	 * @param PhoneRequirement         $phone           Billing phone requirement.
	 */
	public function __construct(
		private CheckoutFieldsRepository $checkout_fields,
		private CheckoutBlocks $blocks,
		private PhoneRequirement $phone
	) {
	}

	/**
	 * Check every Store API checkout after the condition modules resolved it.
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'check' ), StoreApiCheckoutValues::CHECK_PRIORITY, 2 );
	}

	/**
	 * Refuse the checkout when a required field is missing.
	 *
	 * @param object          $order   Order being placed; not read.
	 * @param WP_REST_Request $request Store API checkout request.
	 * @throws RouteException When a required field applies and is missing.
	 */
	public function check( $order, WP_REST_Request $request ): void {
		unset( $order );

		if ( $this->blocks->in_use() ) {
			return;
		}

		$hidden = (array) apply_filters( 'scfe_hidden_checkout_fields', array() );
		$labels = $this->missing_labels( $hidden );

		if ( array() === $labels ) {
			$this->check_core_fields( $request, $hidden );

			return;
		}

		throw new RouteException(
			'scfe_checkout_fields_required',
			esc_html(
				sprintf(
					/* translators: %s: comma-separated checkout field labels. */
					__( 'This order needs details that can only be entered on the checkout page: %s. Please place the order from the checkout page.', 'checkout-lift-for-woocommerce' ),
					implode( ', ', $labels )
				)
			),
			400
		);
	}

	/**
	 * Refuse the checkout when required order notes or billing phone are empty.
	 *
	 * @param WP_REST_Request $request Store API checkout request.
	 * @param array<mixed>    $hidden  Field keys hidden for this order.
	 * @throws RouteException When one of them is required and empty.
	 */
	private function check_core_fields( WP_REST_Request $request, array $hidden ): void {
		$fields = $this->checkout_fields->display_fields();
		$notes  = $fields['order'][ self::ORDER_NOTES ] ?? array();

		if ( false !== ( $notes['enabled'] ?? true ) && ! empty( $notes['required'] ) && ! in_array( self::ORDER_NOTES, $hidden, true ) && ! $this->filled( $request->get_param( 'customer_note' ) ) ) {
			$this->refuse( $this->label( $notes, __( 'Order notes', 'checkout-lift-for-woocommerce' ) ) );
		}

		$billing = $fields['billing'] ?? array();
		$address = $request->get_param( 'billing_address' );

		if ( $this->phone->billing_phone_required( $billing ) && ! in_array( PhoneRequirement::BILLING_PHONE, $hidden, true ) && ! $this->filled( is_array( $address ) ? ( $address['phone'] ?? null ) : null ) ) {
			$this->refuse( $this->label( $billing[ PhoneRequirement::BILLING_PHONE ], __( 'Phone', 'checkout-lift-for-woocommerce' ) ) );
		}
	}

	/**
	 * Whether a submitted value holds more than whitespace.
	 *
	 * @param mixed $value Submitted value.
	 */
	private function filled( $value ): bool {
		return is_string( $value ) && '' !== trim( $value );
	}

	/**
	 * Refuse the checkout for one missing field.
	 *
	 * @param string $label Field label.
	 * @throws RouteException Always.
	 */
	private function refuse( string $label ): void {
		throw new RouteException(
			'scfe_checkout_field_required',
			esc_html(
				sprintf(
					/* translators: %s: checkout field label. */
					__( '%s is a required field.', 'checkout-lift-for-woocommerce' ),
					$label
				)
			),
			400
		);
	}

	/**
	 * Labels of the required custom fields that apply to this order.
	 *
	 * @param array<mixed> $hidden Field keys hidden for this order.
	 * @return list<string>
	 */
	private function missing_labels( array $hidden ): array {
		$needs_shipping = $this->needs_shipping_address();
		$labels         = array();

		foreach ( $this->checkout_fields->fields() as $section => $fields ) {
			if ( 'shipping' === $section && ! $needs_shipping ) {
				continue;
			}

			foreach ( $fields as $key => $settings ) {
				if ( empty( $settings['custom'] ) || empty( $settings['enabled'] ) || empty( $settings['required'] ) || in_array( $key, $hidden, true ) ) {
					continue;
				}

				$labels[] = $this->label( $settings, (string) $key );
			}
		}

		return $labels;
	}

	/**
	 * The stored label, or a fallback when it is empty.
	 *
	 * @param array<string, mixed> $settings Field settings.
	 * @param string               $fallback Name to use without a label.
	 */
	private function label( array $settings, string $fallback ): string {
		$label = is_string( $settings['label'] ?? null ) ? trim( $settings['label'] ) : '';

		return '' !== $label ? $label : $fallback;
	}

	/**
	 * Whether the cart ships to an address, so shipping fields apply.
	 */
	private function needs_shipping_address(): bool {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;

		return is_object( $cart ) && method_exists( $cart, 'needs_shipping_address' ) && (bool) $cart->needs_shipping_address();
	}
}
