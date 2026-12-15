/**
 * The friction script's two reports that both checkouts send: a return to a
 * field, and where the visit came from.
 *
 * A plain script, so each case sets up the page and the globals it reads,
 * then loads it the way a browser would.
 *
 * @package SimpleCheckoutFieldsEditor
 */

const SCRIPT = '../../../checkout-lift-for-woocommerce/assets/js/checkout-friction.js';

const CLASSIC_PAGE =
	'<form class="checkout woocommerce-checkout">' +
	'<input type="text" name="billing_first_name" id="billing_first_name" value="">' +
	'<input type="text" name="billing_city" id="billing_city" value="">' +
	'<input type="checkbox" name="terms" id="terms" value="on">' +
	'<input type="password" name="account_password" id="account_password" value="">' +
	'<div id="payment"><input type="text" name="card_holder" id="card_holder" value=""></div>' +
	'</form>' +
	'<input type="text" name="s" id="search" value="">';

const BLOCK_PAGE =
	'<div class="wc-block-checkout">' +
	'<input type="email" id="email" value="">' +
	'<input type="text" id="shipping-first_name" value="">' +
	'<input type="text" id="shipping-scfe-custom-amv1sv9sh" value="">' +
	'<input type="text" id="coupon-code" value="">' +
	'</div>';

let listeners = [];

/**
 * Load the script on a page, keeping what it listens to so the next case
 * starts without it.
 *
 * @param {string} page   Page markup.
 * @param {Object} config Page data the server gives the script.
 */
function load( page, config ) {
	document.body.innerHTML = page;
	window.scfe_friction = { endpoint: 'https://shop.test/wp-json/scfe/v1/checkout-events', nonce: 'n', fieldLimit: 3, ...config };

	const listen = jest.spyOn( document, 'addEventListener' );

	jest.isolateModules( () => require( SCRIPT ) );
	listeners = listen.mock.calls.map( ( call ) => [ call[ 0 ], call[ 1 ] ] );
	listen.mockRestore();
}

/**
 * Bodies of the requests sent so far.
 *
 * @return {Array<Object>} Request bodies.
 */
function sent() {
	return global.fetch.mock.calls.map( ( call ) => JSON.parse( call[ 1 ].body ) );
}

/**
 * Let pending timers and promise callbacks run.
 *
 * @param {number} ms Milliseconds to advance.
 */
async function advance( ms ) {
	jest.advanceTimersByTime( ms );
	await Promise.resolve();
	await Promise.resolve();
	await Promise.resolve();
}

/**
 * Go into a field, type, and leave it.
 *
 * @param {string} id    Element id.
 * @param {string} value What the field holds when it is left.
 */
function fillAndLeave( id, value ) {
	const field = document.getElementById( id );

	field.focus();
	field.value = value;
	field.blur();
}

/**
 * WooCommerce's order attribution, answering the given values.
 *
 * @param {Object} values Attribution values by field name.
 */
function attributionAnswers( values ) {
	window.wc_order_attribution = { getAttributionData: () => values };
}

beforeEach( () => {
	jest.useFakeTimers();
	delete window.wp;
	delete window.wc_order_attribution;
	global.fetch = jest.fn( () => Promise.resolve( { status: 200 } ) );
} );

afterEach( () => {
	listeners.forEach( ( [ type, listener ] ) => document.removeEventListener( type, listener ) );
	listeners = [];
	jest.useRealTimers();
	delete window.scfe_friction;
	delete window.wc_order_attribution;
} );

test( 'going back into a field left filled in sends its key and never what it holds', async () => {
	load( CLASSIC_PAGE, { checkout: 'classic' } );

	fillAndLeave( 'billing_first_name', 'Mona Example' );
	fillAndLeave( 'billing_city', '' );
	document.getElementById( 'billing_city' ).focus();
	document.getElementById( 'billing_first_name' ).focus();
	await advance( 0 );

	expect( sent() ).toEqual( [ { events: [ { event: 'field_returned', subject: 'billing_first_name', reason: '' } ] } ] );
	expect( global.fetch.mock.calls[ 0 ][ 1 ].body ).not.toContain( 'Mona' );
	expect( global.fetch.mock.calls[ 0 ][ 1 ].headers[ 'X-WP-Nonce' ] ).toBe( 'n' );
} );

test( 'a field is reported at most as often as the server keeps it', async () => {
	load( CLASSIC_PAGE, { checkout: 'classic' } );

	for ( let visit = 0; visit < 6; visit++ ) {
		fillAndLeave( 'billing_first_name', 'Mona' );
	}
	await advance( 0 );

	expect( sent() ).toEqual( [ { events: Array( 3 ).fill( { event: 'field_returned', subject: 'billing_first_name', reason: '' } ) } ] );
} );

test( 'a window that loses focus has not left its field', async () => {
	load( CLASSIC_PAGE, { checkout: 'classic' } );

	const field = document.getElementById( 'billing_first_name' );

	field.focus();
	field.value = 'Mona';
	// The field stays the active element while another window is in front.
	field.dispatchEvent( new window.FocusEvent( 'focusout', { bubbles: true } ) );
	field.dispatchEvent( new window.FocusEvent( 'focusin', { bubbles: true } ) );
	await advance( 3000 );

	expect( global.fetch ).not.toHaveBeenCalled();
} );

test.each( [
	[ 'a tick box', 'terms' ],
	[ 'a password', 'account_password' ],
	[ 'a gateway input in the payment box', 'card_holder' ],
	[ 'an input outside the checkout form', 'search' ],
] )( 'on the classic checkout %s is not a field to return to', async ( unused, id ) => {
	load( CLASSIC_PAGE, { checkout: 'classic' } );

	fillAndLeave( id, 'something' );
	document.getElementById( id ).focus();
	await advance( 3000 );

	expect( global.fetch ).not.toHaveBeenCalled();
} );

test.each( [
	[ 'email', 'billing_email' ],
	[ 'shipping-first_name', 'shipping_first_name' ],
	[ 'shipping-scfe-custom-amv1sv9sh', 'shipping_scfe/custom-amv1sv9sh' ],
] )( 'on the block checkout the input %s is reported as %s', async ( id, subject ) => {
	window.wp = { data: { select: () => null, subscribe: () => {} } };
	load( BLOCK_PAGE, { checkout: 'block' } );

	fillAndLeave( id, 'something' );
	document.getElementById( id ).focus();
	await advance( 0 );

	expect( sent() ).toEqual( [ { events: [ { event: 'field_returned', subject, reason: '' } ] } ] );
} );

test( 'on the block checkout an input that is not an address field is not reported', async () => {
	window.wp = { data: { select: () => null, subscribe: () => {} } };
	load( BLOCK_PAGE, { checkout: 'block' } );

	fillAndLeave( 'coupon-code', 'SAVE10' );
	document.getElementById( 'coupon-code' ).focus();
	await advance( 3000 );

	expect( global.fetch ).not.toHaveBeenCalled();
} );

test( 'the source WooCommerce answers is sent once, cut to what the server keeps', async () => {
	attributionAnswers( { source_type: 'utm', utm_source: 'newsletter', utm_campaign: 'c'.repeat( 150 ), utm_medium: 'email', referrer: 'https://mail.test/' } );
	load( CLASSIC_PAGE, { checkout: 'classic', source: true } );
	await advance( 0 );

	fillAndLeave( 'billing_first_name', 'Mona' );
	document.getElementById( 'billing_first_name' ).focus();
	await advance( 2200 );

	expect( sent() ).toEqual( [
		{ source: { source_type: 'utm', source: 'newsletter', campaign: 'c'.repeat( 100 ) } },
		{ events: [ { event: 'field_returned', subject: 'billing_first_name', reason: '' } ] },
	] );
} );

test.each( [
	[ 'order attribution is off, so its script is absent', undefined, true ],
	[ 'the visitor has not allowed tracking, so it answers nulls', { source_type: null, utm_source: null, utm_campaign: null }, true ],
	[ 'nothing on the server keeps the source', { source_type: 'organic', utm_source: 'google', utm_campaign: '(none)' }, false ],
] )( 'no source is sent when %s', async ( unused, values, kept ) => {
	if ( values ) {
		attributionAnswers( values );
	}

	load( CLASSIC_PAGE, { checkout: 'classic', source: kept } );
	fillAndLeave( 'billing_first_name', 'Mona' );
	document.getElementById( 'billing_first_name' ).focus();
	await advance( 0 );

	expect( sent() ).toEqual( [ { events: [ { event: 'field_returned', subject: 'billing_first_name', reason: '' } ] } ] );
} );

test( 'a source allowed after the page loaded goes with the next event', async () => {
	attributionAnswers( { source_type: null, utm_source: null, utm_campaign: null } );
	load( CLASSIC_PAGE, { checkout: 'classic', source: true } );
	await advance( 0 );
	attributionAnswers( { source_type: 'typein', utm_source: '(direct)', utm_campaign: '(none)' } );

	fillAndLeave( 'billing_first_name', 'Mona' );
	document.getElementById( 'billing_first_name' ).focus();
	await advance( 0 );

	expect( sent() ).toEqual( [
		{
			events: [ { event: 'field_returned', subject: 'billing_first_name', reason: '' } ],
			source: { source_type: 'typein', source: '(direct)', campaign: '(none)' },
		},
	] );
} );

test( 'a refused request sends its source again', async () => {
	global.fetch.mockImplementationOnce( () => Promise.resolve( { status: 429 } ) );
	attributionAnswers( { source_type: 'organic', utm_source: 'google', utm_campaign: '(none)' } );
	load( CLASSIC_PAGE, { checkout: 'classic', source: true } );
	await advance( 0 );
	await advance( 2200 );

	expect( sent() ).toEqual( Array( 2 ).fill( { source: { source_type: 'organic', source: 'google', campaign: '(none)' } } ) );
} );
