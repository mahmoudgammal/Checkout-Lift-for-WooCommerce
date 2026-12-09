/**
 * Lite revenue overview behavior.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';

import RevenueDashboard, { previousRate } from '../RevenueDashboard';
import { formatMoney } from '../format';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const response = {
	tracking: true,
	filters: { currency: 'EGP', currencies: [ 'EGP', 'USD' ] },
	totals: { attempts: 20, abandoned: 8, placed: 10, placement_rate: 55.6, abandoned_value: '1200.0000' },
};

describe( 'RevenueDashboard Lite', () => {
	beforeEach( () => {
		delete window.scfe_admin_extensions;
		apiFetch.mockReset();
		apiFetch.mockResolvedValue( response );
	} );

	it( 'shows potential value without Pro-only analytics', async () => {
		render( <RevenueDashboard /> );

		await screen.findByText( 'Checkout funnel' );
		screen.getByText( 'Potential abandoned checkout value' );
		screen.getByText( 'Captured cart value; not guaranteed lost or recoverable revenue' );
		expect( screen.queryByText( 'Recognized revenue' ) ).toBeNull();
		expect( screen.queryByLabelText( 'Checkout' ) ).toBeNull();
		screen.getByRole( 'link', { name: 'Explore recovery add-ons' } );
	} );

	it( 'shows the order bump figures the overview carries, in the selected currency', async () => {
		apiFetch.mockResolvedValue( { ...response, bump: { shown: 140, accepted: 21, orders: 17, revenue: '2325.6000' } } );
		render( <RevenueDashboard /> );

		expect( ( await screen.findByText( 'Checkouts shown the offer' ) ).nextSibling.textContent ).toBe( '140' );
		expect( screen.getByText( 'Order bump revenue' ).nextSibling.textContent ).toBe( formatMoney( 2325.6, 'EGP' ) );
	} );

	it( 'has no order bump section when the overview carries none', async () => {
		apiFetch.mockResolvedValue( { ...response, bump: null } );
		render( <RevenueDashboard /> );

		await screen.findByText( 'Checkout funnel' );
		expect( screen.queryByText( 'Order bump revenue' ) ).toBeNull();
	} );

	it.each( [
		[ { shown: 0, accepted: 0, orders: 0, revenue: '0' }, true ],
		[ null, false ],
	] )( 'tells an add-on whether the order bump module is on (bump: %p)', async ( bump, on ) => {
		const AddonAnalytics = jest.fn( () => null );
		window.scfe_admin_extensions = { RevenueAnalytics: AddonAnalytics };
		apiFetch.mockResolvedValue( { ...response, bump } );
		render( <RevenueDashboard /> );

		await waitFor( () => expect( AddonAnalytics ).toHaveBeenCalled() );
		expect( AddonAnalytics.mock.calls[ 0 ][ 0 ] ).toEqual( { currency: 'EGP', bumpsOn: on } );
	} );

	it( 'shows each figure for the period just before, with the caution line', async () => {
		apiFetch.mockResolvedValue( { ...response, period: { days: 30 }, previous: { attempts: 16, abandoned: 6, placed: 9, placement_rate: 60, abandoned_value: '900.0000' } } );
		render( <RevenueDashboard /> );

		await screen.findByText( 'Previous 30 days: 16' );
		screen.getByText( 'Previous 30 days: 9' );
		screen.getByText( 'Previous 30 days: —' );
		expect( screen.getByText( /^Previous 30 days: .*900/ ).textContent ).toBe( `Previous 30 days: ${ formatMoney( '900.0000', 'EGP' ) }` );
		screen.getByText( /A change between periods is not proof of what caused it/ );
	} );

	it( 'has no previous figures when the overview carries none', async () => {
		render( <RevenueDashboard /> );

		await screen.findByText( 'Checkout funnel' );
		expect( screen.queryByText( /^Previous / ) ).toBeNull();
	} );

	it( 'refetches when the merchant changes a Lite filter', async () => {
		render( <RevenueDashboard /> );

		fireEvent.change( await screen.findByLabelText( 'Period' ), { target: { value: '7' } } );

		await waitFor( () => expect( apiFetch.mock.calls.some( ( [ request ] ) => request.path.includes( 'period=7' ) ) ).toBe( true ) );
	} );
} );

describe( 'previousRate', () => {
	const big = { placed: 20, abandoned: 10, placement_rate: 66.7 };

	it( 'compares rates only when both periods have 30 finished checkouts', () => {
		expect( previousRate( big, { placed: 18, abandoned: 12, placement_rate: 60 } ) ).toBe( '60%' );
		expect( previousRate( big, { placed: 18, abandoned: 11, placement_rate: 62.1 } ) ).toBe( '—' );
		expect( previousRate( { placed: 5, abandoned: 2, placement_rate: 71.4 }, { placed: 18, abandoned: 12, placement_rate: 60 } ) ).toBe( '—' );
		expect( previousRate( big, { placed: 0, abandoned: 0, placement_rate: null } ) ).toBe( '—' );
	} );
} );
