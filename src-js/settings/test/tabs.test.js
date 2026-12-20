/**
 * Settings tabs exposed by Lite.
 */

import { fireEvent, render, screen } from '@testing-library/react';

import SettingsScreen, { initialTab, tabsFor } from '../index';

const names = ( enabled, bumps = null ) => tabsFor( enabled, bumps ).map( ( tab ) => tab.name );

/**
 * Pro's list API holding one bump; a save echoes what it was given.
 *
 * @param {Object} more Values to change.
 * @return {Object} API.
 */
function proList( more = {} ) {
	return {
		load: jest.fn( () => Promise.resolve( { bumps: [ { id: 'pens' } ], show: 'two' } ) ),
		save: jest.fn( ( bumps, show ) => Promise.resolve( { bumps, show } ) ),
		ShowChoice: ( { show, disabled, onChange } ) => (
			<select aria-label="Shown on one checkout" value={ show } disabled={ disabled } onChange={ ( event ) => onChange( event.target.value ) }>
				<option value="two">two</option>
				<option value="all">all</option>
			</select>
		),
		...more,
	};
}

describe( 'tabsFor', () => {
	it( 'always offers General, Checkout and Cash on delivery because they contain Lite settings', () => {
		expect( names( { recovery: false } ) ).toEqual( [ 'general', 'checkout', 'cod' ] );
	} );

	it( 'offers recovery only while its Lite tracking module is enabled', () => {
		expect( names( {} ) ).toEqual( [ 'general', 'recovery', 'checkout', 'cod' ] );
		expect( names( { recovery: false } ) ).not.toContain( 'recovery' );
	} );

	it( 'offers order bumps only with Pro and while the order bump is switched on', () => {
		expect( names( {}, proList() ) ).toEqual( [ 'general', 'recovery', 'checkout', 'cod', 'bumps' ] );
		expect( names( {} ) ).not.toContain( 'bumps' );
		expect( names( { bumps: false }, proList() ) ).not.toContain( 'bumps' );
	} );
} );

describe( 'Order bumps tab', () => {
	afterEach( () => {
		delete window.scfe_admin_extensions;
	} );

	const open = () => {
		render( <SettingsScreen enabled={ { recovery: false } } /> );
		fireEvent.click( screen.getByRole( 'tab', { name: 'Order bumps' } ) );
	};

	it( 'saves how many bumps one checkout shows with Pro’s list as it is', async () => {
		const more = proList();
		window.scfe_admin_extensions = { OrderBumps: more };
		open();

		fireEvent.change( await screen.findByLabelText( 'Shown on one checkout' ), { target: { value: 'all' } } );

		await screen.findByText( 'Saved.' );
		expect( more.save ).toHaveBeenCalledWith( [ { id: 'pens' } ], 'all' );
		expect( screen.getByLabelText( 'Shown on one checkout' ).value ).toBe( 'all' );
	} );

	it( 'says why the choice is not shown when the list cannot be read', async () => {
		window.scfe_admin_extensions = { OrderBumps: proList( { load: () => Promise.reject( new Error( 'No access.' ) ) } ) };
		open();

		await screen.findByText( 'No access.' );
		expect( screen.queryByLabelText( 'Shown on one checkout' ) ).toBeNull();
	} );

	it( 'keeps the stored choice when a save fails', async () => {
		window.scfe_admin_extensions = { OrderBumps: proList( { save: () => Promise.reject( new Error( 'Not saved.' ) ) } ) };
		open();

		fireEvent.change( await screen.findByLabelText( 'Shown on one checkout' ), { target: { value: 'all' } } );

		await screen.findByText( 'Not saved.' );
		expect( screen.getByLabelText( 'Shown on one checkout' ).value ).toBe( 'two' );
	} );
} );

describe( 'License tab', () => {
	afterEach( () => {
		delete window.scfe_admin_extensions;
	} );

	it( 'is offered last, and only when Pro brought its license panel', () => {
		expect( names( {} ) ).not.toContain( 'license' );
		expect( tabsFor( {}, null, true, true ).map( ( tab ) => tab.name ) ).toEqual( [ 'general', 'recovery', 'checkout', 'cod', 'tests', 'license' ] );
	} );

	it( 'shows Pro’s panel', async () => {
		window.scfe_admin_extensions = { License: () => <p>Pro license</p> };

		render( <SettingsScreen enabled={ { recovery: false } } /> );
		fireEvent.click( screen.getByRole( 'tab', { name: 'License' } ) );

		expect( await screen.findByText( 'Pro license' ) ).toBeTruthy();
	} );

	it( 'can be opened from the address, which is where the license forms return', () => {
		const tabs = tabsFor( {}, null, false, true );

		expect( initialTab( tabs, '?page=scfe-settings&tab=license' ) ).toBe( 'license' );
	} );
} );

describe( 'A/B tests tab', () => {
	afterEach( () => {
		delete window.scfe_admin_extensions;
		delete window.scfe_admin;
	} );

	it( 'is offered only when there are tests to show', () => {
		expect( names( {} ) ).not.toContain( 'tests' );
		expect( tabsFor( {}, null, true ).map( ( tab ) => tab.name ) ).toContain( 'tests' );
	} );

	it( 'shows Pro’s tests while recovery tracking runs them, and the Lite history otherwise', () => {
		window.scfe_admin_extensions = { Experiments: () => <p>Pro tests</p> };
		window.scfe_admin = { pastTests: false };

		const { unmount } = render( <SettingsScreen enabled={ { recovery: false } } /> );
		expect( screen.queryByRole( 'tab', { name: 'A/B tests' } ) ).toBeNull();
		unmount();

		render( <SettingsScreen enabled={ {} } /> );
		fireEvent.click( screen.getByRole( 'tab', { name: 'A/B tests' } ) );
		expect( screen.getByText( 'Pro tests' ) ).toBeTruthy();
	} );
} );
