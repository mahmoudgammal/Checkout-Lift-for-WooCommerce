<?php
/**
 * One checkout friction event.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

/**
 * What happened in a checkout attempt, to which field or method, and why.
 *
 * It never carries what the shopper typed: the subject is a field key or a
 * method id, and the reason is one of four failure categories or, for an
 * address check, the rule's name. Opening checkout,
 * placing the order and abandoning it are read from the attempt itself, so
 * they are not events.
 */
final class CheckoutEvent {

	public const VALIDATION_FAILED = 'validation_failed';

	public const SHIPPING_CHOSEN = 'shipping_chosen';

	public const PAYMENT_CHOSEN = 'payment_chosen';

	public const PLACE_PRESSED = 'place_pressed';

	/**
	 * The order bump was drawn for the shopper; the subject is the bump's id.
	 */
	public const BUMP_SHOWN = 'bump_shown';

	/**
	 * The shopper's yes put the order bump in the cart; the subject is the bump's id.
	 */
	public const BUMP_ACCEPTED = 'bump_accepted';

	/**
	 * The shopper went back into a field they had left filled in; the subject
	 * is the field's key. What the field held is never part of the event.
	 */
	public const FIELD_RETURNED = 'field_returned';

	/**
	 * An address check of Checkout Lift Pro found a problem in address line 1;
	 * the subject is the field's key and the reason names the rule. What the
	 * field held is never part of the event.
	 */
	public const ADDRESS_RULE = 'address_rule';

	/**
	 * Events an attempt keeps at most once per subject and reason.
	 */
	public const ONCE = array( self::BUMP_SHOWN, self::BUMP_ACCEPTED, self::ADDRESS_RULE );

	/**
	 * The text in address line 1 is not an address: no letters, one character repeated, or a word the merchant refuses.
	 */
	public const RULE_JUNK = 'junk';

	/**
	 * Address line 1 holds a phone number.
	 */
	public const RULE_PHONE = 'phone';

	public const ADDRESS_RULES = array( self::RULE_JUNK, self::RULE_PHONE );

	public const ADDRESS_FIELDS = array( 'billing_address_1', 'shipping_address_1' );

	public const REASON_REQUIRED = 'required';

	public const REASON_INVALID = 'invalid';

	public const REASON_REFUSED = 'refused';

	public const REASON_OTHER = 'other';

	private const REASONS = array( self::REASON_REQUIRED, self::REASON_INVALID, self::REASON_REFUSED, self::REASON_OTHER );

	/**
	 * Subject of a failure that names no known field.
	 */
	public const SUBJECT_OTHER = 'other';

	/**
	 * Field keys and method ids: letters, digits and `_ - : / .`, as in
	 * `billing_email`, `flat_rate:1` or `scfe/gift-note`; 64 characters fit
	 * the column. `\z`, not `$`, which would also accept a trailing newline.
	 */
	private const SUBJECT_PATTERN = '#^[A-Za-z0-9_\-:/.]{1,64}\z#';

	/**
	 * Create an event from values its named constructors have checked.
	 *
	 * @param string $event   Event name.
	 * @param string $subject Field key or method id, or empty.
	 * @param string $reason  Failure reason, or empty.
	 */
	private function __construct(
		private string $event,
		private string $subject,
		private string $reason
	) {
	}

	/**
	 * A field failed validation when the order was submitted.
	 *
	 * @param string $field_key Field key, or a group such as `billing_address`.
	 * @param string $reason    One of the `REASON_*` constants.
	 * @return self|null Null when the key or reason is not acceptable.
	 */
	public static function validation_failed( string $field_key, string $reason ): ?self {
		return self::is_subject( $field_key ) && in_array( $reason, self::REASONS, true )
			? new self( self::VALIDATION_FAILED, $field_key, $reason )
			: null;
	}

	/**
	 * The shopper chose a shipping rate.
	 *
	 * @param string $rate_id Rate id, such as `flat_rate:1`.
	 * @return self|null Null when the id is not acceptable.
	 */
	public static function shipping_chosen( string $rate_id ): ?self {
		return self::is_subject( $rate_id ) ? new self( self::SHIPPING_CHOSEN, $rate_id, '' ) : null;
	}

	/**
	 * The shopper chose a payment method.
	 *
	 * @param string $method_id Gateway id, such as `cod`.
	 * @return self|null Null when the id is not acceptable.
	 */
	public static function payment_chosen( string $method_id ): ?self {
		return self::is_subject( $method_id ) ? new self( self::PAYMENT_CHOSEN, $method_id, '' ) : null;
	}

	/**
	 * The order bump was drawn for the shopper.
	 *
	 * @param string $bump_id Bump id.
	 */
	public static function bump_shown( string $bump_id ): ?self {
		return self::is_subject( $bump_id ) ? new self( self::BUMP_SHOWN, $bump_id, '' ) : null;
	}

	/**
	 * The shopper's yes put the order bump in the cart.
	 *
	 * @param string $bump_id Bump id.
	 */
	public static function bump_accepted( string $bump_id ): ?self {
		return self::is_subject( $bump_id ) ? new self( self::BUMP_ACCEPTED, $bump_id, '' ) : null;
	}

	/**
	 * The shopper went back into a field they had left filled in.
	 *
	 * @param string $field_key Field key.
	 * @return self|null Null when the key is not acceptable.
	 */
	public static function field_returned( string $field_key ): ?self {
		return self::is_subject( $field_key ) ? new self( self::FIELD_RETURNED, $field_key, '' ) : null;
	}

	/**
	 * An address check found a problem in address line 1.
	 *
	 * @param string $field_key `billing_address_1` or `shipping_address_1`.
	 * @param string $rule      One of the `RULE_*` constants.
	 * @return self|null Null for any other field or rule.
	 */
	public static function address_rule( string $field_key, string $rule ): ?self {
		return in_array( $field_key, self::ADDRESS_FIELDS, true ) && in_array( $rule, self::ADDRESS_RULES, true )
			? new self( self::ADDRESS_RULE, $field_key, $rule )
			: null;
	}

	/**
	 * The shopper pressed Place order.
	 */
	public static function place_pressed(): self {
		return new self( self::PLACE_PRESSED, '', '' );
	}

	/**
	 * Event name.
	 */
	public function event(): string {
		return $this->event;
	}

	/**
	 * Field key or method id, or empty.
	 */
	public function subject(): string {
		return $this->subject;
	}

	/**
	 * Failure reason, or empty.
	 */
	public function reason(): string {
		return $this->reason;
	}

	/**
	 * Whether a value can be stored as a subject.
	 *
	 * @param string $subject Candidate subject.
	 */
	private static function is_subject( string $subject ): bool {
		return 1 === preg_match( self::SUBJECT_PATTERN, $subject );
	}
}
