/**
 * Checkout health: where shoppers struggle, from the friction report the
 * revenue overview returns for the same period and currency.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { __, sprintf } from '@wordpress/i18n';

import Change from './Change';
import CountUp from './CountUp';
import Hint from './Hint';

const FIELDS_SCREEN = 'admin.php?page=scfe-checkout-fields';

function reasonLabel( reason ) {
	return {
		required: __( 'Mostly left empty', 'checkout-lift-for-woocommerce' ),
		invalid: __( 'Mostly not accepted as entered', 'checkout-lift-for-woocommerce' ),
		refused: __( 'Mostly refused by a field rule', 'checkout-lift-for-woocommerce' ),
	}[ reason ] || __( 'Reason not known', 'checkout-lift-for-woocommerce' );
}

function stepLabel( step ) {
	return {
		opened: __( 'Opened checkout only', 'checkout-lift-for-woocommerce' ),
		shipping: __( 'Chose shipping', 'checkout-lift-for-woocommerce' ),
		payment: __( 'Chose payment', 'checkout-lift-for-woocommerce' ),
		place_order: __( 'Pressed Place order', 'checkout-lift-for-woocommerce' ),
	}[ step ] || step;
}

function Bar( { share, tone = '' } ) {
	return <div className={ `scfe-bar ${ tone }` }><span style={ { width: `${ Math.max( 2, Math.min( 100, share ) ) }%` } } /></div>;
}

function Fields( { fields } ) {
	if ( ! fields.rows.length && ! fields.others ) {
		return <p className="scfe-health__empty">{ __( 'No field errors were recorded in this period.', 'checkout-lift-for-woocommerce' ) }</p>;
	}

	return <>
		<div className="scfe-chart-list">{ fields.rows.map( ( row ) => <div className="scfe-chart-row" key={ row.label }>
			<div className="scfe-chart-row__label"><span>{ row.label }</span><b>{ `${ row.share }%` }</b></div>
			<Bar share={ row.share } />
			<div className="scfe-health__detail">{ reasonLabel( row.reason ) }{ row.configurable && <> · <a href={ FIELDS_SCREEN }>{ __( 'Edit in Checkout Fields', 'checkout-lift-for-woocommerce' ) }</a></> }</div>
		</div> ) }</div>
		{ fields.others && <p className="scfe-health__note">{ __( 'Other fields also failed, each in fewer than 30 attempts, so they are not listed.', 'checkout-lift-for-woocommerce' ) }</p> }
	</>;
}

function Stops( { stops } ) {
	if ( ! stops.abandoned ) {
		return <p className="scfe-health__empty">{ __( 'No attempts were abandoned in this period.', 'checkout-lift-for-woocommerce' ) }</p>;
	}

	return <div className="scfe-chart-list">{ stops.rows.map( ( row ) => <div className="scfe-chart-row" key={ row.step }>
		<div className="scfe-chart-row__label"><span>{ stepLabel( row.step ) }</span><b>{ null === row.share ? __( 'Fewer than 30', 'checkout-lift-for-woocommerce' ) : `${ row.share }%` }</b></div>
		{ null !== row.share && <Bar share={ row.share } tone="is-left" /> }
	</div> ) }</div>;
}

const RING = 2 * Math.PI * 50;

function Ring( { share, label, hint, tone = '', change = null } ) {
	const known = null !== share;

	return <div className={ `scfe-ring ${ tone }` }>
		<svg viewBox="0 0 120 120" aria-hidden="true"><circle className="scfe-ring__track" cx="60" cy="60" r="50" /><circle className="scfe-ring__value" cx="60" cy="60" r="50" style={ { strokeDasharray: RING, strokeDashoffset: RING * ( 1 - ( known ? Math.min( 100, share ) : 0 ) / 100 ) } } /></svg>
		<div className="scfe-ring__figure">{ known ? <CountUp value={ Number( share ) } format={ ( value ) => `${ Math.round( value * 10 ) / 10 }%` } /> : '—' }</div>
		<div className="scfe-ring__label">{ label } <Hint text={ hint } /></div>
		{ change }
	</div>;
}

/**
 * The step most abandoned attempts got no further than, as one sentence.
 *
 * @param {Object} stops Stops of the friction report.
 * @return {string} Sentence, or an empty string when no step has a share.
 */
export function furthestStop( stops ) {
	const top = stops.rows.filter( ( row ) => null !== row.share ).sort( ( a, b ) => b.share - a.share )[ 0 ];

	return top ? sprintf(
		/* translators: 1: share of abandoned attempts, 2: checkout step. */
		__( '%1$s%% of abandoned attempts got no further than: %2$s.', 'checkout-lift-for-woocommerce' ),
		top.share,
		stepLabel( top.step )
	) : '';
}

/**
 * How the failing share moved against the period before, in points.
 *
 * The earlier share is null when that period had fewer than 30 attempts, and
 * then only that is said.
 *
 * @param {Object} props          Props.
 * @param {Object} props.friction Friction report.
 * @param {number} props.days     Days in each period.
 * @return {JSX.Element|null} Chip, or nothing when no earlier period was asked for.
 */
function FailureChange( { friction, days } ) {
	const before = friction.previous_failure_rate;

	if ( undefined === before || ! days ) {
		return null;
	}

	return <Change
		amount={ null === before ? null : Math.round( ( friction.failure_rate - before ) * 10 ) / 10 }
		unit={ ` ${ __( 'pts', 'checkout-lift-for-woocommerce' ) }` }
		before={ null === before ? __( 'fewer than 30 attempts', 'checkout-lift-for-woocommerce' ) : `${ before }%` }
		days={ days }
		lowerIsBetter
	/>;
}

export default function CheckoutHealth( { friction, placementRate, days = 0 } ) {
	if ( ! friction ) {
		return null;
	}

	if ( ! friction.ready ) {
		return <div className="scfe-card scfe-health"><p className="scfe-health__empty">{ sprintf(
			/* translators: 1: attempts needed, 2: attempts in the period. */
			__( 'Checkout health is shown once a period has at least %1$d checkout attempts. This period has %2$d.', 'checkout-lift-for-woocommerce' ),
			friction.minimum,
			friction.attempts
		) }</p></div>;
	}

	const reading = furthestStop( friction.stops );

	return <div className="scfe-health">
		<div className="scfe-card">
			<div className="scfe-card__head"><span className="scfe-card__title">{ __( 'Checkout health', 'checkout-lift-for-woocommerce' ) }</span><Hint text={ __( 'These are signals from checkout behaviour, not proof of why a shopper left.', 'checkout-lift-for-woocommerce' ) } /></div>
			<div className="scfe-rings">
				<Ring share={ placementRate } label={ __( 'Placement rate', 'checkout-lift-for-woocommerce' ) } hint={ __( 'Placed orders divided by closed attempts', 'checkout-lift-for-woocommerce' ) } />
				<Ring share={ friction.failure_rate } tone="is-left" label={ __( 'Attempts with a field error', 'checkout-lift-for-woocommerce' ) } hint={ __( 'Place order was stopped at least once because of a field', 'checkout-lift-for-woocommerce' ) } change={ <FailureChange friction={ friction } days={ days } /> } />
			</div>
		</div>
		<div className="scfe-card">
			<div className="scfe-card__head"><span className="scfe-card__title">{ __( 'Where abandoned attempts stop', 'checkout-lift-for-woocommerce' ) }</span><Hint text={ __( 'The furthest step each abandoned attempt reached.', 'checkout-lift-for-woocommerce' ) } /></div>
			<Stops stops={ friction.stops } />
			{ reading && <p className="scfe-reading">{ reading }</p> }
		</div>
		<div className="scfe-card scfe-health__fields">
			<div className="scfe-card__head"><span className="scfe-card__title">{ __( 'Fields that fail most', 'checkout-lift-for-woocommerce' ) }</span><Hint text={ __( 'Share of checkout attempts with an error on the field. On the classic checkout an error is counted when the store refuses the field after Place order; on the Checkout block, when the block stops Place order because of it, and a field shown in both the billing and shipping forms can count once for each.', 'checkout-lift-for-woocommerce' ) } /></div>
			<Fields fields={ friction.fields } />
		</div>
	</div>;
}
