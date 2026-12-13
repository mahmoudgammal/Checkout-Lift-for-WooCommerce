/**
 * Revenue Analytics page behavior.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';

import RevenueDashboard, { tabAfterKey } from '../RevenueDashboard';
import { formatAmount } from '../format';
import { daysRange } from '../period';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const response = {
	tracking: true,
	period: { days: 30 },
	filters: { currency: 'EGP' },
	totals: { attempts: 20, abandoned: 8, placed: 10, placement_rate: 55.6, abandoned_value: '1200.4000' },
};

const paths = () => apiFetch.mock.calls.map( ( [ request ] ) => request.path );

describe( 'RevenueDashboard', () => {
	const original = window.matchMedia;

	// Figures count up; asking for less motion shows them at once.
	beforeAll( () => {
		window.matchMedia = () => ( { matches: true } );
	} );

	afterAll( () => {
		window.matchMedia = original;
	} );

	beforeEach( () => {
		delete window.scfe_admin_extensions;
		apiFetch.mockReset();
		apiFetch.mockResolvedValue( response );
	} );

	it( 'opens on the overview of the last 30 days in the store currency, with no currency to choose', async () => {
		render( <RevenueDashboard /> );

		await screen.findByText( 'Checkout funnel' );
		expect( paths() ).toEqual( [ '/scfe/v1/revenue/overview?period=30' ] );
		screen.getByText( 'Store currency: EGP' );
		expect( screen.queryByLabelText( 'Currency' ) ).toBeNull();
		expect( screen.queryByRole( 'combobox' ) ).toBeNull();
		expect( screen.getByText( 'Potential abandoned checkout value' ).nextSibling.textContent ).toBe( formatAmount( 1200, 'EGP' ) );
		screen.getByLabelText( 'Captured cart value; not guaranteed lost or recoverable revenue' );
		expect( screen.getByRole( 'tab', { name: 'Overview' } ).getAttribute( 'aria-selected' ) ).toBe( 'true' );
	} );

	it( 'names no currency before the overview has answered', () => {
		apiFetch.mockReturnValue( new Promise( () => {} ) );
		const { container } = render( <RevenueDashboard /> );

		expect( container.textContent ).not.toMatch( /USD|Store currency/ );
	} );

	it.each( [
		[ { placed: 20, abandoned: 10, placement_rate: 66.7 }, 'Of every 10 finished checkouts, 7 ended in an order and 3 were abandoned.' ],
		[ { placed: 10, abandoned: 8, placement_rate: 55.6 }, 'A summary appears once 30 checkouts have finished in the period.' ],
		[ { placed: 0, abandoned: 0, placement_rate: null }, 'A summary appears once 30 checkouts have finished in the period.' ],
	] )( 'sums the period up in one line (%p)', async ( totals, line ) => {
		apiFetch.mockResolvedValue( { ...response, totals: { ...response.totals, ...totals } } );
		render( <RevenueDashboard /> );

		await screen.findByText( line );
	} );

	it( 'keeps Pro reports behind the Revenue tab, with the way to get them', async () => {
		render( <RevenueDashboard /> );

		await screen.findByText( 'Checkout funnel' );
		expect( screen.queryByRole( 'link', { name: 'Explore recovery add-ons' } ) ).toBeNull();

		fireEvent.click( screen.getByRole( 'tab', { name: /^Revenue/ } ) );

		screen.getByRole( 'link', { name: 'Explore recovery add-ons' } );
		expect( screen.queryByText( 'Checkout funnel' ) ).toBeNull();
		expect( screen.queryByText( 'Recognized revenue' ) ).toBeNull();
	} );

	it( 'shows checkout health on its own tab', async () => {
		apiFetch.mockResolvedValue( { ...response, friction: { attempts: 12, minimum: 30, ready: false } } );
		render( <RevenueDashboard /> );

		fireEvent.click( await screen.findByRole( 'tab', { name: 'Checkout health' } ) );

		screen.getByText( 'Checkout health is shown once a period has at least 30 checkout attempts. This period has 12.' );
	} );

	it( 'shows the order bump figures the overview carries on their own tab, as whole amounts', async () => {
		apiFetch.mockResolvedValue( { ...response, bump: { shown: 140, accepted: 21, orders: 17, revenue: '2325.6000' } } );
		render( <RevenueDashboard /> );

		fireEvent.click( await screen.findByRole( 'tab', { name: 'Order bump' } ) );

		expect( screen.getByText( 'Checkouts shown the offer' ).previousSibling.textContent ).toBe( '140' );
		expect( screen.getByText( 'Order bump revenue' ).nextSibling.textContent ).toBe( formatAmount( 2326, 'EGP' ) );
	} );

	it( 'moves between tabs with the arrow, Home and End keys, following the reading direction', () => {
		const keys = [ 'overview', 'health', 'revenue' ];

		expect( tabAfterKey( keys, 'overview', 'ArrowRight', false ) ).toBe( 'health' );
		expect( tabAfterKey( keys, 'overview', 'ArrowLeft', false ) ).toBe( 'revenue' );
		expect( tabAfterKey( keys, 'overview', 'ArrowLeft', true ) ).toBe( 'health' );
		expect( tabAfterKey( keys, 'revenue', 'ArrowRight', false ) ).toBe( 'overview' );
		expect( tabAfterKey( keys, 'health', 'Home', false ) ).toBe( 'overview' );
		expect( tabAfterKey( keys, 'health', 'End', false ) ).toBe( 'revenue' );
		expect( tabAfterKey( keys, 'health', 'Enter', false ) ).toBeNull();
	} );

	it( 'opens the next tab on an arrow key and puts the keyboard on it', async () => {
		render( <RevenueDashboard /> );

		fireEvent.keyDown( await screen.findByRole( 'tab', { name: 'Overview' } ), { key: 'ArrowRight' } );

		const health = screen.getByRole( 'tab', { name: 'Checkout health' } );
		expect( health.getAttribute( 'aria-selected' ) ).toBe( 'true' );
		expect( document.activeElement ).toBe( health );
		expect( screen.getByRole( 'tab', { name: 'Overview' } ).tabIndex ).toBe( -1 );
	} );

	it( 'has no order bump tab when the overview carries no figures', async () => {
		apiFetch.mockResolvedValue( { ...response, bump: null } );
		render( <RevenueDashboard /> );

		await screen.findByText( 'Checkout funnel' );
		expect( screen.queryByRole( 'tab', { name: 'Order bump' } ) ).toBeNull();
	} );

	it.each( [
		[ { shown: 0, accepted: 0, orders: 0, revenue: '0' }, true ],
		[ null, false ],
	] )( 'gives an add-on the currency, the period, the open tab and whether order bumps are on (bump: %p)', async ( bump, on ) => {
		const AddonAnalytics = jest.fn( () => null );
		window.scfe_admin_extensions = { RevenueAnalytics: AddonAnalytics };
		apiFetch.mockResolvedValue( { ...response, bump } );
		render( <RevenueDashboard /> );

		await waitFor( () => expect( AddonAnalytics ).toHaveBeenCalled() );
		expect( AddonAnalytics.mock.calls[ 0 ][ 0 ] ).toEqual( { currency: 'EGP', bumpsOn: on, tab: 'overview', range: daysRange( 30 ) } );

		fireEvent.click( screen.getByRole( 'tab', { name: 'Checkout health' } ) );

		expect( AddonAnalytics.mock.calls.at( -1 )[ 0 ].tab ).toBe( 'health' );
	} );

	it( 'sets each figure against the period just before, with the caution', async () => {
		apiFetch.mockResolvedValue( { ...response, previous: { attempts: 16, abandoned: 6, placed: 9, placement_rate: 60, abandoned_value: '900.0000' } } );
		render( <RevenueDashboard /> );

		expect( ( await screen.findByText( '+25% vs the 30 days before' ) ).title ).toBe( 'Previous 30 days: 16' );
		expect( screen.getByText( '+11.1% vs the 30 days before' ).title ).toBe( 'Previous 30 days: 9' );
		expect( screen.getByTitle( 'Previous 30 days: 6' ).className ).toContain( 'is-bad' );
		expect( screen.getByText( '+33.4% vs the 30 days before' ).title ).toBe( `Previous 30 days: ${ formatAmount( 900, 'EGP' ) }` );
		// Neither period has 30 finished checkouts, so the rates are not compared.
		screen.getByText( 'Previous 30 days: —' );
		screen.getByLabelText( /A change between periods is not proof of what caused it/ );
	} );

	it( 'compares the placement rate in points once both periods have 30 finished checkouts', async () => {
		apiFetch.mockResolvedValue( {
			...response,
			totals: { attempts: 40, abandoned: 10, placed: 20, placement_rate: 66.7, abandoned_value: '0' },
			previous: { attempts: 40, abandoned: 12, placed: 18, placement_rate: 60, abandoned_value: '0' },
		} );
		render( <RevenueDashboard /> );

		expect( ( await screen.findByText( '+6.7 pts vs the 30 days before' ) ).title ).toBe( 'Previous 30 days: 60%' );
	} );

	it( 'has no earlier figures when the overview carries none', async () => {
		render( <RevenueDashboard /> );

		await screen.findByText( 'Checkout funnel' );
		expect( screen.queryByText( /Previous |days before/ ) ).toBeNull();
	} );

	it( 'reads the overview again for another number of days', async () => {
		render( <RevenueDashboard /> );

		fireEvent.click( await screen.findByRole( 'button', { name: 'Last 7 days' } ) );

		await waitFor( () => expect( paths() ).toEqual( [ '/scfe/v1/revenue/overview?period=30', '/scfe/v1/revenue/overview?period=7' ] ) );
	} );

	it( 'lets an add-on\'s merchant choose two dates, and reads the overview and the add-on for them', async () => {
		const AddonAnalytics = jest.fn( () => null );
		window.scfe_admin_extensions = { RevenueAnalytics: AddonAnalytics };
		render( <RevenueDashboard /> );

		fireEvent.click( await screen.findByRole( 'button', { name: 'Custom range' } ) );
		fireEvent.change( screen.getByLabelText( 'From' ), { target: { value: '2026-01-10' } } );
		fireEvent.change( screen.getByLabelText( 'To' ), { target: { value: '2026-01-12' } } );

		await waitFor( () => expect( paths().at( -1 ) ).toBe( '/scfe/v1/revenue/overview?from=2026-01-10&to=2026-01-12' ) );
		expect( AddonAnalytics.mock.calls.at( -1 )[ 0 ].range ).toEqual( { from: '2026-01-10', to: '2026-01-12' } );
	} );

	it( 'reads nothing for two dates the wrong way round', async () => {
		window.scfe_admin_extensions = { RevenueAnalytics: () => null };
		render( <RevenueDashboard /> );

		fireEvent.click( await screen.findByRole( 'button', { name: 'Custom range' } ) );
		await waitFor( () => expect( apiFetch ).toHaveBeenCalledTimes( 2 ) );
		fireEvent.change( screen.getByLabelText( 'To' ), { target: { value: '2020-01-01' } } );

		expect( apiFetch ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'shows why the overview did not load', async () => {
		apiFetch.mockRejectedValue( { message: 'Choose a first and a last day.' } );
		render( <RevenueDashboard /> );

		await screen.findByText( 'Choose a first and a last day.' );
		expect( screen.queryByRole( 'tab' ) ).toBeNull();
	} );

	it( 'warns when checkout measurement is off', async () => {
		apiFetch.mockResolvedValue( { ...response, tracking: false } );
		render( <RevenueDashboard /> );

		await screen.findByText( 'Checkout measurement is off. Enable recording in Recovery settings to collect new activity.' );
	} );
} );
