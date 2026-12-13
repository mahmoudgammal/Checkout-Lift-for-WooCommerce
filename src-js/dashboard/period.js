/**
 * The period of the Revenue Analytics page: a number of days ending today,
 * or two chosen dates.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { __ } from '@wordpress/i18n';

const DAY_MODES = [ '7', '30' ];

function localDate( date ) {
	const pad = ( part ) => String( part ).padStart( 2, '0' );

	return `${ date.getFullYear() }-${ pad( date.getMonth() + 1 ) }-${ pad( date.getDate() ) }`;
}

/**
 * The first and last day of a period of whole days that ends today.
 *
 * @param {number} days    Days in the period.
 * @param {Date}   [today] Today.
 * @return {{from: string, to: string}} Dates as `YYYY-MM-DD`.
 */
export function daysRange( days, today = new Date() ) {
	const first = new Date( today.getFullYear(), today.getMonth(), today.getDate() - ( days - 1 ) );

	return { from: localDate( first ), to: localDate( today ) };
}

/**
 * The dates a period covers.
 *
 * @param {Object} period Period: mode, and from and to when the mode is custom.
 * @return {{from: string, to: string}} Dates.
 */
export function periodRange( period ) {
	return 'custom' === period.mode ? { from: period.from, to: period.to } : daysRange( Number( period.mode ) );
}

/**
 * Whether a period can be read: a number of days, or two dates in order.
 *
 * @param {Object} period Period.
 * @return {boolean} Whether to load it.
 */
export function isUsable( period ) {
	return 'custom' !== period.mode || ( !! period.from && !! period.to && period.from <= period.to );
}

/**
 * The overview route's query for a period.
 *
 * @param {Object} period Period.
 * @return {string} Query string.
 */
export function periodQuery( period ) {
	return 'custom' === period.mode ? `from=${ period.from }&to=${ period.to }` : `period=${ period.mode }`;
}

/**
 * The period control: one choice for the whole page.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.period   Chosen period.
 * @param {Function} props.onChange Called with the new period.
 * @param {boolean}  props.custom   Whether two dates can be chosen.
 * @return {JSX.Element} Control.
 */
export default function PeriodPicker( { period, onChange, custom } ) {
	const labels = { 7: __( 'Last 7 days', 'checkout-lift-for-woocommerce' ), 30: __( 'Last 30 days', 'checkout-lift-for-woocommerce' ) };
	const choose = ( mode ) => onChange( 'custom' === mode ? { mode, ...periodRange( period ) } : { mode } );
	const setDate = ( key ) => ( event ) => onChange( { ...period, [ key ]: event.target.value } );

	return <div className="scfe-period">
		<div className="scfe-period__modes" role="group" aria-label={ __( 'Period', 'checkout-lift-for-woocommerce' ) }>
			{ DAY_MODES.map( ( mode ) => <button type="button" key={ mode } className={ mode === period.mode ? 'is-on' : '' } aria-pressed={ mode === period.mode } onClick={ () => choose( mode ) }>{ labels[ mode ] }</button> ) }
			<button type="button" className={ 'custom' === period.mode ? 'is-on' : '' } aria-pressed={ 'custom' === period.mode } disabled={ ! custom } onClick={ () => choose( 'custom' ) }>{ __( 'Custom range', 'checkout-lift-for-woocommerce' ) }{ ! custom && <span className="scfe-tag is-brand">Pro</span> }</button>
		</div>
		{ 'custom' === period.mode && <div className="scfe-period__dates">
			<label><span>{ __( 'From', 'checkout-lift-for-woocommerce' ) }</span><input type="date" value={ period.from } max={ period.to } onChange={ setDate( 'from' ) } /></label>
			<label><span>{ __( 'To', 'checkout-lift-for-woocommerce' ) }</span><input type="date" value={ period.to } min={ period.from } onChange={ setDate( 'to' ) } /></label>
		</div> }
	</div>;
}
