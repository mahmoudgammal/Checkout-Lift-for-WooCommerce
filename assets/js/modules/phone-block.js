/**
 * International phone field on the Checkout block.
 *
 * The block renders its phone input with React and offers no way to replace
 * it. Wrapping or moving that input, as intl-tel-input does to the input it
 * is given, would leave React holding a node that is no longer where it put
 * it. So the block's input is left exactly where it is and hidden, and a
 * second input, which this script owns, is added beside it inside the same
 * field wrapper. The flag and dial code live on that second input; every
 * change is written back to the block's input the way typing would, so the
 * block, the Store API and the order all receive the full international
 * number.
 *
 * @package SimpleCheckoutFieldsEditor
 */
( function () {
	'use strict';

	var config = window.scfePhone || {};
	var preferredCountries = [ 'sa', 'eg', 'ae', 'kw', 'qa', 'bh', 'om', 'us', 'gb' ];
	var SOURCE_IDS = [ 'shipping-phone', 'billing-phone' ];
	var SOURCE_CLASS = 'scfe-phone-source';
	var HOLDER_CLASS = 'scfe-phone';
	var fields = [];

	/**
	 * Write a value into the block's input so React treats it as typed.
	 *
	 * @param {HTMLInputElement} source Block input.
	 * @param {string}           value  New value.
	 */
	function writeToSource( source, value ) {
		var setter = Object.getOwnPropertyDescriptor( window.HTMLInputElement.prototype, 'value' ).set;

		setter.call( source, value );
		source.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
	}

	/**
	 * A stored number that states its own country code, in the form the widget reads.
	 *
	 * @param {string} phoneNumber Stored number.
	 * @return {string} `+` number, or an empty string for a national number.
	 */
	function internationalForm( phoneNumber ) {
		var digits = String( phoneNumber || '' ).trim().replace( /[^\d+]/g, '' );

		if ( '+' === digits.charAt( 0 ) ) {
			return digits;
		}

		return '00' === digits.slice( 0, 2 ) ? '+' + digits.slice( 2 ) : '';
	}

	/**
	 * The block's validation store, when the page has one.
	 *
	 * @return {Object|null} Dispatchers, or null.
	 */
	function validationStore() {
		var data = window.wp && window.wp.data;

		return data && data.dispatch ? data.dispatch( 'wc/store/validation' ) : null;
	}

	/**
	 * The message for the widget's validation error.
	 *
	 * @param {Object} widget intl-tel-input instance.
	 * @return {string} Message.
	 */
	function errorMessage( widget ) {
		var errors = config.errors || {};
		// The bundled build reports the error by name.
		var byName = {
			INVALID_COUNTRY_CODE: errors.invalidCode || 'Invalid country code',
			TOO_SHORT: errors.tooShort || 'Phone number is too short',
			TOO_LONG: errors.tooLong || 'Phone number is too long',
		};

		return byName[ widget.getValidationError() ] || errors.invalid || 'Invalid phone number';
	}

	/**
	 * Add the international input beside one of the block's phone inputs.
	 *
	 * @param {HTMLInputElement} source Block input.
	 */
	function enhance( source ) {
		var wrapper = source.parentNode;
		var group = source.id.split( '-' )[ 0 ];
		var errorId = group + '_phone';
		var holder = document.createElement( 'div' );
		var input = document.createElement( 'input' );
		var countrySelect = document.getElementById( group + '-country' );
		var lastWritten = null;
		var widget;

		// A wrapper that outlived its input still holds the previous holder.
		Array.prototype.forEach.call( wrapper.querySelectorAll( '.' + HOLDER_CLASS ), function ( stale ) {
			stale.parentNode.removeChild( stale );
		} );

		input.type = 'tel';
		input.id = 'scfe-' + source.id;
		input.setAttribute( 'autocomplete', source.getAttribute( 'autocomplete' ) || 'tel' );
		input.setAttribute( 'aria-label', source.getAttribute( 'aria-label' ) || '' );
		input.setAttribute( 'aria-required', source.required ? 'true' : 'false' );
		holder.className = HOLDER_CLASS;
		holder.appendChild( input );
		wrapper.appendChild( holder );

		widget = window.intlTelInput( input, {
			allowedNumberTypes: null,
			separateDialCode: true,
			showFlags: true,
			initialCountry: String( ( countrySelect && countrySelect.value ) || config.initialCountry || '' ).toLowerCase(),
			countryOrder: preferredCountries,
		} );

		source.classList.add( SOURCE_CLASS );
		source.tabIndex = -1;
		source.setAttribute( 'aria-hidden', 'true' );
		source.scfePhone = true;

		function seed( value ) {
			var international = internationalForm( value );

			if ( international ) {
				widget.setNumber( international );
			} else {
				input.value = String( value || '' );
			}

			lastWritten = value;
		}

		function clearError() {
			var store = validationStore();

			source.removeAttribute( 'data-scfe-phone-error' );

			if ( store && store.clearValidationError ) {
				store.clearValidationError( errorId );
			}
		}

		function validate() {
			var store = validationStore();
			var errors = {};

			if ( ! input.value.trim() || true === widget.isValidNumber() ) {
				return true;
			}

			source.setAttribute( 'data-scfe-phone-error', '1' );

			if ( store && store.setValidationErrors ) {
				errors[ errorId ] = { message: errorMessage( widget ), hidden: false };
				store.setValidationErrors( errors );
			}

			return false;
		}

		function push() {
			var number = input.value.trim() ? widget.getNumber() || input.value.trim() : '';

			if ( source.value !== number ) {
				lastWritten = number;
				writeToSource( source, number );
			}

			if ( source.hasAttribute( 'data-scfe-phone-error' ) ) {
				clearError();
			}
		}

		seed( source.value );

		input.addEventListener( 'input', push );
		input.addEventListener( 'countrychange', push );
		input.addEventListener( 'blur', function () {
			push();
			validate();
		} );

		// The label points at the block's input; hand the focus on.
		source.addEventListener( 'focus', function () {
			input.focus();
		} );

		fields.push( {
			source: source,
			// The block changed the number itself: a saved address, or the other form's copy.
			pull: function () {
				if ( source.value !== lastWritten && document.activeElement !== input ) {
					seed( source.value );
				}
			},
			// An empty field follows the address country, as on the classic checkout.
			followCountry: function ( select ) {
				if ( select.id === group + '-country' && select.value && ! input.value.trim() ) {
					widget.setSelectedCountry( String( select.value ).toLowerCase() );
				}
			},
		} );
	}

	/**
	 * Enhance every phone input the block has rendered and not yet seen, and
	 * forget the ones it has removed.
	 */
	function scan() {
		fields = fields.filter( function ( field ) {
			return document.body.contains( field.source );
		} );

		SOURCE_IDS.forEach( function ( id ) {
			var source = document.getElementById( id );

			if ( source && ! source.scfePhone ) {
				enhance( source );
			}
		} );

		fields.forEach( function ( field ) {
			field.pull();
		} );
	}

	function start() {
		if ( 'undefined' === typeof window.intlTelInput ) {
			return;
		}

		scan();

		// The block renders after load, and again when a form opens or closes.
		new window.MutationObserver( scan ).observe( document.body, { childList: true, subtree: true } );

		document.addEventListener( 'change', function ( event ) {
			var select = event.target;

			if ( select && 'SELECT' === select.tagName ) {
				fields.forEach( function ( field ) {
					field.followCountry( select );
				} );
			}
		} );

		if ( window.wp && window.wp.data && window.wp.data.subscribe ) {
			window.wp.data.subscribe( function () {
				fields.forEach( function ( field ) {
					field.pull();
				} );
			} );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
} )();
