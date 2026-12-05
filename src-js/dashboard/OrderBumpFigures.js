/**
 * Order bump figures: four plain counts from the revenue overview, for the
 * same period and currency as the rest of the page.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { __ } from '@wordpress/i18n';

import StatTile from './StatTile';
import { formatMoney } from './format';

export default function OrderBumpFigures( { bump, currency } ) {
	if ( ! bump ) {
		return null;
	}

	return <div className="scfe-card scfe-bump-figures">
		<div className="scfe-card__head"><span className="scfe-card__title">{ __( 'Order bump', 'checkout-lift-for-woocommerce' ) }</span></div>
		<div className="scfe-stats scfe-bump-figures__stats">
			<StatTile label={ __( 'Checkouts shown the offer', 'checkout-lift-for-woocommerce' ) } value={ bump.shown } help={ __( 'Checkout attempts that opened with the offer on the page', 'checkout-lift-for-woocommerce' ) } />
			<StatTile label={ __( 'Checkouts that accepted it', 'checkout-lift-for-woocommerce' ) } value={ bump.accepted } help={ __( 'Checkout attempts where the shopper added the offer', 'checkout-lift-for-woocommerce' ) } />
			<StatTile label={ __( 'Orders with the offer', 'checkout-lift-for-woocommerce' ) } value={ bump.orders } help={ __( 'Orders placed in this period with the offer in them', 'checkout-lift-for-woocommerce' ) } />
			<StatTile label={ __( 'Order bump revenue', 'checkout-lift-for-woocommerce' ) } value={ formatMoney( bump.revenue, currency ) } help={ __( 'The offer’s line with its tax, after refunds', 'checkout-lift-for-woocommerce' ) } />
		</div>
		<p className="scfe-health__caveat">{ __( 'Only measured checkouts are counted. These figures do not show what shoppers would have bought without the offer.', 'checkout-lift-for-woocommerce' ) }</p>
	</div>;
}
