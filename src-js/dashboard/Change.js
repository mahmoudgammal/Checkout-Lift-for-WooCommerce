/**
 * How a figure moved against the period just before.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { __, sprintf } from '@wordpress/i18n';

// Fewer finished checkouts than this make a rate too noisy to compare.
export const RATE_SAMPLE = 30;

/**
 * Percent change of a count or an amount, or null when the earlier value is zero.
 *
 * @param {number|string} current  This period.
 * @param {number|string} previous The period before.
 * @return {number|null} Change, one decimal.
 */
export function percentChange( current, previous ) {
	const before = Number( previous );

	return 0 === before ? null : Math.round( ( ( Number( current ) - before ) / before ) * 1000 ) / 10;
}

function finished( totals ) {
	return totals.placed + totals.abandoned;
}

/**
 * Change of the placement rate in points, or null unless both periods have 30 finished checkouts.
 *
 * @param {Object} totals   This period.
 * @param {Object} previous The period before.
 * @return {number|null} Change, one decimal.
 */
export function pointsChange( totals, previous ) {
	if ( null === totals.placement_rate || null === previous.placement_rate || finished( totals ) < RATE_SAMPLE || finished( previous ) < RATE_SAMPLE ) {
		return null;
	}

	return Math.round( ( totals.placement_rate - previous.placement_rate ) * 10 ) / 10;
}

function tone( amount, lowerIsBetter ) {
	if ( 0 === amount ) {
		return 'flat';
	}

	return ( amount > 0 ) === ! lowerIsBetter ? 'good' : 'bad';
}

/**
 * The chip under a figure: its change, with the earlier figure as its title.
 *
 * @param {Object}      props                 Props.
 * @param {number|null} props.amount          Change, or null when it cannot be compared.
 * @param {string}      props.unit            Unit after the change: % or pts.
 * @param {string}      props.before          The earlier figure, as shown.
 * @param {number}      props.days            Days in each period.
 * @param {boolean}     [props.lowerIsBetter] Whether a fall is the good direction.
 * @return {JSX.Element} Chip.
 */
export default function Change( { amount, unit, before, days, lowerIsBetter = false } ) {
	const earlier = sprintf(
		/* translators: 1: number of days, 2: the figure for those days. */
		__( 'Previous %1$d days: %2$s', 'checkout-lift-for-woocommerce' ),
		days,
		before
	);

	if ( null === amount ) {
		return <span className="scfe-change is-flat">{ earlier }</span>;
	}

	return <span className={ `scfe-change is-${ tone( amount, lowerIsBetter ) }` } title={ earlier }>{ sprintf(
		/* translators: 1: change with its sign and unit, such as +12.5%, 2: number of days. */
		__( '%1$s vs the %2$d days before', 'checkout-lift-for-woocommerce' ),
		`${ amount > 0 ? '+' : '' }${ amount }${ unit }`,
		days
	) }</span>;
}
