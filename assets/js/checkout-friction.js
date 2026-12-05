/**
 * Checkout block friction events that only the browser sees.
 *
 * The Checkout block checks most fields in the browser and, when one fails,
 * never sends the order. This script reports, to the plugin's own route:
 *
 * - the payment method chosen, when it changes;
 * - the shipping rate shown as chosen for the first package, when it changes.
 *   The server records a rate the shopper picks; the one already selected
 *   when checkout opens reaches it only from here, as the classic checkout
 *   posts it with its first refresh;
 * - Place order pressed when the block stopped it, with the field ids that
 *   showed an error, and whether each field was empty (`required`) or not
 *   (`invalid`). Field values are never read beyond being empty or not, and
 *   never sent.
 *
 * When the block lets the order through, the server records Place order and
 * any refusal itself, so nothing is sent here for it.
 *
 * Requests are spaced at least two seconds apart, the route's per-session
 * limit; events wait in a queue and go in batches of up to ten.
 *
 * @package SimpleCheckoutFieldsEditor
 */

( function () {
	var config = window.scfe_friction;

	if ( ! config || ! window.wp || ! window.wp.data || ! window.wp.data.select || ! window.wp.data.subscribe || ! window.fetch ) {
		return;
	}

	var SPACING = 2100;
	var BATCH = 10;
	var queue = [];
	var timer = null;
	var lastSent = 0;
	var lastPayment = '';
	var lastShipping = '';
	var lastStatus = '';
	var stopped = false;

	function store( name ) {
		try {
			return window.wp.data.select( name ) || null;
		} catch ( error ) {
			return null;
		}
	}

	function schedule() {
		if ( timer || ! queue.length ) {
			return;
		}

		timer = window.setTimeout( flush, Math.max( 0, SPACING - ( Date.now() - lastSent ) ) );
	}

	function flush() {
		var batch = queue.splice( 0, BATCH );

		timer = null;
		lastSent = Date.now();

		window
			.fetch( config.endpoint, {
				method: 'POST',
				credentials: 'same-origin',
				keepalive: true,
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
				body: JSON.stringify( { events: batch } ),
			} )
			.then( function ( response ) {
				if ( 429 === response.status ) {
					queue = batch.concat( queue );
				}
			} )
			.catch( function () {} )
			.then( schedule );
	}

	function add( event ) {
		queue.push( event );
		schedule();
	}

	// The block's input for a field id: `shipping_first_name` is
	// `shipping-first_name`, `shipping_scfe/x` is `shipping-scfe-x`; the
	// email has no id of that form.
	function input( id ) {
		var element = document.getElementById( id.replace( '_', '-' ).replace( /\//g, '-' ) );

		if ( ! element && 'billing_email' === id ) {
			element = document.querySelector( '.wc-block-checkout input[type="email"]' );
		}

		return element;
	}

	function reason( id ) {
		var element = input( id );

		if ( ! element || 'string' !== typeof element.value ) {
			return 'other';
		}

		return '' === element.value.trim() ? 'required' : 'invalid';
	}

	function shownErrors() {
		var validation = store( 'wc/store/validation' );
		var errors = validation && validation.getValidationErrors ? validation.getValidationErrors() || {} : {};

		return Object.keys( errors ).filter( function ( id ) {
			return errors[ id ] && ! errors[ id ].hidden;
		} );
	}

	function watchPayment() {
		var payment = store( 'wc/store/payment' );
		var method = payment && payment.getActivePaymentMethod ? payment.getActivePaymentMethod() : '';

		if ( 'string' === typeof method && '' !== method && method !== lastPayment ) {
			lastPayment = method;
			add( { event: 'payment_chosen', subject: method, reason: '' } );
		}
	}

	function chosenRate() {
		var cart = store( 'wc/store/cart' );
		var packages = cart && cart.getShippingRates ? cart.getShippingRates() || [] : [];
		var rates = packages[ 0 ] && packages[ 0 ].shipping_rates ? packages[ 0 ].shipping_rates : [];
		var chosen = rates.filter( function ( rate ) {
			return rate && rate.selected;
		} )[ 0 ];

		return chosen && 'string' === typeof chosen.rate_id ? chosen.rate_id : '';
	}

	function watchShipping() {
		var rate = chosenRate();

		if ( '' !== rate && rate.length <= 64 && rate !== lastShipping ) {
			lastShipping = rate;
			add( { event: 'shipping_chosen', subject: rate, reason: '' } );
		}
	}

	// The block goes from `before_processing` straight back to `idle` when it
	// stops Place order itself; when it lets the order through it goes on to
	// `processing`. The errors become visible in a later store update than the
	// status, so a stopped press waits for them.
	function watchPlaceOrder() {
		var checkout = store( 'wc/store/checkout' );
		var status = checkout && checkout.getCheckoutStatus ? checkout.getCheckoutStatus() : '';
		var errors;

		if ( 'before_processing' === status ) {
			stopped = false;
		} else if ( 'before_processing' === lastStatus && 'idle' === status ) {
			stopped = true;
		}

		if ( stopped ) {
			errors = shownErrors();

			// No request will tell the server about this press.
			if ( errors.length ) {
				stopped = false;
				add( { event: 'place_pressed', subject: '', reason: '' } );
				errors.forEach( function ( id ) {
					add( { event: 'validation_failed', subject: id.slice( 0, 64 ), reason: reason( id ) } );
				} );
			}
		}

		if ( status ) {
			lastStatus = status;
		}
	}

	window.wp.data.subscribe( function () {
		watchPayment();
		watchShipping();
		watchPlaceOrder();
	} );
}() );
