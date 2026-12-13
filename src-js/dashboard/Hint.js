/**
 * A small "?" that holds a longer explanation, shown on hover or focus.
 *
 * @package SimpleCheckoutFieldsEditor
 */

/**
 * The hint.
 *
 * @param {Object} props      Props.
 * @param {string} props.text Explanation.
 * @return {JSX.Element} Hint.
 */
export default function Hint( { text } ) {
	return <span className="scfe-hint" tabIndex="0" role="img" aria-label={ text } data-tip={ text }>?</span>;
}
