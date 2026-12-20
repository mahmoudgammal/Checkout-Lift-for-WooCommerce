/**
 * The "Cash on delivery" tab of the settings screen.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { Button, CheckboxControl, Notice, Spinner, TextControl } from '@wordpress/components';

import CodGuardFigures from './CodGuardFigures';

const PATH = '/scfe/v1/cod-guard/settings';
const MIN_HOURS = 1;
const MAX_HOURS = 168;

/**
 * Hours kept inside what the server accepts.
 *
 * @param {string} typed Typed number.
 * @return {number} Hours from 1 to 168.
 */
export function clampHours( typed ) {
	const hours = parseInt( typed, 10 );

	return Math.min( MAX_HOURS, Math.max( MIN_HOURS, Number.isNaN( hours ) ? 24 : hours ) );
}

/**
 * The tab.
 *
 * @return {JSX.Element} Tab content.
 */
export default function CodGuard() {
	const [ data, setData ] = useState( null );
	const [ values, setValues ] = useState( null );
	const [ hours, setHours ] = useState( '' );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const More = window.scfe_admin_extensions?.CodGuard || null;

	useEffect( () => {
		apiFetch( { path: PATH } )
			.then( ( reply ) => {
				setData( reply );
				setValues( reply.settings );
				setHours( String( reply.settings.confirm_hours ) );
			} )
			.catch( ( error ) => setNotice( { status: 'error', text: error.message } ) );
	}, [] );

	const set = ( key ) => ( value ) => setValues( { ...values, [ key ]: value } );

	const toggleStatus = ( slug, on ) => {
		const chosen = values.return_statuses.filter( ( item ) => item !== slug );

		set( 'return_statuses' )( on ? [ ...chosen, slug ] : chosen );
	};

	const save = () => {
		setSaving( true );
		setNotice( null );

		apiFetch( { path: PATH, method: 'POST', data: values } )
			.then( ( reply ) => {
				setData( reply );
				setValues( reply.settings );
				setHours( String( reply.settings.confirm_hours ) );
				setNotice( { status: 'success', text: __( 'Settings saved.', 'checkout-lift-for-woocommerce' ) } );
			} )
			.catch( ( error ) => setNotice( { status: 'error', text: error.message } ) )
			.finally( () => setSaving( false ) );
	};

	if ( ! values ) {
		return notice ? <Notice status={ notice.status } isDismissible={ false }>{ notice.text }</Notice> : <Spinner />;
	}

	const choices = Object.entries( data.return_choices || {} );

	return (
		<div className="scfe-settings">
			{ notice && <Notice status={ notice.status } onRemove={ () => setNotice( null ) }>{ notice.text }</Notice> }
			{ ! data.cod_available && (
				<Notice status="warning" isDismissible={ false }>
					{ __( 'Cash on delivery is not turned on in WooCommerce payments, so nothing here applies yet.', 'checkout-lift-for-woocommerce' ) }
				</Notice>
			) }
			<div className="scfe-card">
				<div className="scfe-card__head">
					<span className="scfe-card__title">{ __( 'Order confirmation', 'checkout-lift-for-woocommerce' ) }</span>
				</div>
				<div className="scfe-fields">
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __( 'Ask cash on delivery customers to confirm their order', 'checkout-lift-for-woocommerce' ) }
						help={ __( 'Right after the order, the customer gets an email with a button to confirm and a link to cancel. A cancelled order puts its stock back.', 'checkout-lift-for-woocommerce' ) }
						checked={ !! values.enabled }
						onChange={ set( 'enabled' ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						min={ MIN_HOURS }
						max={ MAX_HOURS }
						label={ __( 'Hours the customer has to confirm', 'checkout-lift-for-woocommerce' ) }
						help={ __( 'From 1 to 168 hours. After that the order gets a note that it was not confirmed. It is never cancelled on its own.', 'checkout-lift-for-woocommerce' ) }
						value={ hours }
						onChange={ setHours }
						onBlur={ () => {
							const fitted = clampHours( hours );

							setHours( String( fitted ) );
							set( 'confirm_hours' )( fitted );
						} }
					/>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __( 'Keep the order on hold until the customer confirms', 'checkout-lift-for-woocommerce' ) }
						help={ __( 'The order waits in the On hold status and moves to Processing once confirmed. Leave this off to prepare orders as usual and only use the confirmation as a signal.', 'checkout-lift-for-woocommerce' ) }
						checked={ !! values.hold }
						onChange={ set( 'hold' ) }
					/>
				</div>
			</div>
			<div className="scfe-card">
				<div className="scfe-card__head">
					<span className="scfe-card__title">{ __( 'Returns', 'checkout-lift-for-woocommerce' ) }</span>
				</div>
				<div className="scfe-fields">
					<p className="scfe-help-line">{ __( 'When a parcel comes back, set the order to “Returned on delivery”. Its stock goes back and it counts as a return below.', 'checkout-lift-for-woocommerce' ) }</p>
					{ choices.length > 0 && <p className="scfe-help-line">{ __( 'Other statuses that also mean a return:', 'checkout-lift-for-woocommerce' ) }</p> }
					{ choices.map( ( [ slug, label ] ) => (
						<CheckboxControl
							__nextHasNoMarginBottom
							key={ slug }
							label={ label }
							checked={ values.return_statuses.includes( slug ) }
							onChange={ ( on ) => toggleStatus( slug, on ) }
						/>
					) ) }
				</div>
			</div>
			<div className="scfe-savebar">
				<Button variant="primary" onClick={ save } isBusy={ saving } disabled={ saving }>
					{ __( 'Save settings', 'checkout-lift-for-woocommerce' ) }
				</Button>
			</div>
			{ More
				? <More />
				: (
					<div className="scfe-card scfe-upgrade-card">
						<div className="scfe-card__head"><span className="scfe-card__title">{ __( 'More cash on delivery protection in Pro', 'checkout-lift-for-woocommerce' ) }</span></div>
						<div className="scfe-fields">
							<p className="scfe-help-line">{ __( 'Pro confirms by WhatsApp or SMS, adds a cash on delivery fee, hides cash on delivery outside the cart totals you set, and blocks customers who keep returning parcels.', 'checkout-lift-for-woocommerce' ) }</p>
						</div>
					</div>
				) }
			<CodGuardFigures />
		</div>
	);
}
