/**
 * The recovery add-on card on the Recovery screen.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { render, screen } from '@testing-library/react';

import RecoveryUpgrade from '../RecoveryUpgrade';

describe( 'RecoveryUpgrade', () => {
	afterEach( () => {
		delete window.scfe_admin;
	} );

	it( 'offers the add-on when it is not installed', () => {
		window.scfe_admin = { proActive: '' };

		render( <RecoveryUpgrade /> );

		expect( screen.queryByText( 'Explore recovery add-ons' ) ).not.toBeNull();
	} );

	it( 'offers nothing once the add-on is installed', () => {
		// The string form wp_localize_script sends for true.
		window.scfe_admin = { proActive: '1' };

		const { container } = render( <RecoveryUpgrade /> );

		expect( container.innerHTML ).toBe( '' );
	} );
} );
