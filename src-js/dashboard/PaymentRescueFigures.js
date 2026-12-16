/**
 * Failed payment reminder figures on the Recovery screen.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';

import StatTile from './StatTile';
import { formatAmount } from './format';

const DAYS = 30;

/**
 * A count with its share of started rescues, or the reason no share is shown.
 *
 * @param {Object} figure  Count, value and rate.
 * @param {number} floor   Rescues needed before a rate is shown.
 * @param {string} currency Currency.
 * @return {string} Supporting line.
 */
export function shareLine( figure, floor, currency ) {
	const value = formatAmount( figure.value, currency );

	if ( null === figure.rate ) {
		return sprintf(
			/* translators: 1: amount, 2: minimum number of failed payments before a rate is shown. */
			__( '%1$s. No rate below %2$d failed payments.', 'checkout-lift-for-woocommerce' ),
			value,
			floor
		);
	}

	return sprintf(
		/* translators: 1: amount, 2: percentage of failed payments. */
		__( '%1$s, %2$s%% of failed payments', 'checkout-lift-for-woocommerce' ),
		value,
		figure.rate
	);
}

/**
 * The figures of the last 30 days, one row per currency.
 *
 * @return {JSX.Element|null} Section, or nothing before the first failed payment while switched off.
 */
export default function PaymentRescueFigures() {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		apiFetch( { path: `/scfe/v1/payment-rescue/stats?days=${ DAYS }` } )
			.then( setData )
			.catch( ( requestError ) => setError( requestError.message ) );
	}, [] );

	if ( error ) {
		return <Notice status="error" isDismissible={ false }>{ error }</Notice>;
	}

	if ( ! data || ( ! data.enabled && ! data.currencies.length ) ) {
		return null;
	}

	return (
		<div className="scfe-card">
			<div className="scfe-card__head">
				<span className="scfe-card__title">{ __( 'Failed payments, last 30 days', 'checkout-lift-for-woocommerce' ) }</span>
			</div>
			<div className="scfe-fields">
				{ ! data.enabled && <p className="scfe-help-line">{ __( 'Payment reminders are switched off. These figures are from before.', 'checkout-lift-for-woocommerce' ) }</p> }
				{ ! data.currencies.length && <p className="scfe-help-line">{ __( 'No card payment has failed in this period.', 'checkout-lift-for-woocommerce' ) }</p> }
				{ data.currencies.map( ( row ) => (
					<div className="scfe-stats" key={ row.currency }>
						<StatTile
							label={ __( 'Failed payments', 'checkout-lift-for-woocommerce' ) }
							value={ row.started }
							help={ sprintf(
								/* translators: %d: number of reminder emails sent. */
								__( '%d reminders sent', 'checkout-lift-for-woocommerce' ),
								row.reminders_sent
							) }
						/>
						<StatTile
							label={ __( 'Paid through a reminder link', 'checkout-lift-for-woocommerce' ) }
							value={ row.paid_via_link.count }
							help={ shareLine( row.paid_via_link, data.rate_floor, row.currency ) }
							emphasis
						/>
						<StatTile
							label={ __( 'Paid after a reminder', 'checkout-lift-for-woocommerce' ) }
							value={ row.paid_after.count }
							help={ shareLine( row.paid_after, data.rate_floor, row.currency ) }
						/>
					</div>
				) ) }
				<p className="scfe-help-line">{ __( '“Paid after a reminder” counts orders paid in any way after a reminder was sent. It shows timing, not that the reminder caused the payment.', 'checkout-lift-for-woocommerce' ) }</p>
				<p className="scfe-help-line">{ __( 'Values are the order totals at the failed payment. Refunds made later are not subtracted here.', 'checkout-lift-for-woocommerce' ) }</p>
			</div>
		</div>
	);
}
