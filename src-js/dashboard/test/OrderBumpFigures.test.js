/**
 * The order bump section of Revenue Analytics.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { render, screen } from '@testing-library/react';

import OrderBumpFigures, { acceptedShare } from '../OrderBumpFigures';
import { formatAmount } from '../format';

describe( 'OrderBumpFigures', () => {
	const original = window.matchMedia;

	// Figures count up; asking for less motion shows them at once.
	beforeAll( () => {
		window.matchMedia = () => ( { matches: true } );
	} );

	afterAll( () => {
		window.matchMedia = original;
	} );

	it( 'shows the four figures with revenue as a whole amount of the store currency', () => {
		const { container } = render( <OrderBumpFigures bump={ { shown: 140, accepted: 21, orders: 17, revenue: '2325.6000' } } currency="EGP" /> );

		expect( screen.getByText( 'Checkouts shown the offer' ).previousSibling.textContent ).toBe( '140' );
		expect( screen.getByText( 'Checkouts that accepted it' ).previousSibling.textContent ).toBe( '21' );
		expect( screen.getByText( 'Orders with the offer' ).previousSibling.textContent ).toBe( '17' );
		expect( screen.getByText( 'Order bump revenue' ).nextSibling.textContent ).toBe( formatAmount( 2326, 'EGP' ) );
		expect( screen.getByText( 'Order bump revenue' ).nextSibling.textContent ).not.toContain( '.' );
		expect( container.querySelector( '.scfe-journey__link' ).textContent ).toBe( '15%' );
	} );

	it( 'shows zeros for a store whose offer has not been seen yet, and no rate', () => {
		const { container } = render( <OrderBumpFigures bump={ { shown: 0, accepted: 0, orders: 0, revenue: '0.0000' } } currency="EGP" /> );

		expect( screen.getByText( 'Checkouts shown the offer' ).previousSibling.textContent ).toBe( '0' );
		expect( container.textContent ).not.toContain( '%' );
	} );

	it( 'says what the figures do not show', () => {
		render( <OrderBumpFigures bump={ { shown: 1, accepted: 1, orders: 1, revenue: '120.0000' } } currency="EGP" /> );

		screen.getByLabelText( 'Only measured checkouts are counted. These figures do not show what shoppers would have bought without the offer.' );
	} );

	it( 'draws nothing when the overview carries no order bump figures', () => {
		const { container } = render( <OrderBumpFigures bump={ null } currency="EGP" /> );

		expect( container.innerHTML ).toBe( '' );
	} );
} );

describe( 'acceptedShare', () => {
	it( 'is the share of shown checkouts that accepted, from 30 shown', () => {
		expect( acceptedShare( { shown: 30, accepted: 10 } ) ).toBe( '33%' );
		expect( acceptedShare( { shown: 29, accepted: 10 } ) ).toBe( '' );
	} );
} );
