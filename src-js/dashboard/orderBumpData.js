/**
 * What the order bump list and edit pages share: the stored values of a bump,
 * its name, and the address of each page.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { __ } from '@wordpress/i18n';

// Id of Lite's own bump, the first of the list.
export const MAIN = 'main';
// The edit page of a bump that is not saved yet.
export const NEW = 'new';

const STORED = [ 'enabled', 'product_id', 'title', 'description', 'image', 'image_id' ];

/**
 * The values a bump route stores: Lite's, and those an add-on names.
 *
 * @return {string[]} Keys.
 */
export function storedKeys() {
	return [ ...STORED, ...( window.scfe_admin_extensions?.OrderBumpFields?.keys || [] ) ];
}

/**
 * A bump's stored values only.
 *
 * @param {Object} bump Bump as the screen holds it.
 * @return {Object} Values a route takes.
 */
export function storedValues( bump ) {
	return Object.fromEntries( storedKeys().map( ( key ) => [ key, bump[ key ] ] ) );
}

/**
 * What the list and the edit page call a bump: its title, or its product's
 * name when it has none.
 *
 * @param {Object} bump Bump.
 * @return {string} Name.
 */
export function bumpName( bump ) {
	return bump.title || bump.product_name || __( 'Untitled order bump', 'checkout-lift-for-woocommerce' );
}

/**
 * The bump whose page is open, from the address: empty for the list.
 *
 * @return {string} Bump id, NEW, or an empty string.
 */
export function openBump() {
	return new URLSearchParams( window.location.search ).get( 'bump' ) || '';
}

/**
 * The address of a bump's edit page, or of the list for an empty id.
 *
 * @param {string} id Bump id, NEW, or an empty string.
 * @return {string} Address on this admin page.
 */
export function address( id ) {
	const url = new URL( window.location.href );

	if ( id ) {
		url.searchParams.set( 'bump', id );
	} else {
		url.searchParams.delete( 'bump' );
	}

	return url.pathname + url.search;
}
