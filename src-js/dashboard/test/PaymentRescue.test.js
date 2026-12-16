/**
 * Failed payment reminder settings and figures.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';

import Settings from '../Settings';
import PaymentRescueFigures, { shareLine } from '../PaymentRescueFigures';
import { delayMinutes, delayUnit } from '../PaymentRescueSettings';
import { initialTab } from '../../settings';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const settings = {
	tracking_enabled: true,
	require_consent: true,
	consent_text: 'I agree',
	retention_days: 30,
	delete_on_uninstall: false,
	idle_minutes: 30,
	email_sequence: false,
	rescue_enabled: false,
	rescue_delay_minutes: 60,
};

describe( 'Failed payments section', () => {
	beforeEach( () => {
		delete window.scfe_admin_extensions;
		apiFetch.mockReset();
		apiFetch.mockResolvedValue( settings );
	} );

	it( 'is off with a one hour delay, says which orders never get one, and points to Pro', async () => {
		render( <Settings /> );

		const toggle = await screen.findByLabelText( 'Send a payment reminder when a card payment fails' );
		expect( toggle.checked ).toBe( false );
		expect( screen.getByLabelText( 'Send it after' ).value ).toBe( '1' );
		expect( screen.getByLabelText( 'Unit' ).value ).toBe( 'hours' );
		screen.getByText( 'Orders paid through a gateway in test mode get no reminder.' );
		screen.getByText( 'Orders paid by cash on delivery, bank transfer or cheque are never reminded.' );
		screen.getByText( 'Pro sends up to two more reminders and suggests another payment method.' );
	} );

	it( 'saves the switch and the delay in minutes with the other recovery settings', async () => {
		render( <Settings /> );

		fireEvent.click( await screen.findByLabelText( 'Send a payment reminder when a card payment fails' ) );
		fireEvent.change( screen.getByLabelText( 'Send it after' ), { target: { value: '3' } } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Save settings' } ) );

		await waitFor( () => expect( apiFetch ).toHaveBeenCalledTimes( 2 ) );
		expect( apiFetch.mock.calls[ 1 ][ 0 ].data ).toMatchObject( {
			idle_minutes: 30,
			rescue_enabled: true,
			rescue_delay_minutes: 180,
		} );
	} );

	it( 'keeps the same delay when the unit changes', async () => {
		render( <Settings /> );

		fireEvent.change( await screen.findByLabelText( 'Unit' ), { target: { value: 'minutes' } } );

		expect( screen.getByLabelText( 'Send it after' ).value ).toBe( '60' );
	} );

	it( 'rounds to the whole hour it shows when switched to hours', async () => {
		apiFetch.mockResolvedValue( { ...settings, rescue_delay_minutes: 90 } );
		render( <Settings /> );

		fireEvent.change( await screen.findByLabelText( 'Unit' ), { target: { value: 'hours' } } );
		fireEvent.click( screen.getByRole( 'button', { name: 'Save settings' } ) );

		expect( screen.getByLabelText( 'Send it after' ).value ).toBe( '2' );
		await waitFor( () => expect( apiFetch ).toHaveBeenCalledTimes( 2 ) );
		expect( apiFetch.mock.calls[ 1 ][ 0 ].data.rescue_delay_minutes ).toBe( 120 );
	} );

	it( 'is not shown by a server without payment reminders', async () => {
		const older = { ...settings };
		delete older.rescue_enabled;
		delete older.rescue_delay_minutes;
		apiFetch.mockResolvedValue( older );
		render( <Settings /> );

		await screen.findByLabelText( 'Treat a checkout as abandoned after' );
		expect( screen.queryByText( 'Failed payments' ) ).toBeNull();
	} );

	it( 'shows the fields Pro adds in place of the pointer', async () => {
		window.scfe_admin_extensions = { PaymentRescueSettings: { Fields: () => <p>Pro reminder fields</p> } };
		render( <Settings /> );

		await screen.findByText( 'Pro reminder fields' );
		expect( screen.queryByText( 'Pro sends up to two more reminders and suggests another payment method.' ) ).toBeNull();
	} );

	it( 'reads delays in the unit they were saved in', () => {
		expect( delayUnit( 60 ) ).toBe( 'hours' );
		expect( delayUnit( 90 ) ).toBe( 'minutes' );
		expect( delayUnit( 15 ) ).toBe( 'minutes' );
		expect( delayMinutes( '2', 'hours' ) ).toBe( 120 );
		expect( delayMinutes( 'x', 'minutes' ) ).toBe( 1 );
	} );
} );

describe( 'Failed payment figures', () => {
	const stats = {
		enabled: true,
		days: 30,
		rate_floor: 30,
		currencies: [
			{
				currency: 'EGP',
				started: 12,
				reminders_sent: 10,
				paid_via_link: { count: 3, value: '390.00', rate: null },
				paid_after: { count: 4, value: '520.00', rate: null },
			},
		],
	};

	beforeEach( () => apiFetch.mockReset() );

	it( 'shows counts per currency and no rate below the floor', async () => {
		apiFetch.mockResolvedValue( stats );
		render( <PaymentRescueFigures /> );

		await screen.findByText( 'Failed payments, last 30 days' );
		expect( apiFetch.mock.calls[ 0 ][ 0 ].path ).toBe( '/scfe/v1/payment-rescue/stats?days=30' );
		screen.getByText( '10 reminders sent' );
		expect( screen.getAllByText( /No rate below 30 failed payments/ ) ).toHaveLength( 2 );
		screen.getByText( /Refunds made later are not subtracted here/ );
	} );

	it( 'shows nothing while off and before any failure', async () => {
		apiFetch.mockResolvedValue( { ...stats, enabled: false, currencies: [] } );
		const { container } = render( <PaymentRescueFigures /> );

		await waitFor( () => expect( apiFetch ).toHaveBeenCalled() );
		expect( container.textContent ).toBe( '' );
	} );

	it( 'gives a rate from the floor up', () => {
		expect( shareLine( { value: '300', rate: 10 }, 30, 'USD' ) ).toMatch( /, 10% of failed payments$/ );
	} );
} );

describe( 'Settings tab from the address', () => {
	const tabs = [ { name: 'general' }, { name: 'recovery' } ];

	it( 'opens a tab the screen has', () => {
		expect( initialTab( tabs, '?page=scfe-settings&tab=recovery' ) ).toBe( 'recovery' );
	} );

	it( 'ignores a tab the screen does not have', () => {
		expect( initialTab( tabs, '?page=scfe-settings&tab=bumps' ) ).toBeUndefined();
		expect( initialTab( tabs, '' ) ).toBeUndefined();
	} );
} );
