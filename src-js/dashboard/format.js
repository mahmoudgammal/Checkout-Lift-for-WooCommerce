/**
 * Shared formatting helpers.
 *
 * @package SimpleCheckoutFieldsEditor
 */

// Below this, an amount in a currency of small units keeps its decimals.
const SMALL_AMOUNT = 100;

/**
 * Decimals shown for an amount: none, except for a small amount in a
 * currency with more than two decimals (1.084 KWD would otherwise read 1).
 *
 * @param {number} value    Amount.
 * @param {string} currency ISO currency code.
 * @return {number} Decimals.
 */
function shownDecimals( value, currency ) {
	if ( Math.abs( value ) >= SMALL_AMOUNT ) {
		return 0;
	}

	const decimals = new Intl.NumberFormat( undefined, { style: 'currency', currency } ).resolvedOptions().maximumFractionDigits;

	return decimals > 2 ? decimals : 0;
}

/**
 * Format an amount for display, with thousands separators and no decimals.
 * Exports keep the exact amount.
 *
 * Uses the browser's locale rather than a hardcoded pattern, so a store
 * reading this in Arabic or German sees its own conventions. Falls back to a
 * plain join when the currency code is one Intl does not recognise.
 *
 * @param {number|string} amount   Amount.
 * @param {string}        currency ISO currency code.
 * @return {string} Formatted amount.
 */
export function formatAmount( amount, currency ) {
	const value = Number( amount ) || 0;

	try {
		const decimals = shownDecimals( value, currency );

		return new Intl.NumberFormat( undefined, {
			style: 'currency',
			currency,
			minimumFractionDigits: decimals,
			maximumFractionDigits: decimals,
		} ).format( value );
	} catch ( e ) {
		return `${ Math.round( value ) } ${ currency || '' }`.trim();
	}
}

/**
 * Format a stored UTC timestamp as a readable local date and time.
 *
 * @param {string} utc MySQL datetime in UTC.
 * @return {string} Formatted timestamp.
 */
export function formatDate( utc ) {
	if ( ! utc ) {
		return '';
	}

	// Stored values are UTC but carry no zone marker, so one is added before
	// parsing. Without it the browser reads them as local time and every
	// timestamp is wrong by the viewer's offset.
	const parsed = new Date( `${ utc.replace( ' ', 'T' ) }Z` );

	if ( Number.isNaN( parsed.getTime() ) ) {
		return utc;
	}

	return parsed.toLocaleString();
}
