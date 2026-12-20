/**
 * The plugin's settings screen.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { __ } from '@wordpress/i18n';
import { TabPanel } from '@wordpress/components';

import Modules from './Modules';
import Recovery from '../dashboard/Settings';
import Checkout from '../fields/Advanced';
import OrderBumps from './OrderBumps';
import PastTests from './PastTests';
import CodGuard from './CodGuard';

/**
 * Return the tabs this installation has something to show on.
 *
 * A tab for a part that is switched off would be a tab whose settings change
 * nothing, so the list follows what is actually running.
 *
 * @param {Object}      enabled Which modules are on, keyed by name.
 * @param {Object|null} bumps   Pro's order bump list API, or null without Pro.
 * @param {boolean}     tests   Whether there are A/B tests to show: Pro runs them, or one has ended.
 * @param {boolean}     license Whether Pro brought its license panel.
 * @return {Array} Tabs.
 */
export function tabsFor( enabled, bumps = null, tests = false, license = false ) {
	const tabs = [ { name: 'general', title: __( 'General', 'checkout-lift-for-woocommerce' ) } ];

	if ( false !== enabled.recovery ) {
		tabs.push( {
			name: 'recovery',
			title: __( 'Checkout Recovery', 'checkout-lift-for-woocommerce' ),
		} );
	}

	tabs.push( { name: 'checkout', title: __( 'Checkout', 'checkout-lift-for-woocommerce' ) } );
	tabs.push( { name: 'cod', title: __( 'Cash on delivery', 'checkout-lift-for-woocommerce' ) } );

	// Lite alone shows one bump, so there is nothing to choose without Pro.
	if ( bumps && false !== enabled.bumps ) {
		tabs.push( { name: 'bumps', title: __( 'Order bumps', 'checkout-lift-for-woocommerce' ) } );
	}

	if ( tests ) {
		tabs.push( { name: 'tests', title: __( 'A/B tests', 'checkout-lift-for-woocommerce' ) } );
	}

	// Pro loads this panel even while unlicensed, so a key can always be entered.
	if ( license ) {
		tabs.push( { name: 'license', title: __( 'License', 'checkout-lift-for-woocommerce' ) } );
	}

	return tabs;
}

/**
 * The tab named by the address's `tab` argument, when this screen has it.
 *
 * @param {Array}  tabs   Tabs shown.
 * @param {string} search The address's query string.
 * @return {string|undefined} Tab name, or undefined for the first tab.
 */
export function initialTab( tabs, search = window.location.search ) {
	const wanted = new URLSearchParams( search ).get( 'tab' );

	return tabs.some( ( tab ) => tab.name === wanted ) ? wanted : undefined;
}

/**
 * The settings screen.
 *
 * @param {Object} props         Component props.
 * @param {Object} props.enabled Which modules are on.
 * @return {JSX.Element} Screen.
 */
export default function SettingsScreen( { enabled = {} } ) {
	const bumps = window.scfe_admin_extensions?.OrderBumps || null;
	// Pro runs tests while recovery tracking is on; otherwise Lite still shows those that ended.
	const running = false !== enabled.recovery ? window.scfe_admin_extensions?.Experiments : null;
	const Tests = running || ( window.scfe_admin?.pastTests ? PastTests : null );
	const License = window.scfe_admin_extensions?.License || null;
	const tabs = tabsFor( enabled, bumps, !! Tests, !! License );

	return (
		<div className="scfe-app">
			<h1>{ __( 'Settings', 'checkout-lift-for-woocommerce' ) }</h1>
			<p className="scfe-app__lede">
				{ __(
					'Everything the plugin can do, and how each part behaves.',
					'checkout-lift-for-woocommerce'
				) }
			</p>

			<TabPanel className="scfe-settings-tabs" tabs={ tabs } initialTabName={ initialTab( tabs ) }>
				{ ( tab ) => {
					if ( 'recovery' === tab.name ) {
						return <Recovery />;
					}

					if ( 'checkout' === tab.name ) {
						return <Checkout />;
					}

					if ( 'cod' === tab.name ) {
						return <CodGuard />;
					}

					if ( 'bumps' === tab.name ) {
						return <OrderBumps more={ bumps } />;
					}

					if ( 'tests' === tab.name ) {
						return <Tests />;
					}

					if ( 'license' === tab.name ) {
						return <License />;
					}

					return <Modules />;
				} }
			</TabPanel>
		</div>
	);
}
