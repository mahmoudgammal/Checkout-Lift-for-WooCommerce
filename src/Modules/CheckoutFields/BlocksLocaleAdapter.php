<?php
/**
 * Block checkout field hooks.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository;

/**
 * Applies stored field settings to the WooCommerce Checkout block.
 *
 * The block checkout never calls `woocommerce_checkout_fields`. What it does
 * read, for core address fields, is the country locale, and so does the Store
 * API when it validates the finished order. Hiding, requiring, renaming and
 * reordering all travel that way.
 *
 * Two things about the locale shape drive everything below, and both were
 * measured rather than assumed:
 *
 * The locale is keyed by country and by nothing else. It has no notion of a
 * billing address or a shipping address, and WooCommerce validates both
 * against the same array. **A field cannot be configured differently per
 * section here.** Where the two sections disagree this class chooses the
 * cautious answer rather than picking a winner: a field is hidden only when
 * every section that has it hides it, and required when any section requires
 * it. Neither choice can remove a field a merchant still wanted or drop
 * validation they still had. When the merchant has switched the shipping
 * address off, its settings no longer describe anything the shopper fills
 * in, so only the billing settings count.
 *
 * `OrderController::validate_address_fields()` iterates the `default` entry
 * and merges each country entry over it, so a setting written only into a
 * country is never validated. Everything therefore goes into `default`, and
 * also into every country: a country's stock entry would otherwise win over
 * ours, and the browser, which never reads `default`, would otherwise show
 * WooCommerce's own core fields to a country that has no entry.
 *
 * The two halves need two different filters. The `default` entry cannot be
 * written through `woocommerce_get_country_locale`, because WooCommerce
 * assigns it *after* that filter has run:
 *
 *     $this->locale['default'] = apply_filters(
 *         'woocommerce_get_country_locale_default',
 *         $this->get_default_address_fields()
 *     );
 *
 * Anything written into `default` from the first filter is thrown away a few
 * lines later, silently. That is why the default is written through
 * `woocommerce_get_country_locale_default` and the countries through
 * `woocommerce_get_country_locale`.
 */
final class BlocksLocaleAdapter {

	/**
	 * Section prefixes that map onto the shared address locale.
	 *
	 * Stored keys carry their section, `billing_city`. Locale keys do not.
	 */
	private const SECTION_PREFIXES = array( 'billing_', 'shipping_' );

	/**
	 * Fields the address locale governs.
	 *
	 * Written out rather than read from WooCommerce, for two reasons. This
	 * runs inside `woocommerce_get_country_locale`, and asking WooCommerce for
	 * its address fields from in there invites a loop. And the list is not a
	 * setting: it is the fixed shape of a WooCommerce address.
	 *
	 * The contact email is absent on purpose. It is not an address field, and
	 * the locale has no say over it.
	 */
	private const ADDRESS_FIELDS = array(
		'first_name',
		'last_name',
		'company',
		'country',
		'address_1',
		'address_2',
		'city',
		'state',
		'postcode',
		'phone',
	);

	/**
	 * Create the block checkout adapter.
	 *
	 * @param CheckoutFieldsRepository $checkout_fields Stored field settings.
	 * @param CheckoutBlocks           $blocks          Which checkout is configured.
	 * @param ShippingAddressSettings  $shipping        Whether the shipping address is switched off.
	 */
	public function __construct(
		private CheckoutFieldsRepository $checkout_fields,
		private CheckoutBlocks $blocks,
		private ShippingAddressSettings $shipping
	) {
	}

	/**
	 * Register block checkout hooks.
	 *
	 * The filter is always added and asks which checkout it is on when it
	 * runs. Deciding at registration would mean asking WooCommerce which
	 * checkout page is configured while modules are still booting, which is
	 * both earlier than the answer is reliable and a dependency on load order
	 * that nothing here needs.
	 */
	public function register_hooks(): void {
		// Run after WooCommerce and merchant filters so this adjusts their final locale data.
		add_filter( 'woocommerce_get_country_locale', array( $this, 'filter_locale' ), 1000 );
		add_filter( 'woocommerce_get_country_locale_default', array( $this, 'filter_default_locale' ), 1000 );
		add_filter( 'pre_option_woocommerce_ship_to_destination', array( $this, 'filter_ship_to_destination' ) );
	}

	/**
	 * Have the block draw one address form when the shipping address is off.
	 *
	 * The Checkout block chooses between two address forms and a single
	 * "Billing and shipping address" form by reading this WooCommerce option
	 * (`forcedBillingAddress` in WooCommerce's `BlockTypes/Checkout.php`), and
	 * the Store API ships to the billing address on the same answer. The
	 * classic checkout gets the plugin's setting through
	 * `woocommerce_cart_needs_shipping_address` instead.
	 *
	 * The stored option is not changed. Admin screens and WooCommerce's own
	 * REST API read its real value, so WooCommerce's shipping settings show
	 * and save what the merchant chose there.
	 *
	 * @param mixed $pre Value that short-circuits the option read; false reads the stored option.
	 * @return mixed
	 */
	public function filter_ship_to_destination( $pre ) {
		if ( ! $this->serves_shopper() || ! $this->shipping->is_disabled() || ! $this->blocks->in_use() ) {
			return $pre;
		}

		return 'billing_only';
	}

	/**
	 * Whether this request draws or submits a shopper's checkout.
	 *
	 * A page view, an admin-ajax call and the Store API do. An admin screen
	 * and any other REST request, such as WooCommerce's settings API, do not.
	 */
	private function serves_shopper(): bool {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return false;
		}

		$woocommerce = function_exists( 'WC' ) ? WC() : null;

		if ( ! is_object( $woocommerce ) || ! method_exists( $woocommerce, 'is_rest_api_request' ) || ! $woocommerce->is_rest_api_request() ) {
			return true;
		}

		return method_exists( $woocommerce, 'is_store_api_request' ) && $woocommerce->is_store_api_request();
	}

	/**
	 * Apply stored settings to the locale every country falls back to.
	 *
	 * @param array<string, array<string, mixed>> $fields Default address fields.
	 * @return array<string, array<string, mixed>>
	 */
	public function filter_default_locale( array $fields ): array {
		return $this->blocks->in_use() ? $this->apply_to_default( $fields ) : $fields;
	}

	/**
	 * Write the decisions into the entry every country falls back to.
	 *
	 * @param array<string, array<string, mixed>> $fields Default address fields.
	 * @return array<string, array<string, mixed>>
	 */
	public function apply_to_default( array $fields ): array {
		foreach ( $this->address_decisions() as $field_key => $decision ) {
			$fields[ $field_key ] = array_merge( $fields[ $field_key ] ?? array(), $decision );
		}

		return $fields;
	}

	/**
	 * Apply stored settings to the country locale.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $locale Country locale.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public function filter_locale( array $locale ): array {
		// Classic checkout uses separate filters that preserve per-section settings.
		if ( ! $this->blocks->in_use() ) {
			return $locale;
		}

		// get_countries() builds from its own list and never reads the locale, so this cannot loop.
		return $this->apply_to_countries( $locale, array_keys( WC()->countries->get_countries() ) );
	}

	/**
	 * Write the decisions into every country entry, existing or not.
	 *
	 * The block checkout never reads `default`. A country without an entry
	 * falls back to WooCommerce's own core fields in the browser, while the
	 * Store API validates it against `default`. Skipping such a country left
	 * the two disagreeing, so a field could be required by the server and
	 * absent from the page, and no order could be placed.
	 *
	 * The `default` entry is deliberately not touched here. WooCommerce
	 * assigns it after this filter has run, so anything written into it is
	 * discarded without a word.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $locale        Country locale.
	 * @param array<int, string>                                 $country_codes Every country the store knows.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public function apply_to_countries( array $locale, array $country_codes ): array {
		$decisions = $this->address_decisions();

		if ( array() === $decisions ) {
			return $locale;
		}

		$countries = array_diff( array_unique( array_merge( array_keys( $locale ), $country_codes ) ), array( 'default' ) );

		foreach ( $countries as $country ) {
			foreach ( $decisions as $field_key => $decision ) {
				$locale[ $country ][ $field_key ] = array_merge( $locale[ $country ][ $field_key ] ?? array(), $decision );
			}
		}

		return $locale;
	}

	/**
	 * Return the decisions that belong to an address field.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function address_decisions(): array {
		$decisions = array();
		$stored    = $this->checkout_fields->display_fields();

		if ( $this->shipping->is_disabled() ) {
			unset( $stored['shipping'] );
		}

		foreach ( $this->decisions( $stored ) as $field_key => $decision ) {
			if ( in_array( $field_key, self::ADDRESS_FIELDS, true ) ) {
				$decisions[ $field_key ] = $decision;
			}
		}

		return $decisions;
	}

	/**
	 * Reduce the stored sections to one decision per locale field.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $stored Stored settings.
	 * @return array<string, array<string, mixed>>
	 */
	public function decisions( array $stored ): array {
		/**
		 * Gathered per locale key before being reduced.
		 *
		 * @var array<string, array<int, array<string, mixed>>> $collected
		 */
		$collected = array();
		$order     = array();

		foreach ( $stored as $section => $fields ) {
			if ( ! is_array( $fields ) ) {
				continue;
			}

			$position = 0;

			foreach ( $fields as $stored_key => $settings ) {
				$field_key = $this->locale_key( (string) $stored_key );

				if ( '' === $field_key || ! is_array( $settings ) || ! empty( $settings['custom'] ) ) {
					// Custom fields cannot be expressed through address locale data.
					continue;
				}

				$position += 10;

				$collected[ $field_key ][] = $settings;

				// Billing wins shared-field order because the editor presents it first.
				if ( ! isset( $order[ $field_key ] ) || 'billing' === $section ) {
					$order[ $field_key ] = $position;
				}
			}
		}

		$decisions = array();

		foreach ( $collected as $field_key => $entries ) {
			$decisions[ $field_key ] = $this->reduce( $entries, $order[ $field_key ] ?? 10 );
		}

		return $decisions;
	}

	/**
	 * Reduce one field's settings across every section that has it.
	 *
	 * @param array<int, array<string, mixed>> $entries  Settings per section.
	 * @param int                              $priority Position to render at.
	 * @return array<string, mixed>
	 */
	private function reduce( array $entries, int $priority ): array {
		$hidden   = true;
		$required = false;
		$label    = '';

		foreach ( $entries as $settings ) {
			$enabled = ! isset( $settings['enabled'] ) || (bool) $settings['enabled'];

			if ( $enabled ) {
				$hidden = false;
			}

			// Disabled required fields must not block checkout.
			if ( $enabled && ! empty( $settings['required'] ) ) {
				$required = true;
			}

			if ( '' === $label && isset( $settings['label'] ) && is_string( $settings['label'] ) && '' !== $settings['label'] ) {
				$label = $settings['label'];
			}
		}

		$decision = array(
			'hidden'   => $hidden,
			'required' => $required && ! $hidden,
			'priority' => $priority,
		);

		if ( '' !== $label ) {
			$decision['label'] = $label;
		}

		return $decision;
	}

	/**
	 * Strip the section from a stored field key.
	 *
	 * @param string $stored_key Stored field key.
	 * @return string Locale key, or an empty string when there is no section.
	 */
	private function locale_key( string $stored_key ): string {
		foreach ( self::SECTION_PREFIXES as $prefix ) {
			if ( str_starts_with( $stored_key, $prefix ) ) {
				return substr( $stored_key, strlen( $prefix ) );
			}
		}

		return '';
	}
}
