/**
 * The classic checkout order bump script.
 *
 * A plain script, so each case sets up the page and the globals it reads,
 * loads it the way a browser would, and then does what WooCommerce does:
 * redraw the offer and say `updated_checkout` through jQuery.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { fireEvent } from '@testing-library/react';

const SCRIPT = '../../../checkout-lift-for-woocommerce/assets/js/order-bump-classic.js';

let speak;
let updated;

/**
 * The offer as the server draws it.
 *
 * @param {boolean} ticked Whether the bump is in the cart.
 * @return {string} Markup.
 */
function offer( ticked ) {
	return `
		<div class="scfe-order-bump update_totals_on_change">
			<label for="scfe-order-bump-main">
				<input type="checkbox" class="scfe-order-bump__input" id="scfe-order-bump-main" name="scfe_order_bump[main]" value="1" ${ ticked ? 'checked' : '' } />
				Mug
			</label>
			<select class="scfe-order-bump__choice" name="scfe_order_bump_variation[main]" aria-label="Mug">
				<option value="22">Medium</option>
				<option value="23">Large</option>
			</select>
		</div>`;
}

/**
 * Draw the checkout and load the script.
 *
 * @param {boolean} ticked Whether the bump is in the cart.
 */
function load( ticked ) {
	document.body.innerHTML = `
		<input id="billing_first_name" />
		<table class="woocommerce-checkout-review-order-table">
			<tr class="order-total"><td><strong><span class="amount">EGP&nbsp;250.00</span></strong></td></tr>
		</table>
		<div id="payment">${ offer( ticked ) }</div>`;

	speak = jest.fn();
	updated = null;
	window.wp = { a11y: { speak } };
	window.scfeOrderBumpMessages = {
		added: 'Added to your order. Order total: %s',
		removed: 'Removed from your order. Order total: %s',
	};
	window.jQuery = ( target ) => ( {
		on: ( event, handler ) => {
			if ( target === document.body && 'updated_checkout' === event ) {
				updated = handler;
			}
		},
	} );

	jest.isolateModules( () => require( SCRIPT ) );
}

/**
 * Redraw the order review as WooCommerce does after an answer.
 *
 * @param {boolean} ticked Whether the bump is in the cart now.
 * @param {string}  total  The order total now.
 */
function redraw( ticked, total ) {
	document.querySelector( '.order-total .amount' ).textContent = total;
	document.getElementById( 'payment' ).innerHTML = offer( ticked );
	updated();
}

function box() {
	return document.getElementById( 'scfe-order-bump-main' );
}

afterEach( () => {
	delete window.wp;
	delete window.jQuery;
	delete window.scfeOrderBumpMessages;
} );

test( 'a screen reader is told the offer was added and the new total, once the order shows it', () => {
	load( false );

	fireEvent.click( box() );

	expect( speak ).not.toHaveBeenCalled();

	redraw( true, 'EGP 370.00' );

	expect( speak ).toHaveBeenCalledTimes( 1 );
	expect( speak ).toHaveBeenCalledWith( 'Added to your order. Order total: EGP 370.00' );
} );

test( 'a screen reader is told the offer was removed and the new total', () => {
	load( true );

	fireEvent.click( box() );
	redraw( false, 'EGP 250.00' );

	expect( speak ).toHaveBeenCalledWith( 'Removed from your order. Order total: EGP 250.00' );
} );

test( 'nothing is said when the order did not follow the answer', () => {
	load( false );

	fireEvent.click( box() );
	redraw( false, 'EGP 250.00' );

	expect( speak ).not.toHaveBeenCalled();
} );

test( 'another variation of an accepted offer is announced with the new total', () => {
	load( true );

	fireEvent.change( document.querySelector( '.scfe-order-bump__choice' ), { target: { value: '23' } } );
	redraw( true, 'EGP 400.00' );

	expect( speak ).toHaveBeenCalledWith( 'Added to your order. Order total: EGP 400.00' );
} );

test( 'a variation chosen for an offer that is not in the order is not announced', () => {
	load( false );

	fireEvent.change( document.querySelector( '.scfe-order-bump__choice' ), { target: { value: '23' } } );
	redraw( false, 'EGP 250.00' );

	expect( speak ).not.toHaveBeenCalled();
} );

test( 'a redraw the shopper did not cause through the offer says nothing', () => {
	load( false );

	redraw( false, 'EGP 250.00' );

	expect( speak ).not.toHaveBeenCalled();
} );

test( 'an answer is announced once, not again at the next redraw', () => {
	load( false );

	fireEvent.click( box() );
	redraw( true, 'EGP 370.00' );
	redraw( true, 'EGP 390.00' );

	expect( speak ).toHaveBeenCalledTimes( 1 );
} );

test( 'the keyboard goes back to the redrawn control the shopper used', () => {
	load( false );
	box().focus();

	fireEvent.click( box() );
	redraw( true, 'EGP 370.00' );

	expect( document.activeElement ).toBe( box() );
} );

test( 'the keyboard is left alone when the shopper has moved on', () => {
	load( false );

	fireEvent.click( box() );
	document.getElementById( 'billing_first_name' ).focus();
	redraw( true, 'EGP 370.00' );

	expect( document.activeElement ).toBe( document.getElementById( 'billing_first_name' ) );
} );

test( 'the keyboard still goes back when the page has no announcer', () => {
	load( false );
	delete window.wp;
	box().focus();

	fireEvent.click( box() );
	redraw( true, 'EGP 370.00' );

	expect( document.activeElement ).toBe( box() );
} );

test( 'the script does nothing without its words', () => {
	load( false );
	delete window.scfeOrderBumpMessages;
	updated = null;

	jest.isolateModules( () => require( SCRIPT ) );

	expect( updated ).toBeNull();
} );
