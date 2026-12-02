/**
 * Checkout health: where shoppers struggle, from the friction report the
 * revenue overview returns for the same period and currency.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { __, sprintf } from '@wordpress/i18n';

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

function Bar( { share } ) {
	return <div className="scfe-bar"><span style={ { width: `${ Math.max( 2, Math.min( 100, share ) ) }%` } } /></div>;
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
		{ null !== row.share && <Bar share={ row.share } /> }
	</div> ) }</div>;
}

export default function CheckoutHealth( { friction, placementRate } ) {
	if ( ! friction ) {
		return null;
	}

	return <div className="scfe-card scfe-health">
		<div className="scfe-card__head"><span className="scfe-card__title">{ __( 'Checkout health', 'checkout-lift-for-woocommerce' ) }</span></div>
		{ ! friction.ready ? <p className="scfe-health__empty">{ sprintf(
			/* translators: 1: attempts needed, 2: attempts in the period. */
			__( 'Checkout health is shown once a period has at least %1$d checkout attempts. This period has %2$d.', 'checkout-lift-for-woocommerce' ),
			friction.minimum,
			friction.attempts
		) }</p> : <>
			<div className="scfe-stats scfe-health__stats">
				<div className="scfe-stat"><div className="scfe-stat__label">{ __( 'Placement rate', 'checkout-lift-for-woocommerce' ) }</div><div className="scfe-stat__value">{ null === placementRate ? '—' : `${ placementRate }%` }</div><div className="scfe-stat__help">{ __( 'Placed orders divided by closed attempts', 'checkout-lift-for-woocommerce' ) }</div></div>
				<div className="scfe-stat"><div className="scfe-stat__label">{ __( 'Attempts with a field error', 'checkout-lift-for-woocommerce' ) }</div><div className="scfe-stat__value">{ `${ friction.failure_rate }%` }</div><div className="scfe-stat__help">{ __( 'Place order was stopped at least once because of a field', 'checkout-lift-for-woocommerce' ) }</div></div>
			</div>
			<div className="scfe-health__lists">
				<section><h3>{ __( 'Fields that fail most', 'checkout-lift-for-woocommerce' ) }</h3><p className="scfe-health__note">{ __( 'Share of checkout attempts with an error on the field.', 'checkout-lift-for-woocommerce' ) }</p><Fields fields={ friction.fields } /></section>
				<section><h3>{ __( 'Where abandoned attempts stop', 'checkout-lift-for-woocommerce' ) }</h3><p className="scfe-health__note">{ __( 'The furthest step each abandoned attempt reached.', 'checkout-lift-for-woocommerce' ) }</p><Stops stops={ friction.stops } /></section>
			</div>
		</> }
		<p className="scfe-health__caveat">{ __( 'These are signals from checkout behaviour, not proof of why a shopper left.', 'checkout-lift-for-woocommerce' ) }</p>
	</div>;
}
