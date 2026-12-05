/**
 * Order Bump screen: the list of bumps and each bump's edit page.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';

import OrderBump from '../OrderBump';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const LIST = '/wp-admin/admin.php?page=scfe-order-bump';

const stored = {
	id: 'main',
	enabled: true,
	product_id: 12,
	title: 'Add a mug',
	description: 'Ships with your order.',
	image: 'product',
	image_id: 0,
	product_name: 'Mug',
	problem: '',
	image_url: '',
	product_image_url: 'https://example.test/mug.jpg',
	price_text: '$12.00',
	created: 'July 1, 2026 10:00',
	modified: 'July 2, 2026 11:00',
	saved: true,
};

// Lite's bump as the route reads it when none is saved: never saved, or deleted.
const none = { ...stored, enabled: false, product_id: 0, title: '', description: '', product_name: '', product_image_url: '', price_text: '', created: '', modified: '', saved: false };

const savedValues = { enabled: true, product_id: 12, title: 'Add a mug', description: 'Ships with your order.', image: 'product', image_id: 0 };

/**
 * Answer the bump route: the stored bump, and a save with what was sent.
 *
 * @param {Object} bump Stored bump.
 */
function serve( bump = stored ) {
	apiFetch.mockImplementation( ( request ) => Promise.resolve( 'POST' === request.method ? { ...bump, ...request.data } : bump ) );
}

/**
 * Pro's list API, holding these bumps; a save echoes the list, giving a new
 * bump the id `made`.
 *
 * @param {Object[]} bumps Pro's bumps.
 * @param {string}   show  How many are shown.
 * @return {Object} API.
 */
function proList( bumps, show = 'two' ) {
	return {
		MOST: 9,
		load: jest.fn( () => Promise.resolve( { bumps, show } ) ),
		save: jest.fn( ( list, chosen ) => Promise.resolve( { bumps: list.map( ( bump ) => ( { ...bump, id: bump.id || 'made' } ) ), show: chosen } ) ),
		blank: () => ( { enabled: false, product_id: 0, title: '', description: '', image: 'product', image_id: 0 } ),
		ShowChoice: ( { show: chosen, onChange } ) => (
			<select aria-label="Shown on one checkout" value={ chosen } onChange={ ( event ) => onChange( event.target.value ) }>
				<option value="two">two</option>
				<option value="all">all</option>
			</select>
		),
	};
}

const further = ( id, product, more = {} ) => ( { id, enabled: false, product_id: product, title: '', description: '', image: 'product', image_id: 0, product_name: `Product ${ product }`, problem: '', created: '', modified: '', ...more } );

const lastCall = () => apiFetch.mock.calls[ apiFetch.mock.calls.length - 1 ][ 0 ];

async function openEditPage() {
	render( <OrderBump /> );
	fireEvent.click( await screen.findByRole( 'link', { name: 'Add a mug' } ) );
	await screen.findByRole( 'heading', { name: 'Add a mug' } );
}

describe( 'Order Bump screen', () => {
	beforeEach( () => {
		apiFetch.mockReset();
		serve();
		window.history.replaceState( {}, '', LIST );
	} );

	afterEach( () => {
		delete window.scfe_admin_extensions;
	} );

	describe( 'the list', () => {
		it( 'lists each bump with its product, whether it is shown, and its dates', async () => {
			render( <OrderBump /> );

			const row = ( await screen.findByRole( 'link', { name: 'Add a mug' } ) ).closest( 'tr' );

			within( row ).getByText( 'Mug' );
			within( row ).getByText( 'July 1, 2026 10:00' );
			within( row ).getByText( 'July 2, 2026 11:00' );
			expect( within( row ).getByRole( 'checkbox', { name: 'Show “Add a mug” on checkout' } ).checked ).toBe( true );
			expect( screen.getByRole( 'link', { name: 'Add a mug' } ).getAttribute( 'href' ) ).toBe( `${ LIST }&bump=main` );
		} );

		it( 'shows a dash for a date a bump saved before dates were kept does not have', async () => {
			serve( { ...stored, created: '', modified: '' } );
			render( <OrderBump /> );

			const row = ( await screen.findByRole( 'link', { name: 'Add a mug' } ) ).closest( 'tr' );

			expect( within( row ).getAllByText( '—' ) ).toHaveLength( 2 );
		} );

		it( 'names a bump without a title by its product, and one without either as untitled', async () => {
			serve( { ...stored, title: '' } );
			const { unmount } = render( <OrderBump /> );

			await screen.findByRole( 'link', { name: 'Mug' } );
			unmount();

			serve( { ...stored, title: '', product_id: 0, product_name: '' } );
			render( <OrderBump /> );

			await screen.findByRole( 'link', { name: 'Untitled order bump' } );
		} );

		it( 'saves a bump switched off at once, with every stored value, and says so', async () => {
			render( <OrderBump /> );

			fireEvent.click( await screen.findByRole( 'checkbox', { name: 'Show “Add a mug” on checkout' } ) );

			await screen.findByText( '“Add a mug” is no longer shown on checkout.' );
			expect( lastCall() ).toEqual( { path: '/scfe/v1/order-bump', method: 'POST', data: { ...savedValues, enabled: false } } );
			expect( screen.getByRole( 'checkbox', { name: 'Show “Add a mug” on checkout' } ).checked ).toBe( false );
		} );

		it( 'puts the switch back and says why when the save fails', async () => {
			render( <OrderBump /> );
			const toggle = await screen.findByRole( 'checkbox', { name: 'Show “Add a mug” on checkout' } );

			apiFetch.mockRejectedValueOnce( new Error( 'The order bump could not be saved. Try again.' ) );
			fireEvent.click( toggle );

			await screen.findByText( 'The order bump could not be saved. Try again.' );
			expect( toggle.checked ).toBe( true );
		} );

		it( 'flags a bump that is not offered', async () => {
			serve( { ...stored, problem: 'unavailable' } );
			render( <OrderBump /> );

			await screen.findByText( 'Not offered' );
		} );

		it( 'offers Pro when a store without it asks for another bump, and stays on the list', async () => {
			render( <OrderBump /> );

			fireEvent.click( await screen.findByRole( 'button', { name: 'Add order bump' } ) );

			screen.getByText( 'More order bumps come with Checkout Lift Pro' );
			screen.getByRole( 'button', { name: 'See Checkout Lift Pro' } );
			expect( window.location.search ).toBe( '?page=scfe-order-bump' );
		} );

		it( 'keeps Lite’s one bump without Pro: it cannot be deleted', async () => {
			render( <OrderBump /> );

			await screen.findByRole( 'link', { name: 'Add a mug' } );

			expect( screen.queryByRole( 'button', { name: 'Delete' } ) ).toBeNull();
		} );

		it( 'lists no bump while none is saved, and adds Lite’s on its own page without asking for Pro', async () => {
			serve( none );
			render( <OrderBump /> );

			await screen.findByText( 'No order bumps yet. Add one to offer it on checkout.' );
			fireEvent.click( screen.getByRole( 'button', { name: 'Add order bump' } ) );

			await screen.findByRole( 'heading', { name: 'New order bump' } );
			expect( screen.queryByText( 'More order bumps come with Checkout Lift Pro' ) ).toBeNull();

			fireEvent.change( screen.getByLabelText( 'Title' ), { target: { value: 'A mug' } } );
			fireEvent.click( screen.getByRole( 'button', { name: 'Save order bump' } ) );

			await screen.findByText( 'Order bump saved.' );
			expect( lastCall() ).toEqual( { path: '/scfe/v1/order-bump', method: 'POST', data: { enabled: false, product_id: 0, title: 'A mug', description: '', image: 'product', image_id: 0 } } );
			expect( window.location.search ).toBe( '?page=scfe-order-bump&bump=main' );
		} );

		it( 'says why the list could not be read', async () => {
			apiFetch.mockRejectedValueOnce( new Error( 'Sorry, you are not allowed to do that.' ) );
			render( <OrderBump /> );

			await screen.findByText( 'Sorry, you are not allowed to do that.' );
		} );
	} );

	describe( 'the edit page', () => {
		it( 'opens from the bump name, with the bump in the address and no switch to show it', async () => {
			await openEditPage();

			expect( window.location.search ).toBe( '?page=scfe-order-bump&bump=main' );
			expect( screen.getByLabelText( 'Title' ).value ).toBe( 'Add a mug' );
			expect( screen.queryByRole( 'checkbox' ) ).toBeNull();
			screen.getByText( 'Shown on checkout' );
			screen.getByText( 'July 1, 2026 10:00' );
		} );

		it( 'opens straight from an address that names the bump', async () => {
			window.history.replaceState( {}, '', `${ LIST }&bump=main` );
			render( <OrderBump /> );

			await screen.findByRole( 'heading', { name: 'Add a mug' } );
		} );

		it( 'says so when the address names a bump that does not exist', async () => {
			window.history.replaceState( {}, '', `${ LIST }&bump=gone` );
			render( <OrderBump /> );

			await screen.findByText( 'This order bump does not exist. It may have been deleted.' );
		} );

		it( 'saves the stored values only, once something changed', async () => {
			await openEditPage();
			const save = screen.getByRole( 'button', { name: 'Save order bump' } );

			expect( save.disabled ).toBe( true );

			fireEvent.change( screen.getByLabelText( 'Title' ), { target: { value: 'Add a cup' } } );
			screen.getByText( 'You have unsaved changes.' );
			fireEvent.click( save );

			await screen.findByText( 'Order bump saved.' );
			expect( lastCall() ).toEqual( { path: '/scfe/v1/order-bump', method: 'POST', data: { ...savedValues, title: 'Add a cup' } } );
			screen.getByRole( 'heading', { name: 'Add a cup' } );
			expect( screen.queryByText( 'You have unsaved changes.' ) ).toBeNull();
		} );

		it( 'keeps the edits and says why when the save is refused', async () => {
			await openEditPage();

			apiFetch.mockRejectedValueOnce( new Error( 'Another order bump already offers this product. Choose another product.' ) );
			fireEvent.change( screen.getByLabelText( 'Title' ), { target: { value: 'Add a cup' } } );
			fireEvent.click( screen.getByRole( 'button', { name: 'Save order bump' } ) );

			await screen.findByText( 'Another order bump already offers this product. Choose another product.' );
			expect( screen.getByLabelText( 'Title' ).value ).toBe( 'Add a cup' );
		} );

		it( 'previews the offer from the values being edited', async () => {
			await openEditPage();

			fireEvent.change( screen.getByLabelText( 'Title' ), { target: { value: 'One more mug?' } } );

			const preview = within( document.querySelector( '.scfe-bump-preview' ) );

			preview.getByText( 'One more mug?' );
			preview.getByText( '$12.00' );
			preview.getByText( 'Ships with your order.' );
			expect( document.querySelector( '.scfe-bump-preview__image' ).getAttribute( 'src' ) ).toBe( 'https://example.test/mug.jpg' );

			fireEvent.change( screen.getByLabelText( 'Image' ), { target: { value: 'none' } } );

			expect( document.querySelector( '.scfe-bump-preview__image' ) ).toBeNull();
		} );

		it( 'returns to the list from the back link, and asks first when changes are not saved', async () => {
			await openEditPage();

			fireEvent.change( screen.getByLabelText( 'Title' ), { target: { value: 'Add a cup' } } );
			fireEvent.click( screen.getByRole( 'link', { name: '← All order bumps' } ) );

			screen.getByText( 'Leave without saving?' );
			fireEvent.click( screen.getByRole( 'button', { name: 'Cancel' } ) );

			expect( screen.queryByText( 'Leave without saving?' ) ).toBeNull();
			expect( screen.getByLabelText( 'Title' ).value ).toBe( 'Add a cup' );

			fireEvent.click( screen.getByRole( 'link', { name: '← All order bumps' } ) );
			fireEvent.click( screen.getByRole( 'button', { name: 'Leave without saving' } ) );

			await screen.findByRole( 'heading', { name: 'Order bumps' } );
			expect( window.location.search ).toBe( '?page=scfe-order-bump' );
		} );

		it( 'returns to the list when the browser goes back', async () => {
			await openEditPage();

			act( () => {
				window.history.replaceState( {}, '', LIST );
				window.dispatchEvent( new window.PopStateEvent( 'popstate' ) );
			} );

			await screen.findByRole( 'heading', { name: 'Order bumps' } );
		} );

		it( 'draws the fields an add-on adds and saves the values it names, with its preview note', async () => {
			serve( { ...stored, discount_amount: '10' } );
			window.scfe_admin_extensions = {
				OrderBumpFields: {
					keys: [ 'discount_amount' ],
					Fields: ( { values, onChange } ) => <input aria-label="Amount off" value={ values.discount_amount } onChange={ ( event ) => onChange( { discount_amount: event.target.value } ) } />,
					previewNote: ( values ) => `${ values.discount_amount }% off`,
				},
			};
			await openEditPage();

			fireEvent.change( screen.getByLabelText( 'Amount off' ), { target: { value: '25' } } );
			screen.getByText( '25% off' );
			fireEvent.click( screen.getByRole( 'button', { name: 'Save order bump' } ) );

			await screen.findByText( 'Order bump saved.' );
			expect( lastCall().data ).toEqual( { ...savedValues, discount_amount: '25' } );
		} );

		it( 'searches simple and variable published products as the merchant types and takes the one clicked', async () => {
			await openEditPage();

			apiFetch.mockResolvedValueOnce( [ { id: 13, name: 'Notebook', images: [] } ] );
			apiFetch.mockResolvedValueOnce( [ { id: 20, name: 'Shirt', images: [ { src: 'https://example.test/shirt.jpg' } ] } ] );
			fireEvent.change( screen.getByLabelText( 'Find a product' ), { target: { value: 'note & pen' } } );

			await screen.findByRole( 'button', { name: 'Notebook' } );
			const searches = apiFetch.mock.calls.slice( -2 ).map( ( [ request ] ) => request.path );

			expect( searches ).toEqual( [
				'/wc/v3/products?type=simple&status=publish&per_page=20&_fields=id,name,images&search=note%20%26%20pen',
				'/wc/v3/products?type=variable&status=publish&per_page=20&_fields=id,name,images&search=note%20%26%20pen',
			] );

			fireEvent.click( screen.getByRole( 'button', { name: 'Shirt' } ) );

			screen.getByRole( 'cell', { name: 'Shirt' } );
			expect( screen.queryByRole( 'button', { name: 'Notebook' } ) ).toBeNull();
			expect( screen.getByLabelText( 'Find a product' ).value ).toBe( '' );
			expect( document.querySelector( '.scfe-bump-preview__image' ).getAttribute( 'src' ) ).toBe( 'https://example.test/shirt.jpg' );
			screen.getByText( /The price shows once the order bump is saved/ );

			fireEvent.click( screen.getByRole( 'button', { name: 'Save order bump' } ) );

			await screen.findByText( 'Order bump saved.' );
			expect( lastCall().data.product_id ).toBe( 20 );
		} );

		it( 'does not search for fewer than three characters', async () => {
			await openEditPage();
			const calls = apiFetch.mock.calls.length;

			fireEvent.change( screen.getByLabelText( 'Find a product' ), { target: { value: 'no' } } );
			await new Promise( ( resolve ) => setTimeout( resolve, 400 ) );

			expect( apiFetch ).toHaveBeenCalledTimes( calls );
		} );

		it( 'says when a search finds nothing', async () => {
			await openEditPage();

			apiFetch.mockResolvedValueOnce( [] );
			apiFetch.mockResolvedValueOnce( [] );
			fireEvent.change( screen.getByLabelText( 'Find a product' ), { target: { value: 'zzz' } } );

			await screen.findByText( 'No products found.' );
		} );

		it( 'removes the chosen product so another can be chosen', async () => {
			await openEditPage();

			fireEvent.click( screen.getByRole( 'button', { name: 'Remove product' } ) );

			screen.getByText( 'No product chosen.' );
			screen.getByText( 'Choose a product to offer.' );
			screen.getByText( 'Choose a product to see the offer.' );
			fireEvent.click( screen.getByRole( 'button', { name: 'Save order bump' } ) );

			await screen.findByText( 'Order bump saved.' );
			expect( lastCall().data.product_id ).toBe( 0 );
		} );

		it( 'says why a chosen product is not offered', async () => {
			serve( { ...stored, problem: 'unavailable' } );
			await openEditPage();

			screen.getByText( /cannot be bought right now/ );
		} );

		it( 'takes an image from the media library when a custom image is chosen', async () => {
			const frame = {
				on: jest.fn( ( event, chosen ) => chosen() ),
				open: jest.fn(),
				state: () => ( { get: () => ( { first: () => ( { toJSON: () => ( { id: 44, url: 'https://example.test/full.jpg' } ) } ) } ) } ),
			};
			window.wp = { media: jest.fn( () => frame ) };
			await openEditPage();

			fireEvent.change( screen.getByLabelText( 'Image' ), { target: { value: 'custom' } } );
			fireEvent.click( screen.getByRole( 'button', { name: 'Choose image' } ) );

			expect( frame.open ).toHaveBeenCalled();
			expect( document.querySelector( '.scfe-bump-preview__image' ).getAttribute( 'src' ) ).toBe( 'https://example.test/full.jpg' );

			fireEvent.click( screen.getByRole( 'button', { name: 'Save order bump' } ) );

			await screen.findByText( 'Order bump saved.' );
			expect( lastCall().data ).toMatchObject( { image: 'custom', image_id: 44 } );
		} );
	} );

	describe( 'with Pro', () => {
		it( 'lists Pro’s bumps after the first and saves one switched on with the whole list', async () => {
			const more = proList( [ further( 'pens', 13 ), further( 'cups', 14 ) ] );
			window.scfe_admin_extensions = { OrderBumps: more };
			render( <OrderBump /> );

			const links = await screen.findAllByRole( 'link', { name: /Add a mug|Product 1/ } );

			expect( links.map( ( link ) => link.textContent ) ).toEqual( [ 'Add a mug', 'Product 13', 'Product 14' ] );

			fireEvent.click( screen.getByRole( 'checkbox', { name: 'Show “Product 14” on checkout' } ) );

			await screen.findByText( '“Product 14” is now shown on checkout.' );
			expect( more.save.mock.calls[ 0 ][ 0 ].map( ( bump ) => [ bump.id, bump.enabled ] ) ).toEqual( [ [ 'pens', false ], [ 'cups', true ] ] );
			expect( more.save.mock.calls[ 0 ][ 1 ] ).toBe( 'two' );
		} );

		it( 'moves a bump and saves the new order; the first bump stays first', async () => {
			const more = proList( [ further( 'pens', 13 ), further( 'cups', 14 ) ] );
			window.scfe_admin_extensions = { OrderBumps: more };
			render( <OrderBump /> );

			const up = await screen.findAllByRole( 'button', { name: 'Move up' } );

			expect( up ).toHaveLength( 2 );
			expect( up[ 0 ].disabled ).toBe( true );
			expect( screen.getAllByRole( 'button', { name: 'Move down' } )[ 1 ].disabled ).toBe( true );

			fireEvent.click( up[ 1 ] );

			await screen.findByText( 'The new order is saved.' );
			expect( more.save.mock.calls[ 0 ][ 0 ].map( ( bump ) => bump.id ) ).toEqual( [ 'cups', 'pens' ] );
		} );

		it( 'deletes a bump only once the merchant confirms', async () => {
			const more = proList( [ further( 'pens', 13 ) ] );
			window.scfe_admin_extensions = { OrderBumps: more };
			render( <OrderBump /> );

			const row = ( await screen.findByRole( 'link', { name: 'Product 13' } ) ).closest( 'tr' );

			fireEvent.click( within( row ).getByRole( 'button', { name: 'Delete' } ) );

			screen.getByText( 'Delete “Product 13”?' );
			fireEvent.click( screen.getByRole( 'button', { name: 'Cancel' } ) );

			expect( screen.queryByText( 'Delete “Product 13”?' ) ).toBeNull();
			expect( more.save ).not.toHaveBeenCalled();

			fireEvent.click( within( row ).getByRole( 'button', { name: 'Delete' } ) );
			fireEvent.click( screen.getByRole( 'button', { name: 'Delete order bump' } ) );

			await screen.findByText( 'Order bump deleted.' );
			expect( more.save.mock.calls[ 0 ][ 0 ] ).toEqual( [] );
			expect( screen.queryByRole( 'link', { name: 'Product 13' } ) ).toBeNull();
		} );

		it( 'deletes Lite’s bump too, and the next bump added takes its place', async () => {
			const more = proList( [ further( 'pens', 13 ) ] );
			window.scfe_admin_extensions = { OrderBumps: more };
			apiFetch.mockImplementation( ( request ) => {
				const answers = { DELETE: none, POST: { ...none, ...request.data, saved: true } };

				return Promise.resolve( answers[ request.method ] || stored );
			} );
			render( <OrderBump /> );

			const row = ( await screen.findByRole( 'link', { name: 'Add a mug' } ) ).closest( 'tr' );

			fireEvent.click( within( row ).getByRole( 'button', { name: 'Delete' } ) );
			fireEvent.click( screen.getByRole( 'button', { name: 'Delete order bump' } ) );

			await screen.findByText( 'Order bump deleted.' );
			expect( lastCall() ).toEqual( { path: '/scfe/v1/order-bump', method: 'DELETE' } );
			expect( screen.queryByRole( 'link', { name: 'Add a mug' } ) ).toBeNull();
			expect( screen.getByRole( 'button', { name: 'Move up' } ).disabled ).toBe( true );
			expect( more.save ).not.toHaveBeenCalled();

			fireEvent.click( screen.getByRole( 'button', { name: 'Add order bump' } ) );
			fireEvent.change( await screen.findByLabelText( 'Title' ), { target: { value: 'A mug' } } );
			fireEvent.click( screen.getByRole( 'button', { name: 'Save order bump' } ) );

			await screen.findByText( 'Order bump saved.' );
			expect( lastCall().path ).toBe( '/scfe/v1/order-bump' );
			expect( more.save ).not.toHaveBeenCalled();
			expect( window.location.search ).toBe( '?page=scfe-order-bump&bump=main' );
		} );

		it( 'saves the choice of how many bumps are shown', async () => {
			const more = proList( [ further( 'pens', 13 ) ] );
			window.scfe_admin_extensions = { OrderBumps: more };
			render( <OrderBump /> );

			fireEvent.change( await screen.findByLabelText( 'Shown on one checkout' ), { target: { value: 'all' } } );

			await screen.findByText( 'Saved.' );
			expect( more.save.mock.calls[ 0 ][ 1 ] ).toBe( 'all' );
		} );

		it( 'adds a bump on its own page, saved last in the list and then kept in the address', async () => {
			const more = proList( [ further( 'pens', 13 ) ] );
			window.scfe_admin_extensions = { OrderBumps: more };
			render( <OrderBump /> );

			fireEvent.click( await screen.findByRole( 'button', { name: 'Add order bump' } ) );

			await screen.findByRole( 'heading', { name: 'New order bump' } );
			expect( window.location.search ).toBe( '?page=scfe-order-bump&bump=new' );
			screen.getByText( 'Switch the order bump on in the list of order bumps.' );

			fireEvent.change( screen.getByLabelText( 'Title' ), { target: { value: 'A pen case' } } );
			fireEvent.click( screen.getByRole( 'button', { name: 'Save order bump' } ) );

			await screen.findByText( 'Order bump saved.' );
			expect( more.save.mock.calls[ 0 ][ 0 ].map( ( bump ) => bump.id || bump.title ) ).toEqual( [ 'pens', 'A pen case' ] );
			expect( window.location.search ).toBe( '?page=scfe-order-bump&bump=made' );
			screen.getByRole( 'heading', { name: 'A pen case' } );
		} );

		it( 'saves an edited bump of Pro’s in its place in the list', async () => {
			const more = proList( [ further( 'pens', 13 ), further( 'cups', 14 ) ] );
			window.scfe_admin_extensions = { OrderBumps: more };
			render( <OrderBump /> );

			fireEvent.click( await screen.findByRole( 'link', { name: 'Product 13' } ) );
			fireEvent.change( await screen.findByLabelText( 'Title' ), { target: { value: 'Pens' } } );
			fireEvent.click( screen.getByRole( 'button', { name: 'Save order bump' } ) );

			await screen.findByText( 'Order bump saved.' );
			expect( more.save.mock.calls[ 0 ][ 0 ].map( ( bump ) => [ bump.id, bump.title ] ) ).toEqual( [ [ 'pens', 'Pens' ], [ 'cups', '' ] ] );
			expect( apiFetch.mock.calls.filter( ( [ request ] ) => 'POST' === request.method ) ).toHaveLength( 0 );
		} );

		it( 'adds no more than ten bumps with the first', async () => {
			window.scfe_admin_extensions = { OrderBumps: proList( Array.from( { length: 9 }, ( unused, at ) => further( `b${ at }`, at + 20 ) ) ) };
			render( <OrderBump /> );

			await waitFor( () => expect( screen.getByRole( 'button', { name: 'Add order bump' } ).disabled ).toBe( true ) );
			screen.getByText( 'This store has ten order bumps, the most it can have. Delete one to add another.' );
		} );
	} );
} );
