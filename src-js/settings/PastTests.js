/**
 * Read-only history of the A/B tests that ended.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { Notice, Spinner } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';

import TestResult, { areaNames, endReason } from './TestResult';

/**
 * Every ended test with the result frozen when it ended.
 *
 * @return {JSX.Element} History.
 */
export default function PastTests() {
	const [ state, setState ] = useState( { tests: null, error: '' } );

	useEffect( () => {
		let active = true;

		apiFetch( { path: '/scfe/v1/experiments/history' } )
			.then( ( data ) => active && setState( { tests: data.tests, error: '' } ) )
			.catch( ( failure ) => active && setState( { tests: [], error: failure.message || __( 'The test history could not load.', 'checkout-lift-for-woocommerce' ) } ) );

		return () => {
			active = false;
		};
	}, [] );

	if ( null === state.tests ) {
		return <Spinner />;
	}

	return <div className="scfe-card">
		<div className="scfe-card__head"><span className="scfe-card__title">{ __( 'Past A/B tests', 'checkout-lift-for-woocommerce' ) }</span></div>
		{ state.error && <Notice status="error" isDismissible={ false }>{ state.error }</Notice> }
		{ ! state.error && 0 === state.tests.length && <div className="scfe-empty">{ __( 'No test has ended yet.', 'checkout-lift-for-woocommerce' ) }</div> }
		{ state.tests.map( ( test ) => <section key={ test.id } className="scfe-past-test">
			<h3>{ test.name }</h3>
			<p className="scfe-panel__note">
				{ [ areaNames()[ test.area ], endReason( test.end_reason ), test.ended_at, test.applied ? __( 'Variant applied', 'checkout-lift-for-woocommerce' ) : '' ].filter( Boolean ).join( ' · ' ) }
			</p>
			<TestResult result={ test.result } />
		</section> ) }
	</div>;
}
