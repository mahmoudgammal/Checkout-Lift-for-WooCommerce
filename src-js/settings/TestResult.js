/**
 * What an A/B test found, as both the Lite history and Pro's Tests tab show it.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { __ } from '@wordpress/i18n';

import { formatAmount } from '../dashboard/format';

/**
 * The name of each area a test can compare.
 *
 * @return {Object} Names by area.
 */
export function areaNames() {
	return {
		fields: __( 'Checkout fields', 'checkout-lift-for-woocommerce' ),
		bump_offer: __( 'Order bump offer', 'checkout-lift-for-woocommerce' ),
		bump_placement: __( 'Order bump place', 'checkout-lift-for-woocommerce' ),
		emails: __( 'Recovery emails', 'checkout-lift-for-woocommerce' ),
		exit_offer: __( 'Exit offer', 'checkout-lift-for-woocommerce' ),
	};
}

/**
 * Why a test ended, in words.
 *
 * @param {string|null} reason Stored end reason.
 * @return {string} Reason, or an empty string.
 */
export function endReason( reason ) {
	const reasons = {
		winner_variant: __( 'The variant won', 'checkout-lift-for-woocommerce' ),
		winner_control: __( 'The original won', 'checkout-lift-for-woocommerce' ),
		no_clear_difference: __( 'No clear difference after four weeks', 'checkout-lift-for-woocommerce' ),
		time_limit: __( 'Four weeks passed without enough evidence', 'checkout-lift-for-woocommerce' ),
		stopped: __( 'Stopped by hand', 'checkout-lift-for-woocommerce' ),
	};

	return reasons[ reason ] || '';
}

/**
 * The verdict, in words.
 *
 * @param {Object|null} verdict Verdict from the server.
 * @return {string} Verdict.
 */
export function verdictText( verdict ) {
	if ( verdict?.guardrail_broken ) {
		return __( 'Guardrail broken: the variant loses orders', 'checkout-lift-for-woocommerce' );
	}

	const states = {
		variant_wins: __( 'The variant wins', 'checkout-lift-for-woocommerce' ),
		control_wins: __( 'The original wins', 'checkout-lift-for-woocommerce' ),
		no_difference: __( 'No clear difference', 'checkout-lift-for-woocommerce' ),
	};

	return states[ verdict?.state ] || __( 'Not enough evidence yet', 'checkout-lift-for-woocommerce' );
}

/**
 * Per version: who took part, orders, the share who ordered, and revenue
 * per person taking part.
 *
 * @param {Object} props        Component props.
 * @param {Object} props.result Result from the server, with currency, figures and verdict.
 * @return {JSX.Element|null} Table.
 */
export default function TestResult( { result } ) {
	if ( ! result?.figures ) {
		return null;
	}

	const versions = [
		[ 'a', __( 'Original', 'checkout-lift-for-woocommerce' ) ],
		[ 'b', __( 'Variant', 'checkout-lift-for-woocommerce' ) ],
	];

	return <div className="scfe-test-result">
		<p className="scfe-test-result__verdict"><strong>{ verdictText( result.verdict ) }</strong></p>
		<div className="scfe-scroll">
			<table className="scfe-table">
				<thead><tr>
					<th scope="col">{ __( 'Version', 'checkout-lift-for-woocommerce' ) }</th>
					<th scope="col">{ __( 'Taking part', 'checkout-lift-for-woocommerce' ) }</th>
					<th scope="col">{ __( 'Orders', 'checkout-lift-for-woocommerce' ) }</th>
					<th scope="col">{ __( 'Order rate', 'checkout-lift-for-woocommerce' ) }</th>
					<th scope="col">{ __( 'Revenue per person', 'checkout-lift-for-woocommerce' ) }</th>
				</tr></thead>
				<tbody>{ versions.map( ( [ key, name ] ) => {
					const row = result.figures[ key ] || {};
					const subjects = Number( row.subjects ) || 0;

					return <tr key={ key }>
						<th scope="row">{ name }</th>
						<td>{ subjects }</td>
						<td>{ Number( row.orders ) || 0 }</td>
						<td>{ subjects > 0 ? `${ ( ( Number( row.placed ) / subjects ) * 100 ).toFixed( 1 ) }%` : '—' }</td>
						<td>{ subjects > 0 ? formatAmount( Number( row.revenue ) / subjects, result.currency ) : '—' }</td>
					</tr>;
				} ) }</tbody>
			</table>
		</div>
	</div>;
}
