/**
 * The checkout health section of Revenue Analytics.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { render, screen } from '@testing-library/react';

import CheckoutHealth, { furthestStop } from '../CheckoutHealth';

const ready = {
	attempts: 120,
	minimum: 30,
	ready: true,
	failure_rate: 37.5,
	fields: {
		rows: [
			{ label: 'Billing: Phone', configurable: true, attempts: 40, share: 33.3, reason: 'invalid' },
			{ label: 'Terms and conditions', configurable: false, attempts: 31, share: 25.8, reason: 'required' },
		],
		others: true,
	},
	stops: {
		abandoned: 60,
		rows: [
			{ step: 'opened', attempts: 30, share: 50 },
			{ step: 'shipping', attempts: null, share: null },
			{ step: 'payment', attempts: null, share: null },
			{ step: 'place_order', attempts: null, share: null },
		],
	},
};

describe( 'CheckoutHealth', () => {
	it( 'says how many attempts it needs before showing anything', () => {
		render( <CheckoutHealth friction={ { attempts: 12, minimum: 30, ready: false } } placementRate={ 50 } /> );

		screen.getByText( 'Checkout health is shown once a period has at least 30 checkout attempts. This period has 12.' );
		expect( screen.queryByText( 'Fields that fail most' ) ).toBeNull();
		expect( screen.queryByText( 'Placement rate' ) ).toBeNull();
	} );

	it( 'shows the two figures, the fields with their reason, and a link only for editable fields', () => {
		render( <CheckoutHealth friction={ ready } placementRate={ 55.6 } /> );

		screen.getByText( '55.6%' );
		screen.getByText( '37.5%' );
		screen.getByText( 'Billing: Phone' );
		screen.getByText( '33.3%' );
		screen.getByText( 'Mostly not accepted as entered', { exact: false } );
		screen.getByText( 'Mostly left empty' );
		expect( screen.getAllByRole( 'link', { name: 'Edit in Checkout Fields' } ) ).toHaveLength( 1 );
		screen.getByText( 'Other fields also failed, each in fewer than 30 attempts, so they are not listed.' );
		screen.getByLabelText( 'These are signals from checkout behaviour, not proof of why a shopper left.' );
	} );

	it( 'shows a step with fewer than 30 abandoned attempts without a number', () => {
		render( <CheckoutHealth friction={ ready } placementRate={ 55.6 } /> );

		screen.getByText( '50%' );
		expect( screen.getAllByText( 'Fewer than 30' ) ).toHaveLength( 3 );
		screen.getByText( '50% of abandoned attempts got no further than: Opened checkout only.' );
	} );

	it( 'says so when nothing failed or nothing was abandoned', () => {
		render( <CheckoutHealth friction={ { ...ready, fields: { rows: [], others: false }, stops: { abandoned: 0, rows: [] } } } placementRate={ 90 } /> );

		screen.getByText( 'No field errors were recorded in this period.' );
		screen.getByText( 'No attempts were abandoned in this period.' );
	} );

	it( 'shows a dash in the ring when the period has no placement rate', () => {
		const { container } = render( <CheckoutHealth friction={ ready } placementRate={ null } /> );

		expect( container.querySelector( '.scfe-ring__figure' ).textContent ).toBe( '—' );
	} );
} );

describe( 'furthestStop', () => {
	it( 'names the step with the largest known share', () => {
		expect( furthestStop( { rows: [ { step: 'opened', share: 20 }, { step: 'payment', share: 45.5 }, { step: 'shipping', share: null } ] } ) ).toBe( '45.5% of abandoned attempts got no further than: Chose payment.' );
	} );

	it( 'says nothing when no step has a share', () => {
		expect( furthestStop( { rows: [ { step: 'opened', share: null } ] } ) ).toBe( '' );
		expect( furthestStop( { rows: [] } ) ).toBe( '' );
	} );
} );

describe( 'CheckoutHealth compared with the period before', () => {
	it.each( [
		[ 'a rise is the bad direction', 30, '+7.5 pts vs the 30 days before', 'is-bad' ],
		[ 'a fall is the good direction', 40.5, '-3 pts vs the 30 days before', 'is-good' ],
	] )( 'shows how the failing share moved: %s', ( name, before, text, tone ) => {
		render( <CheckoutHealth friction={ { ...ready, previous_failure_rate: before } } placementRate={ 55.6 } days={ 30 } /> );

		const chip = screen.getByText( text );

		expect( chip.className ).toContain( tone );
		expect( chip.getAttribute( 'title' ) ).toBe( `Previous 30 days: ${ before }%` );
	} );

	it( 'draws no comparison when the period before had fewer than 30 attempts', () => {
		render( <CheckoutHealth friction={ { ...ready, previous_failure_rate: null } } placementRate={ 55.6 } days={ 30 } /> );

		screen.getByText( 'Previous 30 days: fewer than 30 attempts' );
		expect( screen.queryByText( /vs the 30 days before/ ) ).toBeNull();
	} );

	it( 'shows no comparison when the report carries no earlier share', () => {
		render( <CheckoutHealth friction={ ready } placementRate={ 55.6 } days={ 30 } /> );

		expect( screen.queryByText( /Previous 30 days/ ) ).toBeNull();
		expect( screen.queryByText( /vs the 30 days before/ ) ).toBeNull();
	} );
} );
