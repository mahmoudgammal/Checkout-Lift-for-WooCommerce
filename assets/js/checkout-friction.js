/**
 * Checkout friction events that only the browser sees.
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
 * On both checkouts it also reports:
 *
 * - a return to a field: the shopper left it filled in and went back into
 *   it. Only the field's key is sent, at most a few times a field; the value
 *   is read no further than being empty or not, and never sent;
 * - once a page, when something on the server keeps it, where the visit came
 *   from: the source type, source and campaign WooCommerce's order
 *   attribution answers through `wc_order_attribution.getAttributionData()`.
 *   When that feature is off, or the visitor has not allowed it, it answers
 *   nothing and nothing is sent. This script reads no cookie and stores
 *   nothing in the browser.
 *
 * The classic checkout gets only those two: its other events are recorded
 * by the server.
 *
 * Requests are spaced at least two seconds apart, the route's per-session
 * limit; events wait in a queue and go in batches of up to ten.
 *
 * @package SimpleCheckoutFieldsEditor
 */

( function () {
	var config = window.scfe_friction;
	var classic = !! config && 'classic' === config.checkout;
	var stores = !! window.wp && !! window.wp.data && !! window.wp.data.select && !! window.wp.data.subscribe;

	if ( ! config || ! window.fetch || ( ! classic && ! stores ) ) {
		return;
	}

	var SPACING = 2100;
	var BATCH = 10;
	// The server's pattern for a stored subject.
	var FIELD_KEY = /^[A-Za-z0-9_\-:\/.]{1,64}$/;
	// The block's input for a field: its address group, then the field id.
	var BLOCK_INPUT = /^(billing|shipping|contact|order)-(.+)$/;
	// Inputs whose value is not something the shopper types and corrects.
	var NOT_TYPED = { checkbox: 1, radio: 1, hidden: 1, submit: 1, button: 1, reset: 1, image: 1, file: 1, password: 1 };
	var form = classic ? 'form.checkout' : '.wc-block-checkout';
	var fieldLimit = Number( config.fieldLimit ) || 0;
	var leftFilled = Object.create( null );
	var returns = Object.create( null );
	var pendingSource = null;
	var sourceSent = false;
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
		if ( timer || ( ! queue.length && ! pendingSource ) ) {
			return;
		}

		timer = window.setTimeout( flush, Math.max( 0, SPACING - ( Date.now() - lastSent ) ) );
	}

	function flush() {
		var batch = queue.splice( 0, BATCH );
		var source = pendingSource;
		var body = {};

		timer = null;
		lastSent = Date.now();
		pendingSource = null;

		if ( batch.length ) {
			body.events = batch;
		}

		if ( source ) {
			body.source = source;
			sourceSent = true;
		}

		window
			.fetch( config.endpoint, {
				method: 'POST',
				credentials: 'same-origin',
				keepalive: true,
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
				body: JSON.stringify( body ),
			} )
			.then( function ( response ) {
				if ( 429 === response.status ) {
					queue = batch.concat( queue );
					pendingSource = source || pendingSource;
				}
			} )
			.catch( function () {} )
			.then( schedule );
	}

	function sourceText( value ) {
		return 'string' === typeof value ? value.slice( 0, 100 ) : '';
	}

	// What WooCommerce's order attribution answers for this visit, or null:
	// its script is absent when the feature is off, and answers nulls when
	// the visitor has not allowed tracking.
	function attribution() {
		var api = window.wc_order_attribution;
		var data = api && 'function' === typeof api.getAttributionData ? api.getAttributionData() : null;

		if ( ! data || 'string' !== typeof data.source_type || '' === data.source_type ) {
			return null;
		}

		return { source_type: data.source_type.slice( 0, 32 ), source: sourceText( data.utm_source ), campaign: sourceText( data.utm_campaign ) };
	}

	// Asked again with each event until it answers: consent can come later.
	function queueSource() {
		if ( config.source && ! sourceSent && ! pendingSource ) {
			pendingSource = attribution();
			schedule();
		}
	}

	function add( event ) {
		queue.push( event );
		queueSource();
		schedule();
	}

	// `shipping-first_name` is `shipping_first_name`, `shipping-scfe-x` is
	// `shipping_scfe/x`; the block's email input has no id of that form.
	function blockKey( element ) {
		var parts = BLOCK_INPUT.exec( element.id || '' );

		if ( parts ) {
			return parts[ 1 ] + '_' + parts[ 2 ].replace( '-', '/' );
		}

		return 'email' === element.type ? 'billing_email' : '';
	}

	// The key of a checkout field the shopper types in, or empty. The classic
	// payment box holds the gateway's inputs, not the checkout's fields.
	function fieldKey( element ) {
		var key;

		if ( ! element || ! element.closest || ! /^(INPUT|SELECT|TEXTAREA)$/.test( element.tagName ) || NOT_TYPED[ element.type ] || ! element.closest( form ) ) {
			return '';
		}

		if ( classic && element.closest( '#payment' ) ) {
			return '';
		}

		key = classic ? element.name || '' : blockKey( element );

		return FIELD_KEY.test( key ) ? key : '';
	}

	// A window that loses focus leaves its field active: that is not leaving it.
	function onLeave( event ) {
		var key = fieldKey( event.target );

		if ( '' !== key && event.target.ownerDocument.activeElement !== event.target ) {
			leftFilled[ key ] = 'string' === typeof event.target.value && '' !== event.target.value.trim();
		}
	}

	function onEnter( event ) {
		var key = fieldKey( event.target );

		if ( '' === key || ! leftFilled[ key ] ) {
			return;
		}

		leftFilled[ key ] = false;
		returns[ key ] = ( returns[ key ] || 0 ) + 1;

		if ( returns[ key ] <= fieldLimit ) {
			add( { event: 'field_returned', subject: key, reason: '' } );
		}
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

	document.addEventListener( 'focusout', onLeave );
	document.addEventListener( 'focusin', onEnter );

	// WooCommerce's script may load after this one; both have run by then.
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', queueSource );
	} else {
		queueSource();
	}

	if ( classic ) {
		return;
	}

	window.wp.data.subscribe( function () {
		watchPayment();
		watchShipping();
		watchPlaceOrder();
	} );
}() );
