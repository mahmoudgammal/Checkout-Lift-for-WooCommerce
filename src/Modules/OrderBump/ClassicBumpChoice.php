<?php
/**
 * The shopper's answer to the bump on the classic checkout.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\SerializedCheckoutDataParser;

/**
 * Reads the bumps' tick boxes from the classic checkout form.
 *
 * The form is read twice: when WooCommerce refreshes the order review, so the
 * shopper sees the new total, and when the order is placed, so an order
 * placed before that refresh finished still matches the tick box. Only
 * whether the two fields are present and, for a variable product, which
 * variation and which values for the attributes it leaves open are chosen
 * are read; the product, quantity and price are decided on the server, and
 * a variation or value counts only when the store offers it.
 *
 * Each field is keyed by the bump's id. A form drawn before the store could
 * have several bumps sends plain fields; those answer Lite's `main`.
 */
final class ClassicBumpChoice {

	/**
	 * Create the reader.
	 *
	 * @param BumpOffers                   $offers Which bumps this shopper is shown.
	 * @param SerializedCheckoutDataParser $parser Reads the serialized checkout form.
	 */
	public function __construct(
		private BumpOffers $offers,
		private SerializedCheckoutDataParser $parser
	) {
	}

	/**
	 * Apply the form WooCommerce sends with an order review refresh.
	 *
	 * @param mixed $post_data Serialized checkout form.
	 */
	public function from_review( $post_data ): void {
		$form = $this->parser->parse( is_string( $post_data ) ? $post_data : '' );

		$this->apply(
			$form[ ClassicBumpField::SHOWN_FIELD ] ?? null,
			$form[ ClassicBumpField::FIELD ] ?? null,
			$form[ ClassicBumpField::VARIATION_FIELD ] ?? null,
			$form[ ClassicBumpField::VALUES_FIELD ] ?? null
		);
	}

	/**
	 * Apply the posted checkout form when the order is placed.
	 */
	public function from_order(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce verified its checkout nonce before woocommerce_before_checkout_process; every value is typed or cleaned in apply().
		$this->apply(
			isset( $_POST[ ClassicBumpField::SHOWN_FIELD ] ) ? wp_unslash( $_POST[ ClassicBumpField::SHOWN_FIELD ] ) : null,
			isset( $_POST[ ClassicBumpField::FIELD ] ) ? wp_unslash( $_POST[ ClassicBumpField::FIELD ] ) : null,
			isset( $_POST[ ClassicBumpField::VARIATION_FIELD ] ) ? wp_unslash( $_POST[ ClassicBumpField::VARIATION_FIELD ] ) : null,
			isset( $_POST[ ClassicBumpField::VALUES_FIELD ] ) ? wp_unslash( $_POST[ ClassicBumpField::VALUES_FIELD ] ) : null
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}

	/**
	 * Answer each bump whose offer was on the page; a missing tick box is a no.
	 *
	 * @param mixed $shown      Shown fields.
	 * @param mixed $ticked     Tick boxes.
	 * @param mixed $variations Chosen variations.
	 * @param mixed $values     Chosen values for open attributes.
	 */
	private function apply( $shown, $ticked, $variations, $values ): void {
		$ticked     = $this->by_bump( $ticked );
		$variations = $this->by_bump( $variations );
		$values     = $this->by_bump( $values, true );

		foreach ( array_keys( $this->by_bump( $shown ) ) as $id ) {
			$variation = $variations[ $id ] ?? 0;

			$this->offers->choose( $id, isset( $ticked[ $id ] ), is_scalar( $variation ) ? absint( $variation ) : 0, $this->values( $values[ $id ] ?? array() ) );
		}
	}

	/**
	 * A field's values by bump id. A plain value, from a form drawn before
	 * the fields were keyed, belongs to Lite's `main`.
	 *
	 * @param mixed $field     Field as sent.
	 * @param bool  $is_a_list Whether each bump's value is itself a list, so
	 *                         a list without bump keys is the plain form.
	 * @return array<string, mixed>
	 */
	private function by_bump( $field, bool $is_a_list = false ): array {
		if ( null === $field ) {
			return array();
		}

		if ( ! is_array( $field ) || ( $is_a_list && ! is_array( reset( $field ) ) ) ) {
			return array( BumpSettings::BUMP_ID => $field );
		}

		$by_bump = array();

		foreach ( $field as $id => $value ) {
			$key = is_string( $id ) ? sanitize_key( $id ) : '';

			if ( '' !== $key ) {
				$by_bump[ $key ] = $value;
			}
		}

		return $by_bump;
	}

	/**
	 * The values sent for open attributes, cleaned; anything that is not
	 * text under a text key is left out.
	 *
	 * @param mixed $sent Values as sent.
	 * @return array<string, string>
	 */
	private function values( $sent ): array {
		$values = array();

		foreach ( is_array( $sent ) ? $sent : array() as $key => $value ) {
			if ( is_string( $key ) && is_string( $value ) ) {
				$values[ $key ] = wc_clean( $value );
			}
		}

		return $values;
	}
}
