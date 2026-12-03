/**
 * The Checkout block phone script.
 *
 * A plain script, so each case sets up the block's markup, a stand-in for the
 * phone library and the block's validation store, then loads it the way a
 * browser would.
 *
 * @package SimpleCheckoutFieldsEditor
 */

const SCRIPT = '../../../checkout-lift-for-woocommerce/assets/js/modules/phone-block.js';

let validation;
let widgets;
let subscribers;

/**
 * The block's markup for one phone field.
 *
 * @param {string} group `shipping` or `billing`.
 * @param {string} value Stored number.
 * @return {string} Markup.
 */
function phoneField( group, value = '' ) {
	return (
		`<div class="wc-block-components-text-input wc-block-components-address-form__phone">` +
		`<input type="tel" id="${ group }-phone" autocomplete="section-${ group } ${ group } tel" aria-label="Phone" value="${ value }" required>` +
		`<label for="${ group }-phone">Phone</label>` +
		`</div>`
	);
}

/**
 * A stand-in for intl-tel-input: Egyptian numbers of 11 digits are valid.
 */
function installLibrary() {
	widgets = [];

	window.intlTelInput = jest.fn( ( input, options ) => {
		const widget = {
			input,
			options,
			country: options.initialCountry,
			setNumber: jest.fn( ( number ) => {
				input.value = number.replace( /^\+20/, '0' );
			} ),
			setSelectedCountry: jest.fn( ( country ) => {
				widget.country = country;
			} ),
			getNumber: () => ( input.value ? '+20' + input.value.replace( /^0/, '' ) : '' ),
			isValidNumber: () => /^0?1\d{9}$/.test( input.value ),
			getValidationError: () => ( input.value.length < 10 ? 'TOO_SHORT' : 'IS_POSSIBLE' ),
		};

		widgets.push( widget );

		return widget;
	} );
}

/**
 * Install the block's data stores.
 */
function installStores() {
	validation = {};
	subscribers = [];

	window.wp = {
		data: {
			dispatch: ( name ) =>
				'wc/store/validation' === name
					? {
							setValidationErrors: ( errors ) => Object.assign( validation, errors ),
							clearValidationError: ( id ) => delete validation[ id ],
					  }
					: null,
			subscribe: ( callback ) => subscribers.push( callback ),
		},
	};
}

/**
 * Type into the visible phone input.
 *
 * @param {HTMLInputElement} input Visible input.
 * @param {string}           value Typed value.
 */
function type( input, value ) {
	input.value = value;
	input.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
}

const source = ( group = 'billing' ) => document.getElementById( `${ group }-phone` );
const visible = ( group = 'billing' ) => document.getElementById( `scfe-${ group }-phone` );

const RealMutationObserver = window.MutationObserver;
let observers;

beforeEach( () => {
	installLibrary();
	installStores();
	window.scfePhone = { initialCountry: 'eg', errors: { invalid: 'Invalid phone number', tooShort: 'Phone number is too short' } };

	// Each case loads the script afresh; its observer must not outlive the case.
	observers = [];
	window.MutationObserver = class extends RealMutationObserver {
		constructor( callback ) {
			super( callback );
			observers.push( this );
		}
	};
} );

afterEach( () => {
	observers.forEach( ( observer ) => observer.disconnect() );
	window.MutationObserver = RealMutationObserver;
	document.body.innerHTML = '';
	delete window.intlTelInput;
	delete window.scfePhone;
	delete window.wp;
} );

/**
 * Load the script against the current page.
 */
function load() {
	jest.isolateModules( () => require( SCRIPT ) );
}

describe( 'the phone field on the Checkout block', () => {
	it( 'adds its own input beside the block input, which stays where React put it', () => {
		document.body.innerHTML = `<div class="wc-block-checkout">${ phoneField( 'billing' ) }</div>`;
		const wrapper = source().parentNode;
		load();

		// Not wrapped, not moved: still the wrapper's first child, before its label.
		expect( source().parentNode ).toBe( wrapper );
		expect( wrapper.firstElementChild ).toBe( source() );
		expect( source().nextElementSibling.tagName ).toBe( 'LABEL' );

		expect( visible().closest( '.wc-block-components-text-input' ) ).toBe( wrapper );
		expect( window.intlTelInput ).toHaveBeenCalledWith( visible(), expect.objectContaining( { separateDialCode: true } ) );
		expect( source().classList.contains( 'scfe-phone-source' ) ).toBe( true );
		expect( source().tabIndex ).toBe( -1 );
		expect( visible().getAttribute( 'aria-label' ) ).toBe( 'Phone' );
	} );

	it( 'writes the full international number to the block input as if typed', () => {
		document.body.innerHTML = `<div class="wc-block-checkout">${ phoneField( 'billing' ) }</div>`;
		load();
		const heard = jest.fn();
		source().addEventListener( 'input', heard );

		type( visible(), '01001234567' );

		expect( source().value ).toBe( '+201001234567' );
		expect( heard ).toHaveBeenCalledTimes( 1 );

		type( visible(), '' );
		expect( source().value ).toBe( '' );
	} );

	it( 'shows a saved international number in national form, and a national one as it is', () => {
		document.body.innerHTML = `<div class="wc-block-checkout">${ phoneField( 'shipping', '+201001234567' ) }${ phoneField(
			'billing',
			'01112223334'
		) }</div>`;
		load();

		expect( visible( 'shipping' ).value ).toBe( '01001234567' );
		expect( visible( 'billing' ).value ).toBe( '01112223334' );
		// A stored number is not rewritten until the customer changes it.
		expect( source( 'billing' ).value ).toBe( '01112223334' );
	} );

	it( 'reports an invalid number in the block validation store on leaving the field', () => {
		document.body.innerHTML = `<div class="wc-block-checkout">${ phoneField( 'billing' ) }</div>`;
		load();

		type( visible(), '0100' );
		visible().dispatchEvent( new window.Event( 'blur' ) );

		expect( validation ).toEqual( { billing_phone: { message: 'Phone number is too short', hidden: false } } );

		type( visible(), '01001234567' );
		expect( validation ).toEqual( {} );
	} );

	it( 'leaves an empty field and the errors of other fields to the block', () => {
		document.body.innerHTML = `<div class="wc-block-checkout">${ phoneField( 'billing' ) }</div>`;
		load();
		validation.billing_phone = { message: 'Please enter a valid phone', hidden: true };

		visible().dispatchEvent( new window.Event( 'blur' ) );
		type( visible(), '0' );

		expect( validation.billing_phone ).toEqual( { message: 'Please enter a valid phone', hidden: true } );
	} );

	it( 'enhances a form the block renders later', async () => {
		document.body.innerHTML = `<div class="wc-block-checkout">${ phoneField( 'shipping' ) }</div>`;
		load();
		expect( visible( 'billing' ) ).toBeNull();

		document.querySelector( '.wc-block-checkout' ).insertAdjacentHTML( 'beforeend', phoneField( 'billing', '+201001234567' ) );
		await Promise.resolve();
		await Promise.resolve();

		expect( visible( 'billing' ).value ).toBe( '01001234567' );
		expect( document.querySelectorAll( '.scfe-phone' ) ).toHaveLength( 2 );
	} );

	it( 'follows a number the block changes itself, but not while the customer types', () => {
		document.body.innerHTML = `<div class="wc-block-checkout">${ phoneField( 'billing' ) }</div>`;
		load();

		source().value = '+201112223334';
		subscribers.forEach( ( callback ) => callback() );

		expect( visible().value ).toBe( '01112223334' );
	} );

	it( 'follows the address country only while the field is empty', () => {
		document.body.innerHTML =
			`<div class="wc-block-checkout"><select id="billing-country"><option value="EG">Egypt</option><option value="SA" selected>Saudi</option></select>` +
			`${ phoneField( 'billing' ) }</div>`;
		load();
		const select = document.getElementById( 'billing-country' );

		expect( widgets[ 0 ].options.initialCountry ).toBe( 'sa' );

		select.value = 'EG';
		select.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
		expect( widgets[ 0 ].setSelectedCountry ).toHaveBeenCalledWith( 'eg' );

		type( visible(), '01001234567' );
		select.value = 'SA';
		select.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
		expect( widgets[ 0 ].setSelectedCountry ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'does nothing when the phone library did not load', () => {
		delete window.intlTelInput;
		document.body.innerHTML = `<div class="wc-block-checkout">${ phoneField( 'billing' ) }</div>`;
		load();

		expect( visible() ).toBeNull();
		expect( source().classList.contains( 'scfe-phone-source' ) ).toBe( false );
	} );
} );
