/**
 * Address field widths as the Checkout block lays them out.
 *
 * The block puts first and last name, city and state, and postcode and phone
 * side by side at half width, and a half-width field left alone in its row
 * fills the row. On a block store the editor follows that, so it shows what
 * the customer sees and a change to one field of a pair carries to the other.
 * Fields are paired by name, as in WooCommerce's own order; a reordered form
 * can pair differently on the checkout.
 *
 * @package SimpleCheckoutFieldsEditor
 */

const PARTNERS = {
	first_name: 'last_name',
	last_name: 'first_name',
	city: 'state',
	state: 'city',
	postcode: 'phone',
	phone: 'postcode',
};

const HALF = 50;
const FULL = 100;

/**
 * The key of a field's partner in the same section.
 *
 * @param {string} key Field key, such as `billing_first_name`.
 * @return {string} Partner key, or an empty string when the field has none.
 */
export function partnerKey( key ) {
	const match = /^(billing|shipping)_(.+)$/.exec( key );

	return match && PARTNERS[ match[ 2 ] ] ? `${ match[ 1 ] }_${ PARTNERS[ match[ 2 ] ] }` : '';
}

/**
 * Apply a width change and carry it to the field's partner.
 *
 * Full width takes the partner to full width, since a half-width partner
 * would be left alone and fill the row anyway. Half width brings a
 * full-width partner back to half, so the two share a row again.
 *
 * @param {Array<Object>} fields Section fields.
 * @param {string}        key    Changed field.
 * @param {number}        width  New width.
 * @return {Array<Object>} Fields with the change and its partner applied.
 */
export function withPairWidth( fields, key, width ) {
	const partner = partnerKey( key );
	const partnerField = fields.find( ( field ) => field.key === partner && ! field.custom );
	let partnerWidth = null;

	if ( partnerField && FULL === width ) {
		partnerWidth = FULL;
	} else if ( partnerField && HALF === width && FULL === partnerField.width ) {
		partnerWidth = HALF;
	}

	return fields.map( ( field ) => {
		if ( field.key === key ) {
			return { ...field, width };
		}

		return null !== partnerWidth && field.key === partner ? { ...field, width: partnerWidth } : field;
	} );
}

/**
 * The same field in the other address section.
 *
 * The block draws one address form for both sections, so a width belongs to
 * the field in both.
 *
 * @param {string} key Field key, such as `billing_city`.
 * @return {string} Counterpart key, or an empty string for a non-address field.
 */
export function counterpartKey( key ) {
	const match = /^(billing|shipping)_(.+)$/.exec( key );

	if ( ! match ) {
		return '';
	}

	return `${ 'billing' === match[ 1 ] ? 'shipping' : 'billing' }_${ match[ 2 ] }`;
}

/**
 * Give each address field the wider of its two sections' widths, as the block does.
 *
 * @param {Array<Object>} billing  Billing fields.
 * @param {Array<Object>} shipping Shipping fields.
 * @return {{billing: Array<Object>, shipping: Array<Object>}} Both sections with shared widths.
 */
export function sharedWidths( billing, shipping ) {
	const widest = ( fields, others ) =>
		fields.map( ( field ) => {
			const other = others.find( ( candidate ) => candidate.key === counterpartKey( field.key ) );

			return ! field.custom && other && ! other.custom && other.width > field.width
				? { ...field, width: other.width }
				: field;
		} );

	return { billing: widest( billing, shipping ), shipping: widest( shipping, billing ) };
}

/**
 * Show a half-width field left alone in its row at full width.
 *
 * It is alone when its partner is hidden or takes a full row.
 *
 * @param {Array<Object>} fields Section fields.
 * @return {Array<Object>} Fields as the block shows them.
 */
export function asShown( fields ) {
	return fields.map( ( field ) => {
		const partner = fields.find( ( other ) => other.key === partnerKey( field.key ) );
		const alone = partner && ( false === partner.enabled || FULL === partner.width );

		return ! field.custom && alone && HALF === field.width ? { ...field, width: FULL } : field;
	} );
}
