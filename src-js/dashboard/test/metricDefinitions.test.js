/**
 * Every figure on the Lite Revenue Analytics page carries its definition.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { fireEvent, render, screen } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';

import RevenueDashboard from '../RevenueDashboard';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const overview = {
	tracking: true,
	period: { days: 30 },
	filters: { currency: 'EGP' },
	totals: { attempts: 120, abandoned: 40, placed: 60, placement_rate: 60, abandoned_value: '1200.0000' },
	friction: {
		attempts: 120,
		minimum: 30,
		ready: true,
		failure_rate: 37.5,
		fields: { rows: [ { label: 'Billing: Phone', configurable: true, attempts: 40, share: 33.3, reason: 'invalid' } ], others: false },
		stops: { abandoned: 40, rows: [ { step: 'opened', attempts: 30, share: 75 } ] },
	},
	bump: { shown: 140, accepted: 21, orders: 17, revenue: '2325.6000' },
};

// Each tab's figures: the element that holds one figure, and the labels expected on the tab.
const FIGURES = {
	Overview: {
		tile: '.scfe-stat',
		labels: [ 'Checkout attempts', 'Orders placed', 'Placement rate', 'Abandoned', 'Potential abandoned checkout value' ],
	},
	'Checkout health': {
		tile: '.scfe-ring, .scfe-card',
		labels: [ 'Placement rate', 'Attempts with a field error', 'Checkout health', 'Where abandoned attempts stop', 'Fields that fail most' ],
	},
	'Order bump': {
		tile: '.scfe-journey__step, .scfe-stat, .scfe-card',
		labels: [ 'Checkouts shown the offer', 'Checkouts that accepted it', 'Orders with the offer', 'Order bump revenue', 'Order bump' ],
	},
};

/**
 * The definition a figure carries: the text of the hint inside its label or heading.
 *
 * @param {Element} tile Element holding one figure.
 * @return {string} Definition, or an empty string when the figure has none.
 */
function definitionOf( tile ) {
	const heading = tile.querySelector( '.scfe-stat__label, .scfe-ring__label, .scfe-journey__label, .scfe-card__head' );

	return ( heading?.querySelector( '.scfe-hint' )?.getAttribute( 'aria-label' ) ?? '' ).trim();
}

/**
 * The figure's own name, without the hint's "?".
 *
 * @param {Element} tile Element holding one figure.
 * @return {string} Name.
 */
function nameOf( tile ) {
	const heading = tile.querySelector( '.scfe-stat__label, .scfe-ring__label, .scfe-journey__label, .scfe-card__title' );

	return heading.textContent.replace( /\?$/, '' ).trim();
}

describe( 'Revenue Analytics metric definitions', () => {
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
		apiFetch.mockResolvedValue( overview );
	} );

	it.each( Object.entries( FIGURES ) )( 'defines every figure on the %s tab', async ( tab, { tile, labels } ) => {
		const { container } = render( <RevenueDashboard /> );

		fireEvent.click( await screen.findByRole( 'tab', { name: tab } ) );

		// The overview's summary line and funnel repeat its tiles' counts; they are not figures of their own.
		const tiles = [ ...container.querySelector( '.scfe-tabpanel' ).querySelectorAll( tile ) ];
		const defined = tiles.map( ( element ) => [ nameOf( element ), definitionOf( element ) ] );

		expect( defined.map( ( [ name ] ) => name ).sort() ).toEqual( [ ...labels ].sort() );
		defined.forEach( ( [ name, definition ] ) => expect( `${ name }: ${ definition }` ).toMatch( /^.+: \S.{9,}$/ ) );
	} );

	it( 'gives two different figures two different definitions', async () => {
		const { container } = render( <RevenueDashboard /> );

		await screen.findByText( 'Checkout funnel' );

		const definitions = [ ...container.querySelectorAll( '.scfe-stat' ) ].map( definitionOf );

		expect( new Set( definitions ).size ).toBe( definitions.length );
	} );

	it( 'lets the keyboard and a screen reader reach a definition', async () => {
		const { container } = render( <RevenueDashboard /> );

		await screen.findByText( 'Checkout funnel' );

		const hint = container.querySelector( '.scfe-stat .scfe-hint' );

		expect( hint.tabIndex ).toBe( 0 );
		expect( hint.getAttribute( 'aria-label' ) ).toBe( hint.getAttribute( 'data-tip' ) );
	} );
} );
