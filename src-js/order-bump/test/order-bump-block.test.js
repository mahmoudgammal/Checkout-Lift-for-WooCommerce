/**
 * The Checkout block order bump script.
 *
 * A plain script, so each case sets up the globals it reads (WooCommerce's
 * checkout registry and the cart store), loads it the way a browser would,
 * and renders the component it registered.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import * as React from 'react';
import { act, fireEvent, render, screen } from '@testing-library/react';

const SCRIPT = '../../../checkout-lift-for-woocommerce/assets/js/order-bump-block.js';

const OFFER = {
	id: 'main',
	accepted: false,
	title: 'Mug',
	description: 'Ships with your order.',
	price: '<span class="amount">EGP120.00</span>',
	image: '<img src="mug.jpg" alt="">',
};

let cart;
let registered;
let update;
let settle;

/**
 * Install the globals and load the script.
 *
 * @param {Object|null|Array} offer The bump in the cart response: one offer,
 *                                  a list of offers, or null for no extension data.
 */
function load( offer ) {
	const offers = Array.isArray( offer ) ? offer : [ offer ];

	cart = { extensions: offer ? { 'checkout-lift-order-bump': { offers } } : {} };
	registered = [];
	update = jest.fn(
		() =>
			new Promise( ( resolve, reject ) => {
				settle = { resolve, reject };
			} )
	);

	window.wc = {
		blocksCheckout: {
			registerCheckoutBlock: ( block ) => registered.push( block ),
			extensionCartUpdate: update,
		},
	};
	window.wp = {
		element: React,
		data: {
			useSelect: ( mapSelect ) => mapSelect( ( name ) => ( 'wc/store/cart' === name ? { getCartData: () => cart } : null ) ),
		},
	};

	jest.isolateModules( () => require( SCRIPT ) );
}

/**
 * Render the registered block.
 *
 * @return {Object} Testing Library's render result.
 */
function draw() {
	return render( React.createElement( registered[ 0 ].component ) );
}

afterEach( () => {
	delete window.wc;
	delete window.wp;
} );

test( 'the block is registered once, for the checkout fields area', () => {
	load( OFFER );

	expect( registered ).toHaveLength( 1 );
	expect( registered[ 0 ].metadata ).toEqual( { name: 'checkout-lift/order-bump', parent: [ 'woocommerce/checkout-fields-block' ] } );
	expect( registered[ 0 ].force ).toBeUndefined();
} );

test( 'nothing is registered without the checkout registry', () => {
	load( OFFER );
	registered = [];
	delete window.wc.blocksCheckout;

	jest.isolateModules( () => require( SCRIPT ) );

	expect( registered ).toHaveLength( 0 );
} );

test( 'the offer is drawn unticked with its title, price, image and description', () => {
	load( OFFER );
	const { container } = draw();

	expect( screen.getByRole( 'checkbox' ).checked ).toBe( false );
	expect( screen.getByLabelText( /Mug/ ) ).toBe( screen.getByRole( 'checkbox' ) );
	expect( container.querySelector( '.scfe-order-bump__title' ).textContent ).toBe( 'Mug' );
	expect( container.querySelector( '.scfe-order-bump__price .amount' ).textContent ).toBe( 'EGP120.00' );
	expect( container.querySelector( '.scfe-order-bump__image img' ).getAttribute( 'src' ) ).toBe( 'mug.jpg' );
	expect( container.querySelector( '.scfe-order-bump__description' ).textContent ).toBe( 'Ships with your order.' );
} );

test( 'a bump already in the cart is drawn ticked', () => {
	load( { ...OFFER, accepted: true } );
	draw();

	expect( screen.getByRole( 'checkbox' ).checked ).toBe( true );
} );

test.each( [
	[ 'the cart carries no offer', null ],
	[ 'the shopper is shown no offer', [] ],
] )( 'nothing is drawn when %s', ( name, offer ) => {
	load( offer );

	expect( draw().container.innerHTML ).toBe( '' );
} );

test( 'no image and no description are drawn when the offer has none', () => {
	load( { ...OFFER, image: '', description: '' } );
	const { container } = draw();

	expect( container.querySelector( '.scfe-order-bump__image' ) ).toBeNull();
	expect( container.querySelector( '.scfe-order-bump__description' ) ).toBeNull();
} );

test( 'markup in the title and description is shown as text', () => {
	load( { ...OFFER, title: '<b>Mug</b>', description: '<i>new</i>' } );
	const { container } = draw();

	expect( container.querySelector( '.scfe-order-bump__title' ).innerHTML ).toBe( '&lt;b&gt;Mug&lt;/b&gt;' );
	expect( container.querySelector( '.scfe-order-bump__description' ).innerHTML ).toBe( '&lt;i&gt;new&lt;/i&gt;' );
} );

test( 'ticking sends only a yes, and the box waits for the cart', async () => {
	load( OFFER );
	const { rerender } = draw();

	fireEvent.click( screen.getByRole( 'checkbox' ) );

	expect( update ).toHaveBeenCalledTimes( 1 );
	expect( update ).toHaveBeenCalledWith( { namespace: 'checkout-lift-order-bump', data: { id: 'main', accepted: true } } );
	expect( screen.getByRole( 'checkbox' ).checked ).toBe( true );
	expect( screen.getByRole( 'checkbox' ).disabled ).toBe( true );

	cart = { extensions: { 'checkout-lift-order-bump': { offers: [ { ...OFFER, accepted: true } ] } } };
	await act( async () => settle.resolve() );
	rerender( React.createElement( registered[ 0 ].component ) );

	expect( screen.getByRole( 'checkbox' ).checked ).toBe( true );
	expect( screen.getByRole( 'checkbox' ).disabled ).toBe( false );
} );

test( 'unticking sends only a no', () => {
	load( { ...OFFER, accepted: true } );
	draw();

	fireEvent.click( screen.getByRole( 'checkbox' ) );

	expect( update ).toHaveBeenCalledWith( { namespace: 'checkout-lift-order-bump', data: { id: 'main', accepted: false } } );
} );

test( 'a refused update puts the box back to what the cart says', async () => {
	load( OFFER );
	draw();

	fireEvent.click( screen.getByRole( 'checkbox' ) );
	await act( async () => settle.reject( new Error( 'refused' ) ) );

	expect( screen.getByRole( 'checkbox' ).checked ).toBe( false );
	expect( screen.getByRole( 'checkbox' ).disabled ).toBe( false );
} );

const SHIRT = {
	...OFFER,
	title: 'Shirt',
	price: '<span class="amount">EGP150.00</span>',
	choices: [
		{ id: 22, label: 'Medium', price: '<span class="amount">EGP150.00</span>' },
		{ id: 23, label: 'Large', price: '<span class="amount">EGP180.00</span>' },
	],
	selected: 22,
};

test( 'a product without variations is drawn without a list', () => {
	load( { ...OFFER, choices: [], selected: 0 } );
	draw();

	expect( screen.queryByRole( 'combobox' ) ).toBeNull();
} );

test( 'a variable product is drawn with its variations, on the one the server names', () => {
	load( SHIRT );
	const { container } = draw();

	expect( screen.getByRole( 'combobox', { name: 'Shirt' } ).value ).toBe( '22' );
	expect( screen.getAllByRole( 'option' ).map( ( option ) => option.textContent ) ).toEqual( [ 'Medium', 'Large' ] );
	expect( container.querySelector( '.scfe-order-bump__price .amount' ).textContent ).toBe( 'EGP150.00' );
	expect( screen.getByRole( 'checkbox' ).checked ).toBe( false );
} );

test( 'choosing a variation on an unticked offer shows its price and sends nothing', () => {
	load( SHIRT );
	const { container } = draw();

	fireEvent.change( screen.getByRole( 'combobox' ), { target: { value: '23' } } );

	expect( update ).not.toHaveBeenCalled();
	expect( screen.getByRole( 'combobox' ).value ).toBe( '23' );
	expect( container.querySelector( '.scfe-order-bump__price .amount' ).textContent ).toBe( 'EGP180.00' );
} );

test( 'ticking sends the yes with the variation chosen', () => {
	load( SHIRT );
	draw();

	fireEvent.change( screen.getByRole( 'combobox' ), { target: { value: '23' } } );
	fireEvent.click( screen.getByRole( 'checkbox' ) );

	expect( update ).toHaveBeenCalledTimes( 1 );
	expect( update ).toHaveBeenCalledWith( { namespace: 'checkout-lift-order-bump', data: { id: 'main', accepted: true, variation: 23 } } );
	expect( screen.getByRole( 'combobox' ).disabled ).toBe( true );
} );

test( 'choosing another variation of an accepted bump sends the yes again with it', () => {
	load( { ...SHIRT, accepted: true } );
	draw();

	fireEvent.change( screen.getByRole( 'combobox' ), { target: { value: '23' } } );

	expect( update ).toHaveBeenCalledTimes( 1 );
	expect( update ).toHaveBeenCalledWith( { namespace: 'checkout-lift-order-bump', data: { id: 'main', accepted: true, variation: 23 } } );
} );
const CAP = {
	...OFFER,
	title: 'Cap',
	choices: [
		{ id: 30, label: 'Red', price: '<span class="amount">EGP120.00</span>', open: [] },
		{
			id: 31,
			label: 'Size',
			price: '<span class="amount">EGP130.00</span>',
			open: [
				{
					key: 'attribute_size',
					label: 'Size',
					options: [
						{ value: 'small', label: 'Small' },
						{ value: 'large', label: 'Large' },
					],
				},
			],
		},
	],
	selected: 31,
	values: { attribute_size: 'large' },
};

test( 'a variation open to any value is drawn with a list of its values, on the one the server names', () => {
	load( CAP );
	draw();

	const size = screen.getByRole( 'combobox', { name: 'Size' } );

	expect( size.value ).toBe( 'large' );
	expect( Array.from( size.options ).map( ( option ) => option.textContent ) ).toEqual( [ 'Small', 'Large' ] );
} );

test( 'a variation without open attributes is drawn without a list of values and sends none', () => {
	load( { ...CAP, selected: 30, values: {} } );
	draw();

	expect( screen.queryByRole( 'combobox', { name: 'Size' } ) ).toBeNull();

	fireEvent.click( screen.getByRole( 'checkbox' ) );

	expect( update ).toHaveBeenCalledWith( { namespace: 'checkout-lift-order-bump', data: { id: 'main', accepted: true, variation: 30 } } );
} );

test( 'ticking sends the yes with the value chosen for the open attribute', () => {
	load( CAP );
	draw();

	fireEvent.change( screen.getByRole( 'combobox', { name: 'Size' } ), { target: { value: 'small' } } );

	expect( update ).not.toHaveBeenCalled();

	fireEvent.click( screen.getByRole( 'checkbox' ) );

	expect( update ).toHaveBeenCalledWith( {
		namespace: 'checkout-lift-order-bump',
		data: { id: 'main', accepted: true, variation: 31, attributes: { attribute_size: 'small' } },
	} );
	expect( screen.getByRole( 'combobox', { name: 'Size' } ).disabled ).toBe( true );
} );

test( 'choosing another value of an accepted bump sends the yes again with it', () => {
	load( { ...CAP, accepted: true } );
	draw();

	fireEvent.change( screen.getByRole( 'combobox', { name: 'Size' } ), { target: { value: 'small' } } );

	expect( update ).toHaveBeenCalledTimes( 1 );
	expect( update ).toHaveBeenCalledWith( {
		namespace: 'checkout-lift-order-bump',
		data: { id: 'main', accepted: true, variation: 31, attributes: { attribute_size: 'small' } },
	} );
} );

test( 'choosing the open variation of an accepted bump sends its first value', () => {
	load( { ...CAP, accepted: true, selected: 30, values: {} } );
	draw();

	fireEvent.change( screen.getByRole( 'combobox', { name: 'Cap' } ), { target: { value: '31' } } );

	expect( update ).toHaveBeenCalledWith( {
		namespace: 'checkout-lift-order-bump',
		data: { id: 'main', accepted: true, variation: 31, attributes: { attribute_size: 'small' } },
	} );
} );

test( 'each offer the cart lists is drawn, and ticking one sends its id', () => {
	load( [ OFFER, { ...OFFER, id: 'pen', title: 'Pen' } ] );
	draw();

	const boxes = screen.getAllByRole( 'checkbox' );

	expect( boxes ).toHaveLength( 2 );
	expect( screen.getByLabelText( /Pen/ ) ).toBe( boxes[ 1 ] );
	expect( boxes[ 0 ].id ).not.toBe( boxes[ 1 ].id );

	fireEvent.click( boxes[ 1 ] );

	expect( update ).toHaveBeenCalledWith( { namespace: 'checkout-lift-order-bump', data: { id: 'pen', accepted: true } } );
	expect( boxes[ 0 ].disabled ).toBe( false );
} );
