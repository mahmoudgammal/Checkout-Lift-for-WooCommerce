/**
 * Address field widths on a store that uses the Checkout block.
 *
 * The block draws one address form from the billing and shipping settings
 * together, and the wider of the two widths wins there. So on a block store
 * the editor shows that shared width in both sections and applies a change
 * to both. With the shipping address switched off, billing alone decides and
 * nothing is shared.
 *
 * A width is never changed for the merchant beyond that: the number typed is
 * the number kept. How the block arranges rows (a half-width field with
 * nothing beside it fills its row) is explained next to the control instead
 * of being guessed here, because it depends on the order, on which fields
 * are shown, and on the customer's country.
 *
 * @package SimpleCheckoutFieldsEditor
 */

const ADDRESS_SECTIONS = [ 'billing', 'shipping' ];

/**
 * The same field in the other address section.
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
 * Editor data with address widths as the block shows them.
 *
 * @param {Object} data Editor data: `sections` and `disable_shipping`.
 * @return {Object} The data, with shared widths unless the shipping address is off.
 */
export function asBlockShows( data ) {
	if ( data.disable_shipping ) {
		return data;
	}

	const fieldsOf = ( key ) => data.sections.find( ( section ) => section.key === key )?.fields ?? [];
	const shared = sharedWidths( fieldsOf( 'billing' ), fieldsOf( 'shipping' ) );

	return {
		...data,
		sections: data.sections.map( ( section ) =>
			ADDRESS_SECTIONS.includes( section.key ) ? { ...section, fields: shared[ section.key ] } : section
		),
	};
}

/**
 * Apply a width to a field and, unless the shipping address is off, to the
 * same field in the other address section. No other field is touched.
 *
 * @param {Object} data  Editor data: `sections` and `disable_shipping`.
 * @param {string} key   Changed field.
 * @param {number} width New width.
 * @return {Array<Object>} Sections with the width applied.
 */
export function withBlockWidth( data, key, width ) {
	const changed = data.sections.flatMap( ( section ) => section.fields ).find( ( field ) => field.key === key );
	// A custom field is its own field in each section; only built-in fields are shared.
	const counterpart = data.disable_shipping || ! changed || changed.custom ? '' : counterpartKey( key );

	return data.sections.map( ( section ) =>
		ADDRESS_SECTIONS.includes( section.key )
			? {
					...section,
					fields: section.fields.map( ( field ) =>
						field.key === key || ( field.key === counterpart && ! field.custom ) ? { ...field, width } : field
					),
			  }
			: section
	);
}
