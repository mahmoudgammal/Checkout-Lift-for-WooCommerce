/**
 * Order bump on the classic checkout.
 *
 * WooCommerce redraws the order review after every answer, the offer
 * included, so the control the shopper used is replaced by a new one. This
 * script puts the keyboard back on that control when nothing else took the
 * focus, and tells a screen reader what the answer did: the offer went in or
 * out, and the order's new total. It says nothing when the order did not
 * follow the answer; WooCommerce shows its own message then.
 *
 * @package SimpleCheckoutFieldsEditor
 */

( function () {
	var $ = window.jQuery;
	var messages = window.scfeOrderBumpMessages;

	if ( ! $ || ! messages ) {
		return;
	}

	// The answer WooCommerce is working on; null when none is.
	var answer = null;

	function total() {
		var amount = document.querySelector( '.woocommerce-checkout-review-order-table .order-total .amount' );

		return amount ? amount.textContent.replace( /\s+/g, ' ' ).trim() : '';
	}

	document.addEventListener( 'change', function ( event ) {
		var offer = event.target && event.target.closest ? event.target.closest( '.scfe-order-bump' ) : null;
		var box = offer ? offer.querySelector( '.scfe-order-bump__input' ) : null;

		if ( box ) {
			answer = { box: box.id, control: event.target.name, wanted: box.checked, toggled: event.target === box };
		}
	} );

	// WooCommerce announces a redrawn order review through jQuery only.
	$( document.body ).on( 'updated_checkout', function () {
		var was = answer;
		var speak = window.wp && window.wp.a11y && window.wp.a11y.speak;

		answer = null;

		if ( ! was ) {
			return;
		}

		var box = document.getElementById( was.box );
		var control = document.getElementsByName( was.control )[ 0 ];

		// The control that had the focus is gone; the shopper may have moved on since.
		if ( control && ( ! document.activeElement || document.activeElement === document.body ) ) {
			control.focus();
		}

		// A choice made for an offer that is not in the order changes no total.
		if ( ! speak || ! box || box.checked !== was.wanted || ( ! was.wanted && ! was.toggled ) ) {
			return;
		}

		speak( ( was.wanted ? messages.added : messages.removed ).replace( '%s', total() ) );
	} );
} )();
