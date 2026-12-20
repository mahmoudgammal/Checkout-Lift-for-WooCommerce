/**
 * Cash on delivery figures.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Notice } from '@wordpress/components';

import StatTile from '../dashboard/StatTile';
import { formatAmount } from '../dashboard/format';

const DAYS = 30;

/**
 * The tiles of one currency.
 *
 * @param {Object} props     Props.
 * @param {Object} props.row Figures of one currency.
 * @return {JSX.Element} Tiles.
 */
function CurrencyRow( { row } ) {
	const tile = ( key, label ) => (
		<StatTile
			label={ label }
			value={ row[ key ].count }
			help={ formatAmount( row[ key ].value, row.currency ) }
		/>
	);

	return (
		<div className="scfe-stats">
			{ tile( 'confirmed', __( 'Confirmed', 'checkout-lift-for-woocommerce' ) ) }
			{ tile( 'cancelled', __( 'Cancelled', 'checkout-lift-for-woocommerce' ) ) }
			{ tile( 'unconfirmed', __( 'Not confirmed in time', 'checkout-lift-for-woocommerce' ) ) }
			{ tile( 'delivered', __( 'Delivered', 'checkout-lift-for-woocommerce' ) ) }
			{ tile( 'returned', __( 'Returned', 'checkout-lift-for-woocommerce' ) ) }
			{ row.estimate && (
				<StatTile
					label={ __( 'Estimated return costs avoided', 'checkout-lift-for-woocommerce' ) }
					value={ formatAmount( row.estimate.value, row.currency ) }
					help={ sprintf(
						/* translators: %d: number of orders the customer cancelled. */
						_n(
							'Estimate: %d order the customer cancelled before shipping, times the return cost you entered.',
							'Estimate: %d orders the customer cancelled before shipping, times the return cost you entered.',
							row.customer_cancelled,
							'checkout-lift-for-woocommerce'
						),
						row.customer_cancelled
					) }
					emphasis
				/>
			) }
		</div>
	);
}

/**
 * The figures of the last 30 days, one row per currency.
 *
 * @return {JSX.Element|null} Card, or nothing before the first order while switched off.
 */
export default function CodGuardFigures() {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		apiFetch( { path: `/scfe/v1/cod-guard/stats?days=${ DAYS }` } )
			.then( setData )
			.catch( ( requestError ) => setError( requestError.message ) );
	}, [] );

	if ( error ) {
		return <Notice status="error" isDismissible={ false }>{ error }</Notice>;
	}

	if ( ! data || ! Array.isArray( data.currencies ) || ( ! data.enabled && ! data.currencies.length ) ) {
		return null;
	}

	return (
		<div className="scfe-card">
			<div className="scfe-card__head">
				<span className="scfe-card__title">{ __( 'Cash on delivery orders, last 30 days', 'checkout-lift-for-woocommerce' ) }</span>
			</div>
			<div className="scfe-fields">
				{ ! data.currencies.length && <p className="scfe-help-line">{ __( 'No cash on delivery order asked for confirmation in this period.', 'checkout-lift-for-woocommerce' ) }</p> }
				{ data.currencies.map( ( row ) => <CurrencyRow key={ row.currency } row={ row } /> ) }
				<p className="scfe-help-line">{ __( 'Counts orders that asked for confirmation. Values are order totals when placed.', 'checkout-lift-for-woocommerce' ) }</p>
			</div>
		</div>
	);
}
