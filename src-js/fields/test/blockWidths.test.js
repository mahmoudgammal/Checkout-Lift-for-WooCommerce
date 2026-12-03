/**
 * Address field widths on a store that uses the Checkout block.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { asBlockShows, counterpartKey, sharedWidths, withBlockWidth } from '../blockWidths';

const widths = ( fields ) => fields.map( ( field ) => field.width );

/**
 * Editor data shaped like the owner's store: city and postcode hidden.
 *
 * @param {Object} overrides Top-level overrides, such as `disable_shipping`.
 * @return {Object} Editor data.
 */
const store = ( overrides = {} ) => ( {
	disable_shipping: false,
	sections: [
		{
			key: 'billing',
			fields: [
				{ key: 'billing_first_name', width: 50, enabled: true },
				{ key: 'billing_last_name', width: 50, enabled: true },
				{ key: 'billing_city', width: 50, enabled: false },
				{ key: 'billing_state', width: 50, enabled: true },
				{ key: 'billing_postcode', width: 50, enabled: false },
				{ key: 'billing_phone', width: 50, enabled: true },
				{ key: 'billing_custom_note', width: 100, enabled: true, custom: true },
			],
		},
		{
			key: 'shipping',
			fields: [
				{ key: 'shipping_first_name', width: 50, enabled: true },
				{ key: 'shipping_state', width: 50, enabled: true },
				{ key: 'shipping_custom_note', width: 100, enabled: true, custom: true },
			],
		},
		{ key: 'order', fields: [ { key: 'order_comments', width: 100, enabled: true } ] },
	],
	...overrides,
} );

const widthOf = ( sections, key ) => sections.flatMap( ( section ) => section.fields ).find( ( field ) => field.key === key ).width;

describe( 'counterpartKey', () => {
	it( 'names the same field in the other address section', () => {
		expect( counterpartKey( 'billing_city' ) ).toBe( 'shipping_city' );
		expect( counterpartKey( 'shipping_first_name' ) ).toBe( 'billing_first_name' );
		expect( counterpartKey( 'order_comments' ) ).toBe( '' );
	} );
} );

describe( 'sharedWidths', () => {
	it( 'gives both sections the wider width, as the shared block form shows it', () => {
		const shared = sharedWidths(
			[ { key: 'billing_first_name', width: 100 }, { key: 'billing_phone', width: 50 } ],
			[ { key: 'shipping_first_name', width: 50 } ]
		);

		expect( widths( shared.billing ) ).toEqual( [ 100, 50 ] );
		expect( widths( shared.shipping ) ).toEqual( [ 100 ] );
	} );

	it( 'leaves custom fields alone', () => {
		const shared = sharedWidths(
			[ { key: 'billing_note', width: 100, custom: true } ],
			[ { key: 'shipping_note', width: 50, custom: true } ]
		);

		expect( widths( shared.shipping ) ).toEqual( [ 50 ] );
	} );
} );

describe( 'asBlockShows', () => {
	it( 'keeps every half-width field at 50% when its usual neighbour is hidden', () => {
		// The 1.2.1 editor showed state and phone at 100% here, although the
		// block puts the two side by side once city and postcode are hidden.
		const shown = asBlockShows( store() );

		expect( widthOf( shown.sections, 'billing_state' ) ).toBe( 50 );
		expect( widthOf( shown.sections, 'billing_phone' ) ).toBe( 50 );
		expect( widthOf( shown.sections, 'billing_last_name' ) ).toBe( 50 );
	} );

	it( 'shows the wider of the two sections in both', () => {
		const data = store();
		data.sections[ 1 ].fields[ 0 ].width = 100;

		expect( widthOf( asBlockShows( data ).sections, 'billing_first_name' ) ).toBe( 100 );
	} );

	it( 'shares nothing when the shipping address is switched off', () => {
		const data = store( { disable_shipping: true } );
		data.sections[ 1 ].fields[ 0 ].width = 100;

		expect( asBlockShows( data ) ).toBe( data );
	} );
} );

describe( 'withBlockWidth', () => {
	it( 'keeps the number typed and changes no other field of the section', () => {
		// The 1.2.1 editor turned last name to 100% with first name, and
		// bounced a typed 50 back to 100.
		const sections = withBlockWidth( store(), 'billing_first_name', 100 );

		expect( widthOf( sections, 'billing_first_name' ) ).toBe( 100 );
		expect( widthOf( sections, 'billing_last_name' ) ).toBe( 50 );
		expect( widthOf( sections, 'billing_state' ) ).toBe( 50 );
		expect( widthOf( sections, 'billing_phone' ) ).toBe( 50 );
	} );

	it( 'lets a field go back to 50% whatever the fields around it hold', () => {
		const data = store();
		data.sections[ 0 ].fields[ 3 ].width = 100;
		data.sections[ 0 ].fields[ 5 ].width = 100;

		const sections = withBlockWidth( data, 'billing_phone', 50 );

		expect( widthOf( sections, 'billing_phone' ) ).toBe( 50 );
		expect( widthOf( sections, 'billing_state' ) ).toBe( 100 );
	} );

	it( 'applies the width to the same field in the other section, which the block shares', () => {
		const sections = withBlockWidth( store(), 'shipping_state', 70 );

		expect( widthOf( sections, 'billing_state' ) ).toBe( 70 );
		expect( widthOf( sections, 'shipping_state' ) ).toBe( 70 );
	} );

	it( 'changes only the field itself when the shipping address is switched off', () => {
		const sections = withBlockWidth( store( { disable_shipping: true } ), 'billing_first_name', 100 );

		expect( widthOf( sections, 'billing_first_name' ) ).toBe( 100 );
		expect( widthOf( sections, 'shipping_first_name' ) ).toBe( 50 );
	} );

	it( 'treats a custom field as its own field in each section', () => {
		const sections = withBlockWidth( store(), 'billing_custom_note', 40 );

		expect( widthOf( sections, 'billing_custom_note' ) ).toBe( 40 );
		expect( widthOf( sections, 'shipping_custom_note' ) ).toBe( 100 );
	} );
} );
