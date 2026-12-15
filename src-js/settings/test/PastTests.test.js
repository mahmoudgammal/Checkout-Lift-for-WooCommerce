/**
 * Lite's read-only A/B test history.
 */

import { render, screen } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';

import PastTests from '../PastTests';
import { formatAmount } from '../../dashboard/format';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

describe( 'PastTests', () => {
	beforeEach( () => {
		apiFetch.mockReset();
	} );

	it( 'shows each ended test with why it ended and revenue per person for each version', async () => {
		apiFetch.mockResolvedValue( { tests: [ {
			id: 'aaaaaaaaaaaa',
			area: 'bump_offer',
			name: 'Cheaper mug',
			status: 'completed',
			ended_at: '2026-12-01 10:00:00',
			end_reason: 'winner_variant',
			applied: true,
			result: {
				currency: 'USD',
				figures: { a: { subjects: 400, orders: 40, placed: 40, revenue: 800 }, b: { subjects: 400, orders: 60, placed: 60, revenue: 1200 } },
				verdict: { state: 'variant_wins', guardrail_broken: false },
			},
		} ] } );

		render( <PastTests /> );

		expect( await screen.findByText( 'Cheaper mug' ) ).toBeTruthy();
		expect( screen.getByText( /The variant won/ ) ).toBeTruthy();
		expect( screen.getByText( /Variant applied/ ) ).toBeTruthy();
		expect( screen.getByText( 'The variant wins' ) ).toBeTruthy();
		expect( screen.getByText( '15.0%' ) ).toBeTruthy();
		expect( screen.getByText( formatAmount( 3, 'USD' ) ) ).toBeTruthy();
		expect( apiFetch ).toHaveBeenCalledWith( { path: '/scfe/v1/experiments/history' } );
	} );

	it( 'says so when the history cannot load', async () => {
		apiFetch.mockRejectedValue( new Error( 'No access.' ) );

		render( <PastTests /> );

		expect( await screen.findByText( 'No access.' ) ).toBeTruthy();
	} );
} );
