/**
 * The cash on delivery tab.
 */

import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';

import CodGuard, { clampHours } from '../CodGuard';
import { formatAmount } from '../../dashboard/format';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const SETTINGS = {
	settings: { enabled: false, confirm_hours: 24, hold: false, return_statuses: [] },
	return_choices: { refused: 'Refused by customer' },
	cod_available: true,
};

const STATS = {
	enabled: true,
	days: 30,
	currencies: [ {
		currency: 'EGP',
		asked: 4,
		customer_cancelled: 1,
		confirmed: { count: 3, value: '300.00' },
		cancelled: { count: 1, value: '100.00' },
		unconfirmed: { count: 0, value: '0.00' },
		delivered: { count: 2, value: '200.00' },
		returned: { count: 1, value: '100.00' },
	} ],
};

/**
 * Answer each path the tab asks for.
 *
 * @param {Object} stats Figures reply.
 */
function replies( stats = STATS ) {
	apiFetch.mockImplementation( ( { path, method, data } ) => {
		if ( path.startsWith( '/scfe/v1/cod-guard/stats' ) ) {
			return Promise.resolve( stats );
		}

		return Promise.resolve( 'POST' === method ? { ...SETTINGS, settings: data } : SETTINGS );
	} );
}

describe( 'CodGuard', () => {
	beforeEach( () => {
		apiFetch.mockReset();
		delete window.scfe_admin_extensions;
	} );

	it( 'keeps the hours inside what the server accepts', () => {
		expect( clampHours( '0' ) ).toBe( 1 );
		expect( clampHours( '48' ) ).toBe( 48 );
		expect( clampHours( '900' ) ).toBe( 168 );
		expect( clampHours( '' ) ).toBe( 24 );
	} );

	it( 'saves the switch and the statuses the merchant ticked', async () => {
		replies();

		render( <CodGuard /> );

		fireEvent.click( await screen.findByLabelText( 'Ask cash on delivery customers to confirm their order' ) );
		fireEvent.click( screen.getByLabelText( 'Refused by customer' ) );
		fireEvent.click( screen.getByText( 'Save settings' ) );

		await screen.findByText( 'Settings saved.' );
		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/scfe/v1/cod-guard/settings',
			method: 'POST',
			data: { enabled: true, confirm_hours: 24, hold: false, return_statuses: [ 'refused' ] },
		} );
	} );

	it( 'lets the hours be cleared and typed again, and fits them when the field is left', async () => {
		replies();

		render( <CodGuard /> );

		const hours = await screen.findByLabelText( 'Hours the customer has to confirm' );

		fireEvent.change( hours, { target: { value: '' } } );
		expect( hours.value ).toBe( '' );

		fireEvent.change( hours, { target: { value: '900' } } );
		fireEvent.focusOut( hours );
		expect( hours.value ).toBe( '168' );

		fireEvent.click( screen.getByText( 'Save settings' ) );
		await screen.findByText( 'Settings saved.' );
		expect( apiFetch ).toHaveBeenCalledWith( expect.objectContaining( { data: expect.objectContaining( { confirm_hours: 168 } ) } ) );
	} );

	it( 'warns when WooCommerce does not offer cash on delivery', async () => {
		apiFetch.mockImplementation( ( { path } ) => Promise.resolve( path.includes( 'stats' ) ? STATS : { ...SETTINGS, cod_available: false } ) );

		render( <CodGuard /> );

		expect( await screen.findByText( /not turned on in WooCommerce payments/ ) ).toBeTruthy();
	} );

	it( 'shows each outcome with its value, and Pro’s estimate only when Pro sends one', async () => {
		replies();

		render( <CodGuard /> );

		expect( await screen.findByText( 'Returned' ) ).toBeTruthy();
		expect( screen.getByText( formatAmount( '300.00', 'EGP' ).replace( /\s+/g, ' ' ) ) ).toBeTruthy();
		expect( screen.queryByText( 'Estimated return costs avoided' ) ).toBeNull();
	} );

	it( 'labels Pro’s figure as an estimate', async () => {
		replies( { ...STATS, currencies: [ { ...STATS.currencies[ 0 ], estimate: { value: '45.00' } } ] } );

		render( <CodGuard /> );

		expect( await screen.findByText( 'Estimated return costs avoided' ) ).toBeTruthy();
		expect( screen.getByText( /Estimate: 1 order the customer cancelled/ ) ).toBeTruthy();
	} );

	it( 'draws Pro’s panel instead of the upgrade card', async () => {
		replies();
		window.scfe_admin_extensions = { CodGuard: () => <p>Pro panel</p> };

		render( <CodGuard /> );

		expect( await screen.findByText( 'Pro panel' ) ).toBeTruthy();
		expect( screen.queryByText( 'More cash on delivery protection in Pro' ) ).toBeNull();
	} );

	it( 'draws no figures when the reply has none', async () => {
		replies( { enabled: true } );

		render( <CodGuard /> );

		await screen.findByText( 'Order confirmation' );
		await waitFor( () => expect( apiFetch ).toHaveBeenCalledTimes( 2 ) );
		expect( screen.queryByText( 'Cash on delivery orders, last 30 days' ) ).toBeNull();
	} );
} );
