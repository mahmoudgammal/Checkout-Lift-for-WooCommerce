<?php
/**
 * The order bump in the Store API cart.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;

/**
 * Tells the Checkout block what to offer and takes the shopper's answer.
 *
 * Both ride WooCommerce's own cart routes: the offer is extension data in
 * every cart response, and the answer arrives through `cart/extensions`,
 * after which WooCommerce recalculates and returns the cart. The answer names
 * the bump and is a yes or a no and, for a variable product, one of the
 * offered variations; the product, quantity and price are decided here.
 *
 * The data lists the offers this shopper is shown, in the merchant's order;
 * an empty list means none.
 */
final class BlocksBumpCart {

	/**
	 * Store API namespace of the bump's data and of its update callback.
	 */
	public const NAMESPACE = 'checkout-lift-order-bump';

	/**
	 * Create the extension.
	 *
	 * @param BumpOffers  $offers  Which bumps this shopper is shown.
	 * @param BumpContent $content What an offer says.
	 */
	public function __construct(
		private BumpOffers $offers,
		private BumpContent $content
	) {
	}

	/**
	 * Register the data and the update callback with the Store API.
	 */
	public function register(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				// `CartSchema::IDENTIFIER`, written out because the static-analysis stubs lack that class.
				'endpoint'        => 'cart',
				'namespace'       => self::NAMESPACE,
				'data_callback'   => array( $this, 'data' ),
				'schema_callback' => array( $this, 'schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => self::NAMESPACE,
				'callback'  => array( $this, 'update' ),
			)
		);
	}

	/**
	 * The offers this shopper is shown.
	 *
	 * @return array{offers: list<array{id: string, accepted: bool, title: string, description: string, price: string, image: string, choices: list<array{id: int, label: string, price: string, open: list<array{key: string, label: string, options: list<array{value: string, label: string}>}>}>, selected: int, values: array<string, string>}>}
	 */
	public function data(): array {
		return array( 'offers' => array_map( array( $this, 'offer' ), $this->offers->shown() ) );
	}

	/**
	 * One offer as the block draws it.
	 *
	 * @param BumpOffer $offer The offer.
	 * @return array{id: string, accepted: bool, title: string, description: string, price: string, image: string, choices: list<array{id: int, label: string, price: string, open: list<array{key: string, label: string, options: list<array{value: string, label: string}>}>}>, selected: int, values: array<string, string>}
	 */
	private function offer( BumpOffer $offer ): array {
		$selected = $offer->selected();
		$parts    = $this->content->parts( $offer, $selected );

		return array(
			'id'          => $offer->id(),
			'accepted'    => $offer->accepted(),
			'title'       => $parts['title'],
			'description' => $parts['description'],
			// Markup the block prints as it is, so it is filtered before it leaves.
			'price'       => wp_kses_post( $parts['price'] ),
			'image'       => wp_kses_post( $parts['image'] ),
			'choices'     => array_map(
				static fn( array $choice ): array => array_merge( $choice, array( 'price' => wp_kses_post( $choice['price'] ) ) ),
				$parts['choices']
			),
			'selected'    => $selected,
			'values'      => $offer->selected_values(),
		);
	}
	/**
	 * Describe the offers for the cart schema.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function schema(): array {
		$text = array(
			'type'     => 'string',
			'context'  => array( 'view', 'edit' ),
			'readonly' => true,
		);
		$flag = array_merge( $text, array( 'type' => 'boolean' ) );

		$offer = array(
			'id'          => array_merge( $text, array( 'description' => __( 'Id of the order bump.', 'checkout-lift-for-woocommerce' ) ) ),
			'accepted'    => array_merge( $flag, array( 'description' => __( 'Whether the order bump is in the cart.', 'checkout-lift-for-woocommerce' ) ) ),
			'title'       => array_merge( $text, array( 'description' => __( 'Title of the order bump.', 'checkout-lift-for-woocommerce' ) ) ),
			'description' => array_merge( $text, array( 'description' => __( 'Description of the order bump.', 'checkout-lift-for-woocommerce' ) ) ),
			'price'       => array_merge( $text, array( 'description' => __( 'Price of the offered product, as HTML.', 'checkout-lift-for-woocommerce' ) ) ),
			'image'       => array_merge( $text, array( 'description' => __( 'Image of the order bump, as HTML.', 'checkout-lift-for-woocommerce' ) ) ),
			'choices'     => array(
				'description' => __( 'Variations of the offered product the shopper may choose from.', 'checkout-lift-for-woocommerce' ),
				'type'        => 'array',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
				'items'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'    => array( 'type' => 'integer' ),
						'label' => array( 'type' => 'string' ),
						'price' => array( 'type' => 'string' ),
						'open'  => array(
							'description' => __( 'Attributes this variation leaves open, with the values the shopper may choose.', 'checkout-lift-for-woocommerce' ),
							'type'        => 'array',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'key'     => array( 'type' => 'string' ),
									'label'   => array( 'type' => 'string' ),
									'options' => array(
										'type'  => 'array',
										'items' => array(
											'type'       => 'object',
											'properties' => array(
												'value' => array( 'type' => 'string' ),
												'label' => array( 'type' => 'string' ),
											),
										),
									),
								),
							),
						),
					),
				),
			),
			'selected'    => array_merge(
				$text,
				array(
					'type'        => 'integer',
					'description' => __( 'Variation shown selected in the order bump.', 'checkout-lift-for-woocommerce' ),
				)
			),
			'values'      => array(
				'description'          => __( 'Values shown selected for the attributes the selected variation leaves open, by attribute.', 'checkout-lift-for-woocommerce' ),
				'type'                 => 'object',
				'context'              => array( 'view', 'edit' ),
				'readonly'             => true,
				'additionalProperties' => array( 'type' => 'string' ),
			),
		);

		return array(
			'offers' => array(
				'description' => __( 'Order bumps shown to this cart, in the merchant\'s order.', 'checkout-lift-for-woocommerce' ),
				'type'        => 'array',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
				'items'       => array(
					'type'       => 'object',
					'properties' => $offer,
				),
			),
		);
	}

	/**
	 * Record the shopper's answer.
	 *
	 * @param mixed $data Data sent with the cart update: `id`, the bump's id
	 *                    (Lite's `main` when absent), `accepted`, a boolean, and
	 *                    `variation`, the chosen variation's id for a variable product, and
	 *                    `attributes`, values for the attributes that variation leaves open.
	 * @throws RouteException When the answer is not a yes or a no.
	 */
	public function update( $data ): void {
		$id        = is_array( $data ) && is_string( $data['id'] ?? null ) ? sanitize_key( $data['id'] ) : BumpSettings::BUMP_ID;
		$accepted  = is_array( $data ) ? ( $data['accepted'] ?? null ) : null;
		$variation = is_array( $data ) ? ( $data['variation'] ?? 0 ) : 0;
		$sent      = is_array( $data ) && is_array( $data['attributes'] ?? null ) ? $data['attributes'] : array();
		$values    = array();

		foreach ( $sent as $key => $value ) {
			if ( is_string( $key ) && is_string( $value ) ) {
				$values[ $key ] = wc_clean( $value );
			}
		}

		if ( ! is_bool( $accepted ) ) {
			throw new RouteException( 'scfe_invalid_order_bump', esc_html__( 'The offer could not be updated. Please try again.', 'checkout-lift-for-woocommerce' ), 400 );
		}

		$this->offers->choose( $id, $accepted, is_scalar( $variation ) ? absint( $variation ) : 0, $values );
	}
}
