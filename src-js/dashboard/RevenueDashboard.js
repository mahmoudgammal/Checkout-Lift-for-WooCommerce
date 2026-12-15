/**
 * Revenue Analytics: one period, read in four tabs.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { Notice, Spinner } from '@wordpress/components';

import Change, { percentChange, pointsChange, RATE_SAMPLE } from './Change';
import CheckoutHealth from './CheckoutHealth';
import CountUp from './CountUp';
import Hint from './Hint';
import OrderBumpFigures from './OrderBumpFigures';
import PeriodPicker, { isUsable, periodQuery, periodRange } from './period';
import { formatAmount } from './format';

const PATH = '/scfe/v1/revenue/overview';

const DOTS = 10;

function tabs( hasBump ) {
	return [
		[ 'overview', __( 'Overview', 'checkout-lift-for-woocommerce' ) ],
		[ 'health', __( 'Checkout health', 'checkout-lift-for-woocommerce' ) ],
		...( hasBump ? [ [ 'bump', __( 'Order bump', 'checkout-lift-for-woocommerce' ) ] ] : [] ),
		[ 'revenue', __( 'Revenue', 'checkout-lift-for-woocommerce' ) ],
	];
}

function Metric( { label, hint, value, format, change, lead = false } ) {
	return <div className={ lead ? 'scfe-stat is-lead' : 'scfe-stat' }>
		<div className="scfe-stat__label">{ label } <Hint text={ hint } /></div>
		<div className="scfe-stat__value">{ null === value ? '—' : <CountUp value={ Number( value ) } format={ format } /> }</div>
		{ change }
	</div>;
}

/**
 * The page's one-line reading: how many of ten finished checkouts ended in an order.
 *
 * @param {Object} props        Props.
 * @param {Object} props.totals This period's totals.
 * @return {JSX.Element} Summary.
 */
function Summary( { totals } ) {
	if ( null === totals.placement_rate || totals.placed + totals.abandoned < RATE_SAMPLE ) {
		return <div className="scfe-card scfe-summary"><p className="scfe-summary__wait">{ __( 'A summary appears once 30 checkouts have finished in the period.', 'checkout-lift-for-woocommerce' ) }</p></div>;
	}

	const placed = Math.round( totals.placement_rate / DOTS );

	return <div className="scfe-card scfe-summary">
		<div className="scfe-summary__dots" aria-hidden="true">{ Array.from( { length: DOTS }, ( unused, index ) => <span key={ index } className={ index < placed ? 'is-placed' : 'is-left' } style={ { animationDelay: `${ index * 70 }ms` } } /> ) }</div>
		<p>{ sprintf(
			/* translators: 1: checkouts out of ten that ended in an order, 2: checkouts out of ten that were abandoned. */
			__( 'Of every 10 finished checkouts, %1$d ended in an order and %2$d were abandoned.', 'checkout-lift-for-woocommerce' ),
			placed,
			DOTS - placed
		) }</p>
	</div>;
}

/**
 * The tab an arrow, Home or End key moves to, or null for any other key.
 * The arrows follow the reading direction and wrap at the ends.
 *
 * @param {string[]} keys    Tab keys in order.
 * @param {string}   current Open tab.
 * @param {string}   pressed Key pressed.
 * @param {boolean}  rtl     Whether the page reads right to left.
 * @return {string|null} Tab key.
 */
export function tabAfterKey( keys, current, pressed, rtl ) {
	const step = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }[ pressed ];

	if ( step ) {
		return keys[ ( keys.indexOf( current ) + step + keys.length ) % keys.length ];
	}

	return { Home: keys[ 0 ], End: keys[ keys.length - 1 ] }[ pressed ] ?? null;
}

function Funnel( { totals } ) {
	const share = ( count ) => ( totals.attempts ? ( count / totals.attempts ) * 100 : 0 );
	const rows = [
		[ __( 'Checkout attempts', 'checkout-lift-for-woocommerce' ), totals.attempts, 100, '' ],
		[ __( 'Orders placed', 'checkout-lift-for-woocommerce' ), totals.placed, share( totals.placed ), '' ],
		[ __( 'Abandoned attempts', 'checkout-lift-for-woocommerce' ), totals.abandoned, share( totals.abandoned ), 'is-left' ],
	];

	return <div className="scfe-card scfe-funnel"><div className="scfe-card__head"><span className="scfe-card__title">{ __( 'Checkout funnel', 'checkout-lift-for-woocommerce' ) }</span></div><div className="scfe-chart-list">{ rows.map( ( [ label, count, width, tone ] ) => <div className="scfe-chart-row" key={ label }><div className="scfe-chart-row__label"><span>{ label }</span><b>{ count }</b></div><div className={ `scfe-bar ${ tone }` }><span style={ { width: `${ Math.max( 2, Math.min( 100, width ) ) }%` } } /></div></div> ) }</div></div>;
}

function Overview( { data, currency } ) {
	const { totals, previous } = data;
	const days = data.period?.days;
	const amount = ( value ) => formatAmount( value, currency );
	const percent = ( value ) => `${ Math.round( value * 10 ) / 10 }%`;
	const counted = ( key, lowerIsBetter ) => previous && <Change amount={ percentChange( totals[ key ], previous[ key ] ) } unit="%" before={ String( previous[ key ] ) } days={ days } lowerIsBetter={ lowerIsBetter } />;
	const points = previous ? pointsChange( totals, previous ) : null;

	return <>
		<Summary totals={ totals } />
		<div className="scfe-stats scfe-revenue-stats">
			<Metric label={ __( 'Checkout attempts', 'checkout-lift-for-woocommerce' ) } hint={ __( 'Distinct measured sessions', 'checkout-lift-for-woocommerce' ) } value={ totals.attempts } change={ counted( 'attempts', false ) } />
			<Metric label={ __( 'Orders placed', 'checkout-lift-for-woocommerce' ) } hint={ __( 'Orders created', 'checkout-lift-for-woocommerce' ) } value={ totals.placed } change={ counted( 'placed', false ) } />
			<Metric label={ __( 'Placement rate', 'checkout-lift-for-woocommerce' ) } hint={ __( 'Placed orders divided by closed attempts', 'checkout-lift-for-woocommerce' ) } value={ totals.placement_rate } format={ percent } change={ previous && <Change amount={ points } unit={ ` ${ __( 'pts', 'checkout-lift-for-woocommerce' ) }` } before={ null === points ? '—' : `${ previous.placement_rate }%` } days={ days } /> } />
			<Metric label={ __( 'Abandoned', 'checkout-lift-for-woocommerce' ) } hint={ __( 'Inactive beyond your threshold', 'checkout-lift-for-woocommerce' ) } value={ totals.abandoned } change={ counted( 'abandoned', true ) } />
			<Metric lead label={ __( 'Potential abandoned checkout value', 'checkout-lift-for-woocommerce' ) } hint={ __( 'Captured cart value; not guaranteed lost or recoverable revenue', 'checkout-lift-for-woocommerce' ) } value={ totals.abandoned_value } format={ amount } change={ previous && <Change amount={ percentChange( totals.abandoned_value, previous.abandoned_value ) } unit="%" before={ amount( previous.abandoned_value ) } days={ days } lowerIsBetter /> } />
		</div>
		<Funnel totals={ totals } />
	</>;
}

function Upgrade() {
	return <div className="scfe-card scfe-revenue-upgrade"><div><strong>{ __( 'Turn abandoned checkout value into recovered orders', 'checkout-lift-for-woocommerce' ) }</strong><p>{ __( 'A separate add-on can automate recovery and add deeper reporting.', 'checkout-lift-for-woocommerce' ) }</p></div><a className="button button-primary" href="https://mahmoudgamal.net/products/checkout-lift-for-woocommerce" target="_blank" rel="noreferrer">{ __( 'Explore recovery add-ons', 'checkout-lift-for-woocommerce' ) }</a></div>;
}

export default function RevenueDashboard() {
	const AddonAnalytics = window.scfe_admin_extensions?.RevenueAnalytics;
	const [ period, setPeriod ] = useState( { mode: '30' } );
	const [ tab, setTab ] = useState( 'overview' );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ loading, setLoading ] = useState( true );
	const query = periodQuery( period );
	const usable = isUsable( period );

	useEffect( () => {
		if ( ! usable ) {
			return undefined;
		}

		let active = true;
		setLoading( true );
		setError( '' );
		apiFetch( { path: `${ PATH }?${ query }` } )
			.then( ( response ) => active && setData( response ) )
			.catch( ( requestError ) => active && setError( requestError.message ) )
			.finally( () => active && setLoading( false ) );
		return () => {
			active = false;
		};
	}, [ query, usable ] );

	const currency = data?.filters?.currency;
	const shown = 'bump' === tab && ! data?.bump ? 'overview' : tab;

	return <div className="scfe-app scfe-revenue">
		<div className="scfe-revenue__heading">
			<div><h1>{ __( 'Revenue Analytics', 'checkout-lift-for-woocommerce' ) }</h1><p className="scfe-app__lede">{ __( 'Measure checkout outcomes and the potential value sitting in abandoned checkouts.', 'checkout-lift-for-woocommerce' ) }</p></div>
			<div className="scfe-revenue__controls">
				{ loading && <Spinner /> }
				{ currency && <span className="scfe-revenue__currency">{ sprintf(
					/* translators: %s: currency code, such as EGP. */
					__( 'Store currency: %s', 'checkout-lift-for-woocommerce' ),
					currency
				) }</span> }
				<PeriodPicker period={ period } onChange={ setPeriod } custom={ !! AddonAnalytics } />
				<Hint text={ __( 'Each figure also shows the period of the same length just before. A rate is compared only when both periods have at least 30 finished checkouts. A change between periods is not proof of what caused it.', 'checkout-lift-for-woocommerce' ) } />
			</div>
		</div>
		{ error && <Notice status="error" isDismissible={ false }>{ error }</Notice> }
		{ data && ! data.tracking && <Notice status="warning" isDismissible={ false }>{ __( 'Checkout measurement is off. Enable recording in Recovery settings to collect new activity.', 'checkout-lift-for-woocommerce' ) }</Notice> }
		{ data?.totals && <>
			<div className="scfe-tabs" role="tablist" onKeyDown={ ( event ) => {
				const next = tabAfterKey( tabs( !! data.bump ).map( ( [ key ] ) => key ), shown, event.key, 'rtl' === event.currentTarget.ownerDocument.dir );

				if ( next ) {
					event.preventDefault();
					setTab( next );
					event.currentTarget.querySelector( `[data-tab="${ next }"]` )?.focus();
				}
			} }>{ tabs( !! data.bump ).map( ( [ key, label ] ) => <button type="button" role="tab" key={ key } data-tab={ key } tabIndex={ key === shown ? 0 : -1 } aria-selected={ key === shown } className={ key === shown ? 'is-on' : '' } onClick={ () => setTab( key ) }>{ label }{ 'revenue' === key && <span className="scfe-tag is-brand">Pro</span> }</button> ) }</div>
			<div className={ `scfe-tabpanel is-${ shown }` } role="tabpanel" key={ shown }>
				{ 'overview' === shown && <Overview data={ data } currency={ currency } /> }
				{ 'health' === shown && <CheckoutHealth friction={ data.friction } placementRate={ data.totals.placement_rate } days={ data.period?.days } /> }
				{ 'bump' === shown && <OrderBumpFigures bump={ data.bump } currency={ currency } /> }
				{ 'revenue' === shown && ! AddonAnalytics && <Upgrade /> }
				{ AddonAnalytics && <AddonAnalytics currency={ currency } bumpsOn={ !! data.bump } tab={ shown } range={ periodRange( period ) } /> }
			</div>
		</> }
	</div>;
}
