/**
 * The order bump section of Revenue Analytics.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { render, screen } from '@testing-library/react';

import OrderBumpFigures from '../OrderBumpFigures';
import { formatMoney } from '../format';

describe( 'OrderBumpFigures', () => {
	it( 'shows the four figures with revenue in the selected currency', () => {
		render( <OrderBumpFigures bump={ { shown: 140, accepted: 21, orders: 17, revenue: '2325.6000' } } currency="EGP" /> );

		expect( screen.getByText( 'Checkouts shown the offer' ).nextSibling.textContent ).toBe( '140' );
		expect( screen.getByText( 'Checkouts that accepted it' ).nextSibling.textContent ).toBe( '21' );
		expect( screen.getByText( 'Orders with the offer' ).nextSibling.textContent ).toBe( '17' );
		expect( screen.getByText( 'Order bump revenue' ).nextSibling.textContent ).toBe( formatMoney( 2325.6, 'EGP' ) );
	} );

	it( 'shows zeros for a store whose offer has not been seen yet, and no rate', () => {
		const { container } = render( <OrderBumpFigures bump={ { shown: 0, accepted: 0, orders: 0, revenue: '0.0000' } } currency="EGP" /> );

		expect( screen.getByText( 'Checkouts shown the offer' ).nextSibling.textContent ).toBe( '0' );
		expect( container.textContent ).not.toContain( '%' );
	} );

	it( 'says what the figures do not show', () => {
		render( <OrderBumpFigures bump={ { shown: 1, accepted: 1, orders: 1, revenue: '120.0000' } } currency="EGP" /> );

		screen.getByText( 'Only measured checkouts are counted. These figures do not show what shoppers would have bought without the offer.' );
	} );

	it( 'draws nothing when the overview carries no order bump figures', () => {
		const { container } = render( <OrderBumpFigures bump={ null } currency="EGP" /> );

		expect( container.innerHTML ).toBe( '' );
	} );
} );
