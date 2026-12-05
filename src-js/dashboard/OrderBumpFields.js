/**
 * The fields of one order bump, on its edit page.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import {
	Button,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
	TextareaControl,
} from '@wordpress/components';

// A search starts this long after the last key, for a term at least this long.
const SEARCH_DELAY = 300;
const SEARCH_LENGTH = 3;

/**
 * Why the bump is not offered, in the merchant's words.
 *
 * @param {Object} values Bump as the route returned it.
 * @return {string} Warning, or an empty string.
 */
export function warning( values ) {
	if ( 'missing' === values.problem ) {
		return __( 'The chosen product no longer exists. Choose another product.', 'checkout-lift-for-woocommerce' );
	}

	if ( 'type' === values.problem ) {
		return __( 'The chosen product is not a simple or variable product, so it is not offered. Choose a simple or variable product.', 'checkout-lift-for-woocommerce' );
	}

	if ( 'unavailable' === values.problem ) {
		return __( 'The chosen product cannot be bought right now (not published, out of stock or on backorder; for a variable product, none of its variations can be bought), so it is not offered until it can be.', 'checkout-lift-for-woocommerce' );
	}

	return values.enabled && ! values.product_id
		? __( 'Choose a product to offer.', 'checkout-lift-for-woocommerce' )
		: '';
}

/**
 * Find a simple or variable product by name and choose it.
 *
 * Typing searches; a result that is clicked becomes the offered product and
 * is listed under the search box, where it can be removed to choose another.
 *
 * @param {Object}   props          Component props.
 * @param {Object}   props.values   Bump being edited.
 * @param {Function} props.onChoose Receives the chosen product as the products route returned it; null removes it.
 * @param {Function} props.onError  Receives a failed search's message.
 * @return {JSX.Element} Search box, results and the chosen product.
 */
function ProductPicker( { values, onChoose, onError } ) {
	const [ term, setTerm ] = useState( '' );
	// Products the last search found; null while no search is shown.
	const [ found, setFound ] = useState( null );
	const [ searching, setSearching ] = useState( false );

	useEffect( () => {
		const wanted = term.trim();

		if ( wanted.length < SEARCH_LENGTH ) {
			setFound( null );

			return undefined;
		}

		// An answer to an earlier term must not replace a later one's.
		let current = true;
		const timer = window.setTimeout( () => {
			setSearching( true );

			// The products route takes one type at a time.
			Promise.all(
				[ 'simple', 'variable' ].map( ( type ) =>
					apiFetch( { path: `/wc/v3/products?type=${ type }&status=publish&per_page=20&_fields=id,name,images&search=${ encodeURIComponent( wanted ) }` } )
				)
			)
				.then( ( lists ) => current && setFound( lists.flat() ) )
				.catch( ( error ) => current && onError( error.message ) )
				.finally( () => current && setSearching( false ) );
		}, SEARCH_DELAY );

		return () => {
			current = false;
			window.clearTimeout( timer );
			setSearching( false );
		};
		// Only a new term starts a search; onError is the parent's own handler.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ term ] );

	const choose = ( product ) => {
		onChoose( product );
		setTerm( '' );
	};

	return (
		<>
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __( 'Find a product', 'checkout-lift-for-woocommerce' ) }
				help={ __( 'Type a product name. Simple and variable published products; the shopper chooses the variation of a variable product in the offer.', 'checkout-lift-for-woocommerce' ) }
				value={ term }
				onChange={ setTerm }
			/>
			{ searching && <Spinner /> }
			{ found && ! found.length && <p className="scfe-bump-results__none">{ __( 'No products found.', 'checkout-lift-for-woocommerce' ) }</p> }
			{ found && found.length > 0 && (
				<ul className="scfe-bump-results">
					{ found.map( ( product ) => (
						<li key={ product.id }>
							<Button variant="tertiary" onClick={ () => choose( product ) }>
								{ product.name }
							</Button>
						</li>
					) ) }
				</ul>
			) }
			{ values.product_id ? (
				<table className="scfe-table scfe-bump-product">
					<thead>
						<tr>
							<th>{ __( 'Product to offer', 'checkout-lift-for-woocommerce' ) }</th>
							<th />
						</tr>
					</thead>
					<tbody>
						<tr>
							<td>{ values.product_name || `#${ values.product_id }` }</td>
							<td className="scfe-bump-product__remove">
								<Button
									icon="trash"
									isDestructive
									label={ __( 'Remove product', 'checkout-lift-for-woocommerce' ) }
									onClick={ () => onChoose( null ) }
								/>
							</td>
						</tr>
					</tbody>
				</table>
			) : (
				<p className="scfe-bump-results__none">{ __( 'No product chosen.', 'checkout-lift-for-woocommerce' ) }</p>
			) }
		</>
	);
}

/**
 * Choose which image the offer shows.
 *
 * @param {Object}   props          Component props.
 * @param {Object}   props.values   Bump being edited.
 * @param {Function} props.onChange Receives the changed values.
 * @return {JSX.Element} Image choice.
 */
function ImageChoice( { values, onChange } ) {
	const pick = () => {
		const frame = window.wp.media( {
			title: __( 'Choose the offer image', 'checkout-lift-for-woocommerce' ),
			library: { type: 'image' },
			multiple: false,
		} );

		frame.on( 'select', () => {
			const picked = frame.state().get( 'selection' ).first().toJSON();

			onChange( { image_id: picked.id, image_url: picked.sizes?.thumbnail?.url || picked.url } );
		} );
		frame.open();
	};

	return (
		<>
			<SelectControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __( 'Image', 'checkout-lift-for-woocommerce' ) }
				value={ values.image }
				options={ [
					{ value: 'product', label: __( 'The product image', 'checkout-lift-for-woocommerce' ) },
					{ value: 'none', label: __( 'No image', 'checkout-lift-for-woocommerce' ) },
					{ value: 'custom', label: __( 'An image from the media library', 'checkout-lift-for-woocommerce' ) },
				] }
				onChange={ ( image ) => onChange( { image } ) }
			/>
			{ 'custom' === values.image && (
				<div className="scfe-bump-image">
					{ values.image_url && <img src={ values.image_url } alt="" /> }
					<Button variant="secondary" onClick={ pick }>
						{ __( 'Choose image', 'checkout-lift-for-woocommerce' ) }
					</Button>
				</div>
			) }
		</>
	);
}

/**
 * The values a chosen product gives the bump: its id and name, and what the
 * preview shows until the bump is saved. The price is the shop's formatted
 * price, which only the saved bump carries, so it waits for the save.
 *
 * @param {Object|null} product Product as the products route returned it, or null to remove it.
 * @return {Object} Changed values.
 */
function chosen( product ) {
	return {
		product_id: product ? product.id : 0,
		product_name: product ? product.name : '',
		product_image_url: product?.images?.[ 0 ]?.src || '',
		price_text: '',
		problem: '',
	};
}

/**
 * The fields of one bump: its product, and what the shopper sees, with a
 * warning when it is not offered. Whether it is shown is switched in the
 * list. Pro adds fields of its own to every bump through
 * `window.scfe_admin_extensions.OrderBumpFields` (its `Fields` component and
 * the `keys` it stores).
 *
 * @param {Object}   props          Component props.
 * @param {Object}   props.values   Bump being edited.
 * @param {Function} props.onChange Receives the changed values.
 * @param {Function} props.onError  Receives a failed product search's message.
 * @return {JSX.Element} The bump's fields.
 */
export default function BumpFields( { values, onChange, onError } ) {
	const notOffered = warning( values );
	const Extra = window.scfe_admin_extensions?.OrderBumpFields?.Fields;

	return (
		<>
			{ notOffered && <Notice status="warning" isDismissible={ false }>{ notOffered }</Notice> }

			<div className="scfe-card">
				<div className="scfe-card__head">
					<span className="scfe-card__title">{ __( 'Product', 'checkout-lift-for-woocommerce' ) }</span>
				</div>
				<div className="scfe-fields">
					<ProductPicker
						values={ values }
						onChoose={ ( product ) => onChange( chosen( product ) ) }
						onError={ onError }
					/>
				</div>
			</div>

			<div className="scfe-card">
				<div className="scfe-card__head">
					<span className="scfe-card__title">{ __( 'What the shopper sees', 'checkout-lift-for-woocommerce' ) }</span>
				</div>
				<div className="scfe-fields">
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Title', 'checkout-lift-for-woocommerce' ) }
						help={ __( 'Leave empty to use the product name.', 'checkout-lift-for-woocommerce' ) }
						maxLength={ 120 }
						value={ values.title }
						onChange={ ( title ) => onChange( { title } ) }
					/>
					<TextareaControl
						__nextHasNoMarginBottom
						rows={ 3 }
						label={ __( 'Description', 'checkout-lift-for-woocommerce' ) }
						maxLength={ 500 }
						value={ values.description }
						onChange={ ( description ) => onChange( { description } ) }
					/>
					<ImageChoice values={ values } onChange={ onChange } />
				</div>
			</div>

			{ Extra && <Extra values={ values } onChange={ onChange } /> }
		</>
	);
}
