/**
 * The "Failed payments" section of the Checkout Recovery tab.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { CheckboxControl, SelectControl, TextControl } from '@wordpress/components';

const HOUR = 60;

/**
 * The unit a stored delay reads best in.
 *
 * @param {number} minutes Delay in minutes.
 * @return {string} `hours` or `minutes`.
 */
export function delayUnit( minutes ) {
	return minutes >= HOUR && 0 === minutes % HOUR ? 'hours' : 'minutes';
}

/**
 * Minutes from a number typed in a unit.
 *
 * @param {string} typed Typed number.
 * @param {string} unit  `hours` or `minutes`.
 * @return {number} Minutes, at least 1. The server refuses a delay under 15 minutes or over 72 hours.
 */
export function delayMinutes( typed, unit ) {
	const number = Math.max( 1, parseInt( typed, 10 ) || 1 );

	return 'hours' === unit ? number * HOUR : number;
}

/**
 * Switch, delay and the rules a merchant should know.
 *
 * @param {Object}   props        Props.
 * @param {Object}   props.values Recovery settings.
 * @param {Function} props.set    Returns a setter for one key.
 * @return {JSX.Element} Section.
 */
export default function PaymentRescueSettings( { values, set } ) {
	const minutes = values.rescue_delay_minutes || 60;
	const [ unit, setUnit ] = useState( delayUnit( minutes ) );
	const more = window.scfe_admin_extensions?.PaymentRescueSettings;
	const shown = 'hours' === unit ? Math.max( 1, Math.round( minutes / HOUR ) ) : minutes;

	// The delay stays the same; only hours round it to the whole hour they show.
	const changeUnit = ( next ) => {
		setUnit( next );

		if ( 'hours' === next ) {
			set( 'rescue_delay_minutes' )( delayMinutes( Math.max( 1, Math.round( minutes / HOUR ) ), next ) );
		}
	};

	return (
		<div className="scfe-card">
			<div className="scfe-card__head">
				<span className="scfe-card__title">{ __( 'Failed payments', 'checkout-lift-for-woocommerce' ) }</span>
			</div>
			<div className="scfe-fields">
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __( 'Send a payment reminder when a card payment fails', 'checkout-lift-for-woocommerce' ) }
					help={ __(
						'The customer gets an email with a link to pay for the same order, within 7 days of the failed payment. Reminders stop once the order is paid, cancelled or deleted.',
						'checkout-lift-for-woocommerce'
					) }
					checked={ !! values.rescue_enabled }
					onChange={ set( 'rescue_enabled' ) }
				/>
				<div className="scfe-inline-fields">
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						min={ 1 }
						label={ __( 'Send it after', 'checkout-lift-for-woocommerce' ) }
						help={ __( 'From 15 minutes to 72 hours after the failed payment.', 'checkout-lift-for-woocommerce' ) }
						value={ shown }
						onChange={ ( typed ) => set( 'rescue_delay_minutes' )( delayMinutes( typed, unit ) ) }
					/>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Unit', 'checkout-lift-for-woocommerce' ) }
						value={ unit }
						options={ [
							{ value: 'minutes', label: __( 'Minutes', 'checkout-lift-for-woocommerce' ) },
							{ value: 'hours', label: __( 'Hours', 'checkout-lift-for-woocommerce' ) },
						] }
						onChange={ changeUnit }
					/>
				</div>
				<p className="scfe-help-line">{ __( 'Orders paid through a gateway in test mode get no reminder.', 'checkout-lift-for-woocommerce' ) }</p>
				<p className="scfe-help-line">{ __( 'Orders paid by cash on delivery, bank transfer or cheque are never reminded.', 'checkout-lift-for-woocommerce' ) }</p>
				{ more
					? <more.Fields values={ values } set={ set } />
					: <p className="scfe-help-line">{ __( 'Pro sends up to two more reminders and suggests another payment method.', 'checkout-lift-for-woocommerce' ) }</p> }
			</div>
		</div>
	);
}
