/**
 * Address field widths as the Checkout block lays them out.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { asShown, counterpartKey, partnerKey, sharedWidths, withPairWidth } from '../blockPairs';

const names = ( first, last, extra = {} ) => [
	{ key: 'billing_first_name', width: first, enabled: true, ...extra },
	{ key: 'billing_last_name', width: last, enabled: true },
	{ key: 'billing_address_1', width: 100, enabled: true },
];

const widths = ( fields ) => fields.map( ( field ) => field.width );

describe( 'partnerKey', () => {
	it( 'pairs the fields the block puts side by side, in the same section', () => {
		expect( partnerKey( 'billing_first_name' ) ).toBe( 'billing_last_name' );
		expect( partnerKey( 'shipping_state' ) ).toBe( 'shipping_city' );
		expect( partnerKey( 'billing_phone' ) ).toBe( 'billing_postcode' );
	} );

	it( 'leaves full-row and custom fields unpaired', () => {
		expect( partnerKey( 'billing_address_1' ) ).toBe( '' );
		expect( partnerKey( 'billing_custom_abc' ) ).toBe( '' );
		expect( partnerKey( 'order_comments' ) ).toBe( '' );
	} );
} );

describe( 'withPairWidth', () => {
	it( 'takes the partner to full width with the field', () => {
		expect( widths( withPairWidth( names( 50, 50 ), 'billing_first_name', 100 ) ) ).toEqual( [ 100, 100, 100 ] );
	} );

	it( 'brings a full-width partner back to half width with the field', () => {
		expect( widths( withPairWidth( names( 100, 100 ), 'billing_last_name', 50 ) ) ).toEqual( [ 50, 50, 100 ] );
	} );

	it( 'leaves the partner alone for any other width', () => {
		expect( widths( withPairWidth( names( 50, 50 ), 'billing_first_name', 40 ) ) ).toEqual( [ 40, 50, 100 ] );
		expect( widths( withPairWidth( names( 100, 100 ), 'billing_first_name', 70 ) ) ).toEqual( [ 70, 100, 100 ] );
	} );

	it( 'changes only the field itself when it has no partner', () => {
		expect( widths( withPairWidth( names( 50, 50 ), 'billing_address_1', 50 ) ) ).toEqual( [ 50, 50, 50 ] );
	} );
} );

describe( 'asShown', () => {
	it( 'shows a half-width field as full width when its partner is hidden', () => {
		const fields = [ { key: 'billing_city', width: 50, enabled: false }, { key: 'billing_state', width: 50 } ];

		expect( widths( asShown( fields ) ) ).toEqual( [ 50, 100 ] );
	} );

	it( 'shows a half-width field as full width when its partner takes a full row', () => {
		expect( widths( asShown( names( 100, 50 ) ) ) ).toEqual( [ 100, 100, 100 ] );
	} );

	it( 'keeps a pair that shares a row, and other widths, as stored', () => {
		expect( widths( asShown( names( 50, 50 ) ) ) ).toEqual( [ 50, 50, 100 ] );
		expect( widths( asShown( names( 100, 40 ) ) ) ).toEqual( [ 100, 40, 100 ] );
	} );

	it( 'leaves a custom field alone', () => {
		const fields = [
			{ key: 'billing_first_name', width: 50, custom: true },
			{ key: 'billing_last_name', width: 100 },
		];

		expect( widths( asShown( fields ) ) ).toEqual( [ 50, 100 ] );
	} );
} );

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
