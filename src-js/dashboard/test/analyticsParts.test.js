/**
 * The small parts of the Revenue Analytics page: its period, the change chip
 * and the counting figure.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { act, fireEvent, render, screen } from '@testing-library/react';

import Change, { percentChange, pointsChange } from '../Change';
import CountUp from '../CountUp';
import PeriodPicker, { daysRange, isUsable, periodQuery, periodRange } from '../period';

describe( 'period', () => {
	it( 'covers whole days ending today, across a month end', () => {
		expect( daysRange( 7, new Date( 2026, 11, 3 ) ) ).toEqual( { from: '2026-11-27', to: '2026-12-03' } );
		expect( daysRange( 30, new Date( 2026, 11, 13 ) ) ).toEqual( { from: '2026-11-14', to: '2026-12-13' } );
	} );

	it( 'asks the overview for a number of days, or for two dates when the range is chosen', () => {
		expect( periodQuery( { mode: '7' } ) ).toBe( 'period=7' );
		expect( periodQuery( { mode: 'custom', from: '2026-12-01', to: '2026-12-07' } ) ).toBe( 'from=2026-12-01&to=2026-12-07' );
		expect( periodRange( { mode: 'custom', from: '2026-12-01', to: '2026-12-07' } ) ).toEqual( { from: '2026-12-01', to: '2026-12-07' } );
	} );

	it( 'holds back a chosen range until it has two dates in order', () => {
		expect( isUsable( { mode: '30' } ) ).toBe( true );
		expect( isUsable( { mode: 'custom', from: '2026-12-01', to: '2026-12-07' } ) ).toBe( true );
		expect( isUsable( { mode: 'custom', from: '2026-12-08', to: '2026-12-07' } ) ).toBe( false );
		expect( isUsable( { mode: 'custom', from: '', to: '2026-12-07' } ) ).toBe( false );
	} );
} );

describe( 'PeriodPicker', () => {
	it( 'offers no chosen range without an add-on', () => {
		const onChange = jest.fn();
		render( <PeriodPicker period={ { mode: '30' } } onChange={ onChange } custom={ false } /> );

		expect( screen.getByRole( 'button', { name: /Custom range/ } ).disabled ).toBe( true );
		expect( screen.getByRole( 'button', { name: 'Last 30 days' } ).getAttribute( 'aria-pressed' ) ).toBe( 'true' );

		fireEvent.click( screen.getByRole( 'button', { name: 'Last 7 days' } ) );
		expect( onChange ).toHaveBeenCalledWith( { mode: '7' } );
	} );

	it( 'starts a chosen range from the days on screen, then takes each date', () => {
		const onChange = jest.fn();
		const { rerender } = render( <PeriodPicker period={ { mode: '7' } } onChange={ onChange } custom /> );

		fireEvent.click( screen.getByRole( 'button', { name: 'Custom range' } ) );
		expect( onChange ).toHaveBeenCalledWith( { mode: 'custom', ...daysRange( 7 ) } );
		expect( screen.queryByLabelText( 'From' ) ).toBeNull();

		rerender( <PeriodPicker period={ { mode: 'custom', from: '2026-12-01', to: '2026-12-07' } } onChange={ onChange } custom /> );
		fireEvent.change( screen.getByLabelText( 'From' ), { target: { value: '2026-11-20' } } );
		expect( onChange ).toHaveBeenLastCalledWith( { mode: 'custom', from: '2026-11-20', to: '2026-12-07' } );
	} );
} );

describe( 'change against the period before', () => {
	it( 'has a percent change from a non-zero figure and none from zero', () => {
		expect( percentChange( 30, 20 ) ).toBe( 50 );
		expect( percentChange( '900.0000', '1200.0000' ) ).toBe( -25 );
		expect( percentChange( 5, 0 ) ).toBeNull();
	} );

	it( 'compares rates in points only when both periods have 30 finished checkouts', () => {
		const big = { placed: 20, abandoned: 10, placement_rate: 66.7 };

		expect( pointsChange( big, { placed: 18, abandoned: 12, placement_rate: 60 } ) ).toBe( 6.7 );
		expect( pointsChange( big, { placed: 18, abandoned: 11, placement_rate: 62.1 } ) ).toBeNull();
		expect( pointsChange( { placed: 5, abandoned: 2, placement_rate: 71.4 }, { placed: 18, abandoned: 12, placement_rate: 60 } ) ).toBeNull();
		expect( pointsChange( big, { placed: 0, abandoned: 0, placement_rate: null } ) ).toBeNull();
	} );

	it.each( [
		[ 12.5, false, 'is-good', '+12.5% vs the 30 days before' ],
		[ -12.5, false, 'is-bad', '-12.5% vs the 30 days before' ],
		[ 12.5, true, 'is-bad', '+12.5% vs the 30 days before' ],
		[ -12.5, true, 'is-good', '-12.5% vs the 30 days before' ],
		[ 0, false, 'is-flat', '0% vs the 30 days before' ],
	] )( 'shows a change of %p (lower is better: %p) as %s', ( amount, lowerIsBetter, tone, text ) => {
		render( <Change amount={ amount } unit="%" before="16" days={ 30 } lowerIsBetter={ lowerIsBetter } /> );

		const chip = screen.getByText( text );
		expect( chip.className ).toContain( tone );
		expect( chip.title ).toBe( 'Previous 30 days: 16' );
	} );

	it( 'shows the earlier figure itself when there is nothing to compare', () => {
		render( <Change amount={ null } unit="%" before="0" days={ 7 } /> );

		expect( screen.getByText( 'Previous 7 days: 0' ).className ).toContain( 'is-flat' );
	} );
} );

describe( 'CountUp', () => {
	const original = window.matchMedia;

	afterEach( () => {
		window.matchMedia = original;
		jest.restoreAllMocks();
	} );

	it( 'shows the value at once where motion cannot be asked about', () => {
		delete window.matchMedia;
		const { container } = render( <CountUp value={ 140 } /> );

		expect( container.textContent ).toBe( '140' );
	} );

	it( 'shows the value at once to someone who asked for less motion', () => {
		window.matchMedia = () => ( { matches: true } );
		const { container } = render( <CountUp value={ 61.2 } format={ ( value ) => `${ value }%` } /> );

		expect( container.textContent ).toBe( '61.2%' );
	} );

	it( 'counts up to the value, with the value itself for screen readers on the way', () => {
		window.matchMedia = () => ( { matches: false } );
		const frames = [];
		jest.spyOn( window, 'requestAnimationFrame' ).mockImplementation( ( frame ) => frames.push( frame ) );
		jest.spyOn( window.performance, 'now' ).mockReturnValue( 1000 );
		const { container } = render( <CountUp value={ 200 } /> );

		expect( container.querySelector( '[aria-hidden="true"]' ).textContent ).toBe( '0' );
		expect( container.querySelector( '.screen-reader-text' ).textContent ).toBe( '200' );

		act( () => frames.pop()( 1400 ) );
		const midway = Number( container.querySelector( '[aria-hidden="true"]' ).textContent );
		expect( midway ).toBeGreaterThan( 0 );
		expect( midway ).toBeLessThan( 200 );

		act( () => frames.pop()( 1800 ) );
		expect( container.textContent ).toBe( '200' );
	} );
} );
