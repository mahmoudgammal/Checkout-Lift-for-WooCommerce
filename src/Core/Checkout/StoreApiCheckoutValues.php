<?php
/**
 * Store API checkout request read as classic checkout values.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout;

use WP_REST_Request;

/**
 * Gives a Store API checkout the keys the classic checkout posts.
 *
 * Condition resolvers compare rules against keys such as `billing_country`,
 * `payment_method` and `shipping_method`. A store that runs the classic
 * checkout can still receive orders on the Store API checkout route, and
 * those orders must meet the same conditions.
 */
final class StoreApiCheckoutValues {

	/**
	 * Priority at which condition modules resolve hidden fields for a Store
	 * API checkout on `woocommerce_store_api_checkout_update_order_from_request`.
	 */
	public const RESOLVE_PRIORITY = 5;

	/**
	 * Priority at which required fields are checked, after every resolver.
	 */
	public const CHECK_PRIORITY = 10;

	/**
	 * Request address parameter by classic section.
	 */
	private const ADDRESSES = array(
		'billing'  => 'billing_address',
		'shipping' => 'shipping_address',
	);

	/**
	 * Read the request.
	 *
	 * @param WP_REST_Request $request Store API checkout request.
	 * @return array<string, mixed> Values keyed as the classic checkout posts them.
	 */
	public function from_request( WP_REST_Request $request ): array {
		$values = array();

		foreach ( self::ADDRESSES as $section => $parameter ) {
			$address = $request->get_param( $parameter );

			if ( ! is_array( $address ) ) {
				continue;
			}

			foreach ( $address as $key => $value ) {
				if ( is_string( $key ) && is_scalar( $value ) ) {
					$values[ $section . '_' . $key ] = (string) $value;
				}
			}
		}

		$payment_method = $request->get_param( 'payment_method' );

		if ( is_string( $payment_method ) ) {
			$values['payment_method'] = $payment_method;
		}

		$values['shipping_method'] = $this->chosen_shipping_methods();

		return $values;
	}

	/**
	 * Rates chosen for each package, which the Store API keeps in the session.
	 *
	 * @return list<string>
	 */
	private function chosen_shipping_methods(): array {
		$session = function_exists( 'WC' ) ? WC()->session : null;
		$chosen  = is_object( $session ) ? $session->get( 'chosen_shipping_methods', array() ) : array();

		return is_array( $chosen ) ? array_values( array_filter( $chosen, 'is_string' ) ) : array();
	}
}
