/**
 * Lite revenue overview behavior.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';

import RevenueDashboard from '../RevenueDashboard';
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

	it( 'refetches when the merchant changes a Lite filter', async () => {
		render( <RevenueDashboard /> );

		fireEvent.change( await screen.findByLabelText( 'Period' ), { target: { value: '7' } } );

		await waitFor( () => expect( apiFetch.mock.calls.some( ( [ request ] ) => request.path.includes( 'period=7' ) ) ).toBe( true ) );
	} );
} );
