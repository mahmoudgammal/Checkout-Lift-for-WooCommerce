/**
 * The Checkout block friction script.
 *
 * A plain script, so each case sets up the page, the data stores and the
 * globals it reads, then loads it the way a browser would.
 *
 * @package SimpleCheckoutFieldsEditor
 */

const SCRIPT = '../../../checkout-lift-for-woocommerce/assets/js/checkout-friction.js';

let subscribers = [];
let state;

/**
 * Install the block's data stores over a mutable state.
 */
function installStores() {
	subscribers = [];
	state = { payment: 'cod', status: 'idle', errors: {} };

	window.wp = {
		data: {
			select: ( name ) =>
				( {
					'wc/store/payment': { getActivePaymentMethod: () => state.payment },
					'wc/store/checkout': { getCheckoutStatus: () => state.status },
					'wc/store/validation': { getValidationErrors: () => state.errors },
				} )[ name ] || null,
			subscribe: ( callback ) => subscribers.push( callback ),
		},
	};
}

/**
 * Tell the script the stores changed.
 */
function notify() {
	subscribers.forEach( ( callback ) => callback() );
}

/**
 * Bodies of the requests sent so far.
 *
 * @return {Array<Array<Object>>} Events of each request.
 */
function sent() {
	return global.fetch.mock.calls.map( ( call ) => JSON.parse( call[ 1 ].body ).events );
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
 * Press Place order and let the block stop it, as the block does: back to
 * `idle` first, then the errors shown in a later update.
 *
 * @param {Array<string>} ids Field ids that show an error.
 */
function pressAndStop( ids ) {
	state.status = 'before_processing';
	notify();
	state.status = 'idle';
	notify();
	state.errors = Object.fromEntries( ids.map( ( id ) => [ id, { message: 'Please enter a valid value', hidden: false } ] ) );
	notify();
	notify();
}

beforeEach( () => {
	jest.useFakeTimers();
	installStores();
	window.scfe_friction = { endpoint: 'https://shop.test/wp-json/scfe/v1/checkout-events', nonce: 'n' };
	global.fetch = jest.fn( () => Promise.resolve( { status: 200 } ) );
	document.body.innerHTML =
		'<div class="wc-block-checkout">' +
		'<input id="shipping-first_name" value="">' +
		'<input id="shipping-city" value="Cairo">' +
		'<input id="shipping-scfe-custom-amv1sv9sh" value="12">' +
		'<input type="email" id="email" value="">' +
		'</div>';
	jest.isolateModules( () => require( SCRIPT ) );
} );

afterEach( () => {
	jest.useRealTimers();
	delete window.scfe_friction;
} );

test( 'the payment method is sent once, and again when it changes', async () => {
	notify();
	notify();
	await advance( 0 );
	state.payment = 'bacs';
	notify();
	await advance( 2200 );

	expect( sent() ).toEqual( [
		[ { event: 'payment_chosen', subject: 'cod', reason: '' } ],
		[ { event: 'payment_chosen', subject: 'bacs', reason: '' } ],
	] );
	expect( global.fetch.mock.calls[ 0 ][ 1 ].headers[ 'X-WP-Nonce' ] ).toBe( 'n' );
} );

test( 'Place order stopped in the browser sends the press and each field, empty or not, without values', async () => {
	state.payment = '';
	pressAndStop( [ 'shipping_first_name', 'shipping_city', 'shipping_scfe/custom-amv1sv9sh', 'billing_email', 'contact_unknown' ] );
	await advance( 0 );

	expect( sent() ).toEqual( [
		[
			{ event: 'place_pressed', subject: '', reason: '' },
			{ event: 'validation_failed', subject: 'shipping_first_name', reason: 'required' },
			{ event: 'validation_failed', subject: 'shipping_city', reason: 'invalid' },
			{ event: 'validation_failed', subject: 'shipping_scfe/custom-amv1sv9sh', reason: 'invalid' },
			{ event: 'validation_failed', subject: 'billing_email', reason: 'required' },
			{ event: 'validation_failed', subject: 'contact_unknown', reason: 'other' },
		],
	] );
	expect( global.fetch.mock.calls[ 0 ][ 1 ].body ).not.toContain( 'Cairo' );
} );

test( 'more errors than one request carries go in the following requests', async () => {
	state.payment = '';
	pressAndStop( Array.from( { length: 12 }, ( unused, index ) => 'billing_field_' + index ) );
	await advance( 0 );
	await advance( 2200 );

	expect( sent().map( ( events ) => events.length ) ).toEqual( [ 10, 3 ] );
} );

test( 'Place order that the block lets through sends nothing: the server records it', async () => {
	state.payment = '';
	state.status = 'before_processing';
	notify();
	state.status = 'processing';
	notify();
	await advance( 3000 );

	expect( global.fetch ).not.toHaveBeenCalled();
} );

test( 'errors that are still hidden are not failures', async () => {
	state.payment = '';
	state.errors = { shipping_first_name: { message: 'x', hidden: true } };
	state.status = 'before_processing';
	notify();
	state.status = 'idle';
	notify();
	await advance( 3000 );

	expect( global.fetch ).not.toHaveBeenCalled();
} );

test( 'a refused request is sent again after the spacing, and requests are spaced two seconds apart', async () => {
	global.fetch.mockImplementationOnce( () => Promise.resolve( { status: 429 } ) );
	notify();
	await advance( 0 );
	expect( global.fetch ).toHaveBeenCalledTimes( 1 );

	await advance( 1000 );
	expect( global.fetch ).toHaveBeenCalledTimes( 1 );

	await advance( 1200 );
	expect( sent() ).toEqual( [
		[ { event: 'payment_chosen', subject: 'cod', reason: '' } ],
		[ { event: 'payment_chosen', subject: 'cod', reason: '' } ],
	] );
} );

test( 'without the page data or the data stores the script does nothing', () => {
	delete window.scfe_friction;
	installStores();
	jest.isolateModules( () => require( SCRIPT ) );

	expect( subscribers ).toHaveLength( 0 );
} );
