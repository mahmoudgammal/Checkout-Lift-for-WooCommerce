<?php
/**
 * Stored conditions expressed as block checkout rules.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields;

use DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldConditions\FieldConditionParser;
use DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldConditions\FieldRuleEvaluator;

/**
 * Turns a field's stored conditions into the rules WooCommerce evaluates.
 *
 * WooCommerce accepts `hidden` as JSON Schema and checks it against a document
 * object describing the cart, the checkout and the customer, on the server and
 * in the browser both. So a condition needs no evaluator of ours on the block
 * checkout; it needs a translation.
 *
 * Everything here answers the question "when is this field hidden", which is
 * the inverse of how the editor asks it. A group set to `show` is hidden when
 * its rules do *not* match; a group set to `hide` is hidden when they do.
 *
 * **A group is carried whole or not at all.** A group can mix rules that have
 * a path in the document object with rules that have none, and dropping the
 * ones that have none would change what the group means. Silently widening a
 * merchant's condition is worse than not carrying it.
 */
final class BlocksConditionRules {

	/**
	 * Address fields the customer groups expose.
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
	 * Operators with a negated counterpart, expressed as `not` of the positive.
	 */
	private const NEGATIONS = array(
		'is_not'       => 'is',
		'not_contains' => 'contains',
		'is_not_empty' => 'is_empty',
		'checked'      => 'unchecked',
		'not_in'       => 'in',
	);

	/**
	 * What PHP's `trim()` removes, which is what "empty" means on classic.
	 */
	private const TRIMMED_PATTERN = '^[ \t\n\r\x0B\x00]*$';

	/**
	 * Groups compared without regard to case.
	 *
	 * Mirrors the classic checkout: `FieldRuleEvaluator::basic_matches()`
	 * lowercases both sides for `conditions`, while `dependency_matches()`
	 * compares `field_dependencies` exactly.
	 */
	private const CASE_FOLDED_GROUPS = array( 'conditions' );

	/**
	 * Characters with a meaning in a regular expression.
	 */
	private const REGEX_SYNTAX = '^$\\.*+?()[]{}|';

	/**
	 * Classic checkout rule semantics, the reference every translation follows.
	 *
	 * @var FieldRuleEvaluator
	 */
	private FieldRuleEvaluator $classic;

	/**
	 * Create the rule translator.
	 *
	 * @param BlocksCustomFields $custom_fields Block checkout field ids.
	 */
	public function __construct( private BlocksCustomFields $custom_fields ) {
		$this->classic = new FieldRuleEvaluator();
	}

	/**
	 * Return the `hidden` rules for one field, or nothing.
	 *
	 * @param array<string, mixed> $settings Stored field settings.
	 * @param int                  $decimals Currency decimal places.
	 * @return array<string, mixed>
	 */
	public function for_field( array $settings, int $decimals = 2 ): array {
		$groups = array();

		// Both groups compare a customer-entered value despite separate editor sections.
		foreach ( array( 'field_dependencies', 'conditions' ) as $key ) {
			$rule = $this->field_group( $settings[ $key ] ?? null, $key );

			if ( array() !== $rule ) {
				$groups[] = $rule;
			}
		}

		$hidden = $this->combine( $groups );

		return apply_filters( 'scfe_checkout_block_hidden_rules', $hidden, $settings, $decimals );
	}

	/**
	 * Join every group so that any one of them can hide the field.
	 *
	 * Each group is already a schema against the document object's root, so
	 * they combine without further wrapping.
	 *
	 * @param array<int, array<string, mixed>> $groups Rule groups.
	 * @return array<string, mixed>
	 */
	private function combine( array $groups ): array {
		if ( array() === $groups ) {
			return array();
		}

		return 1 === count( $groups ) ? $groups[0] : array( 'anyOf' => $groups );
	}

	/**
	 * Express a condition on what the customer has entered.
	 *
	 * @param mixed  $group Stored group.
	 * @param string $kind  Settings key the group is stored under.
	 * @return array<string, mixed>
	 */
	private function field_group( $group, string $kind ): array {
		$rules = $this->rules_of( $group );

		if ( array() === $rules ) {
			return array();
		}

		$schemas = array();

		foreach ( $rules as $rule ) {
			$schema = $this->field_rule( is_array( $rule ) ? $rule : array(), $kind );

			if ( array() === $schema ) {
				// A rule without a document path makes its whole group unsupported.
				return array();
			}

			$schemas[] = $schema;
		}

		return $this->grouped( $schemas, $group );
	}

	/**
	 * Express one rule about an entered value, against the document's root.
	 *
	 * The classic evaluator is asked what the rule makes of an empty answer.
	 * That settles both whether the operator is allowed in this group (it
	 * answers null when not) and how an unanswered subject behaves: JSON
	 * Schema `properties` passes when a key is absent, so where the classic
	 * checkout says an empty answer does not match, the answer is required.
	 *
	 * @param array<string, mixed> $rule Stored rule.
	 * @param string               $kind Settings key the rule's group is stored under.
	 * @return array<string, mixed>
	 */
	private function field_rule( array $rule, string $kind ): array {
		$operator = (string) ( $rule['operator'] ?? '' );
		$operator = '' === $operator ? FieldConditionParser::DEFAULT_OPERATOR : $operator;
		$subject  = (string) ( $rule['field'] ?? '' );
		$value    = (string) ( $rule['value'] ?? '' );
		$path     = '' === $subject ? array() : $this->field_path( $subject );
		$leaf     = 1 === preg_match( '//u', $value ) ? $this->leaf( $operator, $value, $kind ) : null;
		$empty    = $this->classic_match( $kind, $operator, $value, '' );

		if ( array() === $path || null === $leaf || null === $empty ) {
			return array();
		}

		$schema = $this->at( $path, $leaf );

		return $empty ? $schema : $this->answered( $schema, $path );
	}

	/**
	 * What the classic checkout makes of one answer, or null when the
	 * operator is not allowed in this group there.
	 *
	 * @param string $kind     Settings key the rule's group is stored under.
	 * @param string $operator Stored operator.
	 * @param string $value    Stored value.
	 * @param string $answer   Customer's answer.
	 */
	private function classic_match( string $kind, string $operator, string $value, string $answer ): ?bool {
		$rule = array(
			'operator' => $operator,
			'value'    => $value,
		);

		return in_array( $kind, self::CASE_FOLDED_GROUPS, true )
			? $this->classic->basic_matches( $rule, $answer )
			: $this->classic->dependency_matches( $rule, $answer );
	}

	/**
	 * The schema an answer must satisfy for the rule to match, or null when
	 * the comparison cannot be written for a free-text value.
	 *
	 * `greater_than` and `less_than` are left out: the document holds every
	 * answer as a string, and JSON Schema compares only numbers by size.
	 *
	 * @param string $operator Stored operator.
	 * @param string $value    Stored value, valid UTF-8.
	 * @param string $kind     Settings key the rule's group is stored under.
	 * @return array<string, mixed>|null
	 */
	private function leaf( string $operator, string $value, string $kind ): ?array {
		if ( isset( self::NEGATIONS[ $operator ] ) ) {
			$positive = $this->leaf( self::NEGATIONS[ $operator ], $value, $kind );

			return null === $positive ? null : array( 'not' => $positive );
		}

		$literal = $this->literal( $value, $kind );

		return match ( $operator ) {
			'is' => in_array( $kind, self::CASE_FOLDED_GROUPS, true ) ? array( 'pattern' => '^' . $literal . '$' ) : array( 'const' => $value ),
			'contains' => array( 'pattern' => $literal ),
			'starts_with' => array( 'pattern' => '^' . $literal ),
			// On classic, ending with an empty value means the answer itself is empty.
			'ends_with' => array( 'pattern' => '' === $value ? '^$' : $literal . '$' ),
			'is_empty' => array( 'pattern' => self::TRIMMED_PATTERN ),
			'unchecked' => array( 'pattern' => '^0?$' ),
			'in' => array( 'enum' => array_map( 'trim', explode( ',', $value ) ) ),
			default => null,
		};
	}

	/**
	 * The stored value as a pattern body, folded the way its group compares.
	 *
	 * @param string $value Stored value, valid UTF-8.
	 * @param string $kind  Settings key the rule's group is stored under.
	 */
	private function literal( string $value, string $kind ): string {
		return in_array( $kind, self::CASE_FOLDED_GROUPS, true )
			? $this->case_folded( $value )
			: (string) preg_replace( '/[' . preg_quote( self::REGEX_SYNTAX, '/' ) . ']/u', '\\\\$0', $value );
	}

	/**
	 * Build a pattern body matching the value with ASCII letters in either case.
	 *
	 * Written for both validators that run it: Opis in PHP and ajv in the
	 * browser, which compiles with the `u` flag. That flag rejects needless
	 * escapes, so only the regex syntax characters are escaped, and no inline
	 * `(?i)` is used because JavaScript has none. Only ASCII is folded, which
	 * is what the classic checkout's `strtolower()` does.
	 *
	 * @param string $value Stored value, valid UTF-8.
	 */
	private function case_folded( string $value ): string {
		$pattern = '';

		foreach ( (array) preg_split( '//u', $value, -1, PREG_SPLIT_NO_EMPTY ) as $character ) {
			$character = (string) $character;

			if ( 1 === preg_match( '/^[A-Za-z]$/', $character ) ) {
				$pattern .= '[' . strtolower( $character ) . strtoupper( $character ) . ']';
			} elseif ( str_contains( self::REGEX_SYNTAX, $character ) ) {
				$pattern .= '\\' . $character;
			} else {
				$pattern .= $character;
			}
		}

		return $pattern;
	}

	/**
	 * Require every key along a path, so an absent answer cannot match.
	 *
	 * @param array<string, mixed> $schema Rule placed at the path.
	 * @param array<int, string>   $path   Keys from the document's root.
	 * @return array<string, mixed>
	 */
	private function answered( array $schema, array $path ): array {
		$node = &$schema;

		foreach ( $path as $key ) {
			$node['required'] = array( $key );
			$node             = &$node['properties'][ $key ];
		}

		return $schema;
	}

	/**
	 * Locate a stored field key in the document object.
	 *
	 * @param string $stored_key Stored field key.
	 * @return array<int, string> Keys from the document's root, or nothing.
	 */
	private function field_path( string $stored_key ): array {
		foreach ( array( 'billing', 'shipping' ) as $section ) {
			$prefix = $section . '_';

			if ( ! str_starts_with( $stored_key, $prefix ) ) {
				continue;
			}

			$name = substr( $stored_key, strlen( $prefix ) );

			if ( in_array( $name, self::ADDRESS_FIELDS, true ) ) {
				return array( 'customer', $section . '_address', $name );
			}

			// A custom address field sits beside the core ones under its block id,
			// where `Validation::get_field_schema_with_context()` also looks for it.
			$id = $this->custom_fields->field_id( $section, $stored_key );

			return '' === $id ? array() : array( 'customer', $section . '_address', $id );
		}

		// Order-section custom fields use WooCommerce's registered checkout id.
		$id = $this->custom_fields->field_id( 'order', $stored_key );

		return '' === $id ? array() : array( 'checkout', 'additional_fields', $id );
	}

	/**
	 * Combine a group's rules and turn its action into a hiding rule.
	 *
	 * Returns a schema against the document object's root, so that groups of
	 * every kind combine the same way afterwards.
	 *
	 * @param array<int, array<string, mixed>> $placed Rules, each against the document's root.
	 * @param mixed                            $group  Stored group.
	 * @return array<string, mixed>
	 */
	private function grouped( array $placed, $group ): array {
		$logic = is_array( $group ) ? (string) ( $group['logic'] ?? 'all' ) : 'all';

		$matches = 1 === count( $placed )
			? $placed[0]
			: array( ( 'all' === $logic ? 'allOf' : 'anyOf' ) => $placed );

		return $this->inverted( $matches, $group );
	}

	/**
	 * Turn a matching rule into a hiding rule, following the stored action.
	 *
	 * @param array<string, mixed> $matches Rule that is true when the condition matches.
	 * @param mixed                $group   Stored group.
	 * @return array<string, mixed>
	 */
	private function inverted( array $matches, $group ): array {
		$action = is_array( $group ) ? (string) ( $group['action'] ?? 'show' ) : 'show';

		// Visibility rules map to the inverse hidden expression.
		return 'hide' === $action ? $matches : array( 'not' => $matches );
	}

	/**
	 * Place a rule at a path, as a schema against the document's root.
	 *
	 * @param array<int, string>   $path Keys from the document's root.
	 * @param array<string, mixed> $rule Rule for the value at the end of the path.
	 * @return array<string, mixed>
	 */
	private function at( array $path, array $rule ): array {
		foreach ( array_reverse( $path ) as $key ) {
			$rule = array( 'properties' => array( $key => $rule ) );
		}

		return $rule;
	}

	/**
	 * Return a group's rules, or nothing if it has none.
	 *
	 * @param mixed $group Stored group.
	 * @return array<int, mixed>
	 */
	private function rules_of( $group ): array {
		if ( ! is_array( $group ) || ! is_array( $group['rules'] ?? null ) ) {
			return array();
		}

		return array_values( $group['rules'] );
	}
}
