<?php
/**
 * Checkout assets owned by the Phone module.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\Phone;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks;

/**
 * Loads the phone widget only on checkout requests.
 *
 * The two checkouts need different scripts. The classic one decorates
 * `#billing_phone` inside `form.checkout` and uses jQuery, which that page
 * already loads. The Checkout block renders its inputs with React, so its
 * script adds its own input beside the block's and needs neither jQuery nor
 * the classic form.
 */
final class PhoneAssets {

	/**
	 * Create the checkout asset adapter.
	 *
	 * Five parameters, over the four-argument ceiling (clean-code-guard rule 3):
	 * the URL and version are the plugin's two asset coordinates, passed
	 * separately everywhere in this plugin.
	 *
	 * @param CountryResolver    $country_resolver Initial-country resolver.
	 * @param PhoneFieldSettings $field_settings   Current phone field settings.
	 * @param CheckoutBlocks     $blocks           Which checkout is configured.
	 * @param string             $plugin_url       Absolute plugin asset URL.
	 * @param string             $plugin_version   First-party asset version.
	 */
	public function __construct(
		private CountryResolver $country_resolver,
		private PhoneFieldSettings $field_settings,
		private CheckoutBlocks $blocks,
		private string $plugin_url,
		private string $plugin_version
	) {
	}

	/**
	 * Register the asset boundary.
	 */
	public function register_hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueue Phone module assets on the checkout the store runs.
	 */
	public function enqueue(): void {
		if ( ! is_checkout() || ! $this->field_settings->is_enabled() ) {
			return;
		}

		if ( ! $this->blocks->in_use() ) {
			$this->enqueue_library();
			$this->enqueue_classic_assets();
			$this->localize_script( 'scfe-phone' );

			return;
		}

		// The block's order-received and pay pages have no address form.
		if ( is_order_received_page() || is_checkout_pay_page() ) {
			return;
		}

		$this->enqueue_library();
		$this->enqueue_block_assets();
		$this->localize_script( 'scfe-phone-block' );
	}

	/**
	 * Enqueue the bundled phone input library.
	 */
	private function enqueue_library(): void {
		wp_enqueue_style(
			'intl-tel-input',
			$this->plugin_url . 'assets/lib/intl-tel-input/intlTelInput.min.css',
			array(),
			'29.2.3'
		);
		wp_enqueue_script(
			'intl-tel-input',
			$this->plugin_url . 'assets/lib/intl-tel-input/intlTelInput.min.js',
			array(),
			'29.2.3',
			true
		);
	}

	/**
	 * Enqueue the classic checkout's phone script and styles.
	 */
	private function enqueue_classic_assets(): void {
		wp_enqueue_style(
			'scfe-phone',
			$this->plugin_url . 'assets/css/phone-field.css',
			array( 'intl-tel-input' ),
			$this->plugin_version
		);
		wp_enqueue_script(
			'scfe-phone',
			$this->plugin_url . 'assets/js/modules/phone.js',
			array( 'jquery', 'intl-tel-input' ),
			$this->plugin_version,
			true
		);
	}

	/**
	 * Enqueue the Checkout block's phone script and styles.
	 */
	private function enqueue_block_assets(): void {
		wp_enqueue_style(
			'scfe-phone-block',
			$this->plugin_url . 'assets/css/phone-block.css',
			array( 'intl-tel-input' ),
			$this->plugin_version
		);
		wp_enqueue_script(
			'scfe-phone-block',
			$this->plugin_url . 'assets/js/modules/phone-block.js',
			array( 'intl-tel-input', 'wp-data' ),
			$this->plugin_version,
			true
		);
	}

	/**
	 * Expose runtime configuration to the checkout's phone script.
	 *
	 * @param string $handle Script handle to attach the configuration to.
	 */
	private function localize_script( string $handle ): void {
		wp_localize_script(
			$handle,
			'scfePhone',
			array(
				'initialCountry' => $this->country_resolver->country_code(),
				'errors'         => array(
					'invalid'     => __( 'Invalid phone number', 'checkout-lift-for-woocommerce' ),
					'invalidCode' => __( 'Invalid country code', 'checkout-lift-for-woocommerce' ),
					'tooShort'    => __( 'Phone number is too short', 'checkout-lift-for-woocommerce' ),
					'tooLong'     => __( 'Phone number is too long', 'checkout-lift-for-woocommerce' ),
					'notNumber'   => __( 'Invalid phone number', 'checkout-lift-for-woocommerce' ),
				),
			)
		);
	}
}
