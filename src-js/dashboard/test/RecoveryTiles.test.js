/**
 * The counts at the top of the Recovery screen.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { render, screen } from '@testing-library/react';

import RecoveryTiles from '../RecoveryTiles';

describe( 'RecoveryTiles', () => {
	it( 'names the abandoned value as potential, not as lost or recoverable revenue', () => {
		render( <RecoveryTiles summary={ {
			carts: { abandoned: 4, open: 2, completed: 9 },
			value: { abandoned: '1250' },
			currency: 'EGP',
		} } /> );

		const note = screen.getByText( /of captured cart value: potential, not guaranteed lost or recoverable revenue$/ );

		expect( note.textContent ).toContain( '1,250' );
		expect( document.body.textContent ).not.toMatch( /\blost revenue\b|\brecovered revenue\b/i );
	} );
} );
