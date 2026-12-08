/**
 * Order bump settings: how many bumps one checkout shows (Pro).
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Notice, Spinner } from '@wordpress/components';

/**
 * The choice of how many order bumps one checkout shows, kept with the other
 * settings (owner decision, 2026-12-06). Pro stores it with its list of
 * bumps, so the list is read first and saved back as it is, with the new
 * choice; the choice is saved as soon as it changes.
 *
 * @param {Object} props      Component props.
 * @param {Object} props.more Pro's list API: `load()`, `save( bumps, show )` and `ShowChoice`.
 * @return {JSX.Element} Settings tab.
 */
export default function OrderBumps( { more } ) {
	const [ list, setList ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	useEffect( () => {
		more.load()
			.then( setList )
			.catch( ( error ) => setNotice( { status: 'error', text: error.message } ) );
	}, [ more ] );

	const choose = ( show ) => {
		setBusy( true );
		setNotice( null );
		more.save( list.bumps, show )
			.then( ( saved ) => {
				setList( saved );
				setNotice( { status: 'success', text: __( 'Saved.', 'checkout-lift-for-woocommerce' ) } );
			} )
			.catch( ( error ) => setNotice( { status: 'error', text: error.message } ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<div className="scfe-settings">
			{ notice && <Notice status={ notice.status } onRemove={ () => setNotice( null ) }>{ notice.text }</Notice> }
			{ list ? <more.ShowChoice show={ list.show } disabled={ busy } onChange={ choose } /> : ! notice && <Spinner /> }
		</div>
	);
}
