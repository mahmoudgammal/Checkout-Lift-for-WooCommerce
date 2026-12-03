<?php
/**
 * Server-side international phone format validation.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\Phone;

/**
 * Enforces the E.164 container format produced by the checkout widget.
 */
final class InternationalPhoneValidator {

	/**
	 * Check the leading plus, non-zero country code, digits, and 15-digit ceiling.
	 *
	 * @param string $phone_number Submitted phone number.
	 */
	public function is_valid( string $phone_number ): bool {
		return 1 === preg_match( '/^\+[1-9][0-9]{1,14}$/D', $phone_number );
	}

	/**
	 * Check that a number could be a phone number at all.
	 *
	 * For orders that do not pass through the widget, such as an express
	 * payment button's: an international number must be a correct one, and a
	 * number without a country code must be 6 to 15 digits once the usual
	 * separators are set aside. Which country a national number belongs to
	 * cannot be told here, so its length per country is left to the widget.
	 *
	 * @param string $phone_number Submitted phone number.
	 */
	public function is_plausible( string $phone_number ): bool {
		$digits = (string) preg_replace( '/[\s().-]/', '', $phone_number );

		if ( str_starts_with( $digits, '+' ) ) {
			return $this->is_valid( $digits );
		}

		return 1 === preg_match( '/^[0-9]{6,15}$/D', $digits );
	}
}
