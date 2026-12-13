/**
 * Order bump figures: the offer's path from shown to ordered, and what it
 * brought in, for the same period and currency as the rest of the page.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { __ } from '@wordpress/i18n';

import CountUp from './CountUp';
import Hint from './Hint';
import { formatAmount } from './format';

// Checkouts shown the offer before the share that accepted it is shown.
const SHARE_FLOOR = 30;

function Step( { label, hint, value } ) {
	return <div className="scfe-journey__step"><div className="scfe-journey__value"><CountUp value={ Number( value ) } /></div><div className="scfe-journey__label">{ label } <Hint text={ hint } /></div></div>;
}

/**
 * Checkouts that accepted the offer out of those shown it, or nothing below the floor.
 *
 * @param {Object} bump Figures.
 * @return {string} Share in percent, or an empty string.
 */
export function acceptedShare( bump ) {
	return Number( bump.shown ) < SHARE_FLOOR ? '' : `${ Math.round( ( Number( bump.accepted ) / Number( bump.shown ) ) * 100 ) }%`;
}

export default function OrderBumpFigures( { bump, currency } ) {
	if ( ! bump ) {
		return null;
	}

	return <div className="scfe-bump-figures">
		<div className="scfe-card">
			<div className="scfe-card__head"><span className="scfe-card__title">{ __( 'Order bump', 'checkout-lift-for-woocommerce' ) }</span><Hint text={ __( 'Only measured checkouts are counted. These figures do not show what shoppers would have bought without the offer.', 'checkout-lift-for-woocommerce' ) } /></div>
			<div className="scfe-journey">
				<Step label={ __( 'Checkouts shown the offer', 'checkout-lift-for-woocommerce' ) } hint={ __( 'Checkout attempts that opened with the offer on the page', 'checkout-lift-for-woocommerce' ) } value={ bump.shown } />
				<div className="scfe-journey__link"><b>{ acceptedShare( bump ) }</b></div>
				<Step label={ __( 'Checkouts that accepted it', 'checkout-lift-for-woocommerce' ) } hint={ __( 'Checkout attempts where the shopper added the offer', 'checkout-lift-for-woocommerce' ) } value={ bump.accepted } />
				<div className="scfe-journey__link" />
				<Step label={ __( 'Orders with the offer', 'checkout-lift-for-woocommerce' ) } hint={ __( 'Orders placed in this period with the offer in them', 'checkout-lift-for-woocommerce' ) } value={ bump.orders } />
			</div>
		</div>
		<div className="scfe-stat is-lead scfe-bump-figures__revenue">
			<div className="scfe-stat__label">{ __( 'Order bump revenue', 'checkout-lift-for-woocommerce' ) } <Hint text={ __( 'The offer’s line with its tax, after refunds', 'checkout-lift-for-woocommerce' ) } /></div>
			<div className="scfe-stat__value"><CountUp value={ Number( bump.revenue ) } format={ ( value ) => formatAmount( value, currency ) } /></div>
		</div>
	</div>;
}
