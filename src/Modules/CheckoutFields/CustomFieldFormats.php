<?php
/**
 * Formats a custom field's answer must follow.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields;

/**
 * The one definition of what a Number, Email or URL answer may be.
 *
 * Both checkouts check against these rules: the classic checkout in PHP, and
 * the block checkout by handing the same pattern to WooCommerce, which runs
 * it through Opis JSON Schema on the server and ajv in the browser. Each
 * pattern is therefore written for both engines: no inline flags, and no
 * escape that JavaScript's `u` flag would reject.
 *
 * - number: a whole number, optionally negative (owner decision, 2026-11-29);
 * - email: the HTML email grammar browsers apply to `type="email"`;
 * - url: an `http://` or `https://` address with a host.
 */
final class CustomFieldFormats {

	/**
	 * Anchored patterns by editor field type.
	 */
	private const PATTERNS = array(
		'number' => '^-?[0-9]+$',
		'email'  => "^[a-zA-Z0-9.!#$%&'*+/=?^_`{|}~-]+@[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(?:\\.[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*$",
		'url'    => '^[hH][tT][tT][pP][sS]?://[^\s/?#]+[^\s]*$',
	);

	/**
	 * Return the pattern an answer of this type must match, if any.
	 *
	 * @param string $type Editor field type.
	 */
	public function pattern( string $type ): ?string {
		return self::PATTERNS[ $type ] ?? null;
	}

	/**
	 * Whether a non-empty answer follows its type's format.
	 *
	 * Compiled exactly as Opis compiles a JSON Schema pattern
	 * (`Helper::patternToRegex()`), so the classic checkout and the block
	 * checkout's server agree on every value.
	 *
	 * @param string $type   Editor field type.
	 * @param string $answer Customer's answer.
	 */
	public function accepts( string $type, string $answer ): bool {
		$pattern = $this->pattern( $type );

		return null === $pattern || 1 === preg_match( "\x07" . $pattern . "\x07uD", $answer );
	}
}
