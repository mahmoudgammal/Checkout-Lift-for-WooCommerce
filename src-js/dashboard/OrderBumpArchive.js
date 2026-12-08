/**
 * The archive of deleted order bumps, under the list of bumps.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, Notice } from '@wordpress/components';

import BumpConfirm from './BumpConfirm';

/**
 * The name a deleted bump is listed under.
 *
 * @param {Object} entry Deleted bump as the route reads it.
 * @return {string} Name.
 */
function entryName( entry ) {
	return entry.name || __( 'Untitled order bump', 'checkout-lift-for-woocommerce' );
}

/**
 * Deleted bumps, kept so their figures stay in analytics under their names.
 * One can be deleted for good, its figures with it, once the merchant
 * confirms; orders are not changed. A deleted bump cannot be restored.
 *
 * @param {Object}   props         Component props.
 * @param {Object[]} props.entries Deleted bumps, newest first.
 * @param {Function} props.onPurge Deletes one for good, by id.
 * @return {JSX.Element|null} Archive, or nothing while it is empty.
 */
export default function BumpArchive( { entries, onPurge } ) {
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	// The entry the merchant asked to delete for good, until they confirm or cancel.
	const [ purging, setPurging ] = useState( null );

	if ( 0 === entries.length && ! notice ) {
		return null;
	}

	const purge = ( entry ) => {
		setPurging( null );
		setBusy( true );
		setNotice( null );
		onPurge( entry.id )
			.then( () => setNotice( { status: 'success', text: __( 'The order bump and its figures are deleted.', 'checkout-lift-for-woocommerce' ) } ) )
			.catch( ( error ) => setNotice( { status: 'error', text: error.message } ) )
			.finally( () => setBusy( false ) );
	};

	const purgeTitle = /* translators: %s: name of the deleted order bump. */ __( 'Delete “%s” for good?', 'checkout-lift-for-woocommerce' );

	return (
		<div className="scfe-bump-archive">
			<h2>{ __( 'Archive', 'checkout-lift-for-woocommerce' ) }</h2>
			<p className="scfe-bump-list__note">{ __( 'Deleted order bumps. Their figures stay in Revenue Analytics until you delete them for good.', 'checkout-lift-for-woocommerce' ) }</p>
			{ notice && <Notice status={ notice.status } onRemove={ () => setNotice( null ) }>{ notice.text }</Notice> }

			{ entries.length > 0 && (
				<table className="scfe-table scfe-bump-table">
					<thead>
						<tr>
							<th>{ __( 'Name', 'checkout-lift-for-woocommerce' ) }</th>
							<th>{ __( 'Deleted', 'checkout-lift-for-woocommerce' ) }</th>
							<th><span className="screen-reader-text">{ __( 'Actions', 'checkout-lift-for-woocommerce' ) }</span></th>
						</tr>
					</thead>
					<tbody>
						{ entries.map( ( entry ) => (
							<tr key={ entry.id }>
								<td>{ entryName( entry ) }</td>
								<td>{ entry.archived || '—' }</td>
								<td className="scfe-bump-table__actions">
									<Button size="small" isDestructive variant="tertiary" disabled={ busy } onClick={ () => setPurging( entry ) }>
										{ __( 'Delete permanently', 'checkout-lift-for-woocommerce' ) }
									</Button>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }

			{ purging && (
				<BumpConfirm
					title={ sprintf( purgeTitle, entryName( purging ) ) }
					text={ __( 'Its figures are removed from Revenue Analytics. Orders are not changed. This cannot be undone.', 'checkout-lift-for-woocommerce' ) }
					confirmLabel={ __( 'Delete permanently', 'checkout-lift-for-woocommerce' ) }
					isDestructive
					onConfirm={ () => purge( purging ) }
					onCancel={ () => setPurging( null ) }
				/>
			) }
		</div>
	);
}
