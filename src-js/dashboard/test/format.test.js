/**
 * Money and date formatting.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { formatAmount, formatDate } from '../format';

describe( 'formatAmount', () => {
	it( 'rounds to a whole amount with no decimals', () => {
		expect( formatAmount( '12584.0000', 'EGP' ) ).toContain( '12,584' );
		expect( formatAmount( '12584.0000', 'EGP' ) ).not.toContain( '.' );
		expect( formatAmount( 10673.47, 'EGP' ) ).toContain( '10,673' );
		expect( formatAmount( 1234.5, 'USD' ) ).toContain( '1,235' );
	} );

	it( 'keeps the thousands separator and drops the decimals of any amount', () => {
		expect( formatAmount( 5110.05, 'EGP' ) ).toContain( '5,110' );
		expect( formatAmount( 5110.05, 'EGP' ) ).not.toMatch( /\.\d/ );
		expect( formatAmount( 45.5, 'EGP' ) ).not.toMatch( /\.\d/ );
		expect( formatAmount( undefined, 'USD' ) ).not.toMatch( /\.\d/ );
	} );

	it( 'keeps the decimals of a small amount in a currency of three decimals', () => {
		expect( formatAmount( '1.0840', 'KWD' ) ).toContain( '1.084' );
		expect( formatAmount( 250.5, 'KWD' ) ).not.toMatch( /\.\d/ );
	} );

	it( 'names the currency it was given and never another', () => {
		expect( formatAmount( 5, 'EGP' ) ).toContain( 'EGP' );
		expect( formatAmount( 25, 'NOTREAL' ) ).toBe( '25 NOTREAL' );
		expect( formatAmount( 10, '' ) ).toBe( '10' );
	} );

	it( 'treats an unreadable amount as zero', () => {
		expect( formatAmount( 'not a number', '' ) ).toBe( '0' );
	} );
} );

describe( 'formatDate', () => {
	it( 'reads stored timestamps as UTC, not as local time', () => {
		// The stored form carries no zone marker. Parsing it as local time
		// would shift every timestamp by the viewer's offset, which is the
		// defect this exists to prevent.
		const asUtc = new Date( '2026-08-03T22:30:00Z' ).toLocaleString();

		expect( formatDate( '2026-08-03 22:30:00' ) ).toBe( asUtc );
	} );

	it( 'returns nothing for an empty value instead of the epoch', () => {
		expect( formatDate( '' ) ).toBe( '' );
		expect( formatDate( null ) ).toBe( '' );
		expect( formatDate( undefined ) ).toBe( '' );
	} );

	it( 'returns the original text when it cannot be parsed', () => {
		expect( formatDate( 'not a date' ) ).toBe( 'not a date' );
	} );
} );
