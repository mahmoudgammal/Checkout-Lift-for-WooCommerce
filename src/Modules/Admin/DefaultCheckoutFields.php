<?php
/**
 * Default checkout fields for the admin editor.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\Admin;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\DefaultFieldLabels;

/**
 * Provides a stable admin-side fallback for WooCommerce standard fields.
 */
final class DefaultCheckoutFields {

	/**
	 * Default labels of core fields.
	 *
	 * @var DefaultFieldLabels
	 */
	private DefaultFieldLabels $labels;

	/**
	 * Create the provider.
	 */
	public function __construct() {
		$this->labels = new DefaultFieldLabels();
	}

	/**
	 * Return default checkout-field sections.
	 *
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public function fields(): array {
		return array(
			'billing'  => $this->billing_fields(),
			'shipping' => $this->shipping_fields(),
			'order'    => array(
				'order_comments' => array(
					'label'    => $this->labels->label( 'order_comments' ),
					'required' => false,
				),
			),
		);
	}

	/**
	 * Return default billing fields.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function billing_fields(): array {
		return array(
			'billing_first_name' => array(
				'label'    => $this->labels->label( 'billing_first_name' ),
				'required' => true,
			),
			'billing_last_name'  => array(
				'label'    => $this->labels->label( 'billing_last_name' ),
				'required' => true,
			),
			'billing_company'    => array(
				'label'    => $this->labels->label( 'billing_company' ),
				'required' => false,
			),
			'billing_country'    => array(
				'label'    => $this->labels->label( 'billing_country' ),
				'required' => true,
			),
			'billing_address_1'  => array(
				'label'    => $this->labels->label( 'billing_address_1' ),
				'required' => true,
			),
			'billing_address_2'  => array(
				'label'    => $this->labels->label( 'billing_address_2' ),
				'required' => false,
			),
			'billing_city'       => array(
				'label'    => $this->labels->label( 'billing_city' ),
				'required' => true,
			),
			'billing_state'      => array(
				'label'    => $this->labels->label( 'billing_state' ),
				'required' => true,
			),
			'billing_postcode'   => array(
				'label'    => $this->labels->label( 'billing_postcode' ),
				'required' => true,
			),
			'billing_phone'      => array(
				'label'    => $this->labels->label( 'billing_phone' ),
				'required' => true,
			),
			'billing_email'      => array(
				'label'    => $this->labels->label( 'billing_email' ),
				'required' => true,
			),
		);
	}

	/**
	 * Return default shipping fields.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function shipping_fields(): array {
		return array(
			'shipping_first_name' => array(
				'label'    => $this->labels->label( 'shipping_first_name' ),
				'required' => true,
			),
			'shipping_last_name'  => array(
				'label'    => $this->labels->label( 'shipping_last_name' ),
				'required' => true,
			),
			'shipping_company'    => array(
				'label'    => $this->labels->label( 'shipping_company' ),
				'required' => false,
			),
			'shipping_country'    => array(
				'label'    => $this->labels->label( 'shipping_country' ),
				'required' => true,
			),
			'shipping_address_1'  => array(
				'label'    => $this->labels->label( 'shipping_address_1' ),
				'required' => true,
			),
			'shipping_address_2'  => array(
				'label'    => $this->labels->label( 'shipping_address_2' ),
				'required' => false,
			),
			'shipping_city'       => array(
				'label'    => $this->labels->label( 'shipping_city' ),
				'required' => true,
			),
			'shipping_state'      => array(
				'label'    => $this->labels->label( 'shipping_state' ),
				'required' => true,
			),
			'shipping_postcode'   => array(
				'label'    => $this->labels->label( 'shipping_postcode' ),
				'required' => true,
			),
		);
	}
}
