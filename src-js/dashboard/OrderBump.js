/**
 * Order Bump screen: the list of order bumps, and the edit page of each.
 *
 * The page open is kept in the address (`&bump=<id>`), so a bump's page can
 * be bookmarked and the browser's Back button returns to the list.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Notice, Spinner } from '@wordpress/components';

import BumpList from './OrderBumpList';
import BumpEditor from './OrderBumpEditor';
import BumpArchive from './OrderBumpArchive';
import { MAIN, NEW, address, openBump, storedValues } from './orderBumpData';

const PATH = '/scfe/v1/order-bump';
const ARCHIVE_PATH = '/scfe/v1/order-bump/archive';

/**
 * Move one entry of a list by one place.
 *
 * @param {Object[]} list From the list.
 * @param {number}   from Where the entry is.
 * @param {number}   by   -1 to move it up, 1 down.
 * @return {Object[]} New list.
 */
function moved( list, from, by ) {
	const next = [ ...list ];
	const [ entry ] = next.splice( from, 1 );

	next.splice( from + by, 0, entry );

	return next;
}

/**
 * The bump a new edit page starts from: Lite's own while it is not saved,
 * otherwise one of Pro's, or none without Pro.
 *
 * @param {Object}      main Lite's bump as the route reads it.
 * @param {Object|null} more Pro's list API, or null without Pro.
 * @return {Object|null} Bump without an id, or null.
 */
function fresh( main, more ) {
	if ( ! main.saved ) {
		return { ...main, id: '' };
	}

	return more ? more.blank() : null;
}

/**
 * Order Bump screen. Lite stores the first bump; Pro, when active, adds a
 * list of further bumps through `window.scfe_admin_extensions.OrderBumps`
 * (`MOST`, `load()`, `save( bumps, show )` and `blank()`). How many bumps one
 * checkout shows is chosen on the Settings screen.
 * Lite's bump is listed once saved; with Pro it can be deleted, and the next
 * bump added takes its place first. A deleted bump is kept in the archive
 * under the list, its figures with it, until it is deleted for good.
 *
 * @return {JSX.Element} Screen.
 */
export default function OrderBump() {
	const more = window.scfe_admin_extensions?.OrderBumps || null;
	const [ main, setMain ] = useState( null );
	// Pro's bumps and how many one checkout shows; null without Pro.
	const [ list, setList ] = useState( null );
	// Deleted bumps, kept for their figures.
	const [ archive, setArchive ] = useState( [] );
	const [ error, setError ] = useState( '' );
	const [ open, setOpen ] = useState( openBump );
	// Changes when another page opens, so an edit page starts afresh.
	const [ visit, setVisit ] = useState( 0 );

	useEffect( () => {
		Promise.all( [ apiFetch( { path: PATH } ), more ? more.load() : null, apiFetch( { path: ARCHIVE_PATH } ) ] )
			.then( ( [ first, further, archived ] ) => {
				setMain( first );
				setList( further );
				setArchive( archived );
			} )
			.catch( ( failed ) => setError( failed.message ) );

		const followAddress = () => {
			setOpen( openBump() );
			setVisit( ( count ) => count + 1 );
		};

		window.addEventListener( 'popstate', followAddress );

		return () => window.removeEventListener( 'popstate', followAddress );
		// The extension is registered before this screen renders.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	if ( ! main ) {
		return error ? <Notice status="error" isDismissible={ false }>{ error }</Notice> : <Spinner />;
	}

	const go = ( id, { replace = false } = {} ) => {
		window.history[ replace ? 'replaceState' : 'pushState' ]( {}, '', address( id ) );
		setOpen( id );

		if ( ! replace ) {
			setVisit( visit + 1 );
		}
	};

	const saveMain = ( bump ) => apiFetch( { path: PATH, method: 'POST', data: storedValues( bump ) } ).then( ( saved ) => {
		setMain( saved );

		return saved;
	} );

	const saveList = ( bumps, show = list.show ) => more.save( bumps, show ).then( ( saved ) => {
		setList( saved );

		return saved;
	} );

	// A delete that fails can leave the bump switched off: the row is read again
	// to show it as kept, and the error still reaches the list.
	// A deleted bump joins the archive; a failed read leaves the archive as
	// shown, since the delete itself went through.
	const archived = ( result ) => apiFetch( { path: ARCHIVE_PATH } ).then( setArchive, () => {} ).then( () => result );

	const purge = ( id ) => apiFetch( { path: `${ ARCHIVE_PATH }/${ id }`, method: 'DELETE' } ).then( setArchive );

	const deleteMain = () => apiFetch( { path: PATH, method: 'DELETE' } ).then( setMain, ( failed ) =>
		apiFetch( { path: PATH } ).then( setMain, () => {} ).then( () => {
			throw failed;
		} )
	);

	const toggle = ( id, enabled ) => {
		if ( MAIN === id ) {
			setMain( { ...main, enabled } );

			return saveMain( { ...main, enabled } ).catch( ( failed ) => {
				setMain( main );
				throw failed;
			} );
		}

		const bumps = list.bumps.map( ( bump ) => ( bump.id === id ? { ...bump, enabled } : bump ) );

		setList( { ...list, bumps } );

		return saveList( bumps ).catch( ( failed ) => {
			setList( list );
			throw failed;
		} );
	};

	const save = ( draft ) => {
		if ( MAIN === draft.id ) {
			return saveMain( draft );
		}

		if ( ! draft.id && ! main.saved ) {
			// Lite's bump, deleted or never saved, is filled first.
			return saveMain( draft ).then( ( saved ) => {
				go( MAIN, { replace: true } );

				return saved;
			} );
		}

		if ( ! draft.id ) {
			// A new bump is stored last and given its id.
			return saveList( [ ...list.bumps, draft ] ).then( ( saved ) => {
				const made = saved.bumps[ saved.bumps.length - 1 ];

				go( made.id, { replace: true } );

				return made;
			} );
		}

		return saveList( list.bumps.map( ( bump ) => ( bump.id === draft.id ? draft : bump ) ) )
			.then( ( saved ) => saved.bumps.find( ( bump ) => bump.id === draft.id ) );
	};

	const rows = [ ...( main.saved ? [ { ...main, id: MAIN } ] : [] ), ...( list ? list.bumps : [] ) ];

	if ( open ) {
		const bump = NEW === open ? fresh( main, more ) : rows.find( ( row ) => row.id === open ) || null;

		return <BumpEditor key={ visit } bump={ bump } onSave={ save } onBack={ () => go( '' ) } />;
	}

	const at = ( id ) => list.bumps.findIndex( ( bump ) => bump.id === id );

	return (
		<BumpList
			rows={ rows }
			more={ more }
			onOpen={ go }
			onToggle={ toggle }
			onMove={ ( id, by ) => saveList( moved( list.bumps, at( id ), by ) ) }
			onRemove={ ( id ) => ( MAIN === id ? deleteMain() : saveList( list.bumps.filter( ( bump ) => bump.id !== id ) ) ).then( archived ) }
		>
			<BumpArchive entries={ archive } onPurge={ purge } />
		</BumpList>
	);
}
