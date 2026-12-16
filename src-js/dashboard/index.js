/**
 * Checkout activity dashboard.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import './style.scss';
import { createRoot, useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { Notice, Spinner } from '@wordpress/components';

import RecoveryTiles from './RecoveryTiles';
import RecentCarts from './RecentCarts';
import FieldsEditor from '../fields/FieldsEditor';
import SettingsScreen from '../settings';
import RevenueDashboard from './RevenueDashboard';
import RecoveryUpgrade from './RecoveryUpgrade';
import PaymentRescueFigures from './PaymentRescueFigures';
import OrderBump from './OrderBump';

function Overview() {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		apiFetch( { path: '/scfe/v1/recovery/stats' } )
			.then( setData )
			.catch( ( requestError ) => setError( requestError.message || __( 'The dashboard could not load its figures.', 'checkout-lift-for-woocommerce' ) ) );
	}, [] );

	if ( error ) {
		return <Notice status="error" isDismissible={ false }>{ error }</Notice>;
	}

	if ( ! data ) {
		return <Spinner />;
	}

	const { summary, recent, tracking } = data;

	return (
		<>
			{ ! tracking && <Notice status="warning" isDismissible={ false }>{ __( 'Recording checkout activity is switched off, so nothing new is being captured. Turn it on in Settings.', 'checkout-lift-for-woocommerce' ) }</Notice> }
			<RecoveryTiles summary={ summary } />
			<PaymentRescueFigures />
			<RecoveryUpgrade />
			<RecentCarts carts={ recent } />
		</>
	);
}

function Screen() {
	return (
		<div className="scfe-app">
			<h1>{ __( 'Checkout Activity', 'checkout-lift-for-woocommerce' ) }</h1>
			<p className="scfe-app__lede">{ __( 'See unfinished checkouts and the value currently being left behind.', 'checkout-lift-for-woocommerce' ) }</p>
			<Overview />
		</div>
	);
}

const roots = [
	[ 'scfe-checkout-recovery', <Screen key="recovery" /> ],
	[ 'scfe-checkout-fields', <FieldsEditor key="fields" /> ],
	[ 'scfe-settings', <SettingsScreen key="settings" enabled={ window.scfe_admin?.modules || {} } /> ],
	[ 'scfe-revenue-analytics', <RevenueDashboard key="revenue" /> ],
	[ 'scfe-order-bump', <OrderBump key="bump" /> ],
];

roots.forEach( ( [ id, element ] ) => {
	const container = document.getElementById( id );

	if ( container ) {
		container.textContent = '';
		createRoot( container ).render( element );
	}
} );
