/**
 * The list of order bumps: each bump's name, product, whether it is shown,
 * and its dates, with a button to add one.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, FormToggle, Notice } from '@wordpress/components';

import { MAIN, NEW, address, bumpName } from './orderBumpData';
import { warning } from './OrderBumpFields';
import BumpConfirm from './BumpConfirm';

/**
 * The upgrade card shown when a store without Pro asks for another bump.
 *
 * @return {JSX.Element} Card.
 */
function MoreBumpsUpgrade() {
	return (
		<div className="scfe-card scfe-upgrade-card scfe-bump-upgrade">
			<div className="scfe-card__head"><span className="scfe-card__title">{ __( 'More order bumps come with Checkout Lift Pro', 'checkout-lift-for-woocommerce' ) }</span></div>
			<div className="scfe-fields">
				<p>{ __( 'Pro adds up to nine more order bumps, each with its own discount and cart rules, and lets one checkout show more than one of them.', 'checkout-lift-for-woocommerce' ) }</p>
				<Button variant="primary" href="https://designtich.com/checkout-lift-for-woocommerce/" target="_blank" rel="noreferrer">{ __( 'See Checkout Lift Pro', 'checkout-lift-for-woocommerce' ) }</Button>
			</div>
		</div>
	);
}

/**
 * A link that opens a page of this screen without reloading it.
 *
 * @param {Object}   props          Component props.
 * @param {string}   props.id       Bump to open.
 * @param {Function} props.onOpen   Opens it.
 * @param {Object}   props.children Link text.
 * @return {JSX.Element} Link.
 */
function OpenLink( { id, onOpen, children } ) {
	const open = ( event ) => {
		event.preventDefault();
		onOpen( id );
	};

	return <a className="row-title" href={ address( id ) } onClick={ open }>{ children }</a>;
}

/**
 * The order bumps in the order checkout offers them. Switching a bump on or
 * off, moving or deleting one, and the choice of how many are shown are
 * saved at once; a failed save puts the list back as it was. A bump is
 * deleted only once the merchant confirms. With Pro every bump, Lite's
 * included, can be deleted; Lite alone keeps its one bump. While Lite's bump
 * is not saved, adding a bump fills it first, with or without Pro.
 *
 * @param {Object}      props          Component props.
 * @param {Object[]}    props.rows     Bumps, Lite's first.
 * @param {Object|null} props.more     Pro's list API, or null without Pro.
 * @param {string}      props.show     How many bumps one checkout shows (Pro).
 * @param {Function}    props.onOpen   Opens a bump's edit page, or NEW.
 * @param {Function}    props.onToggle Saves a bump switched on or off.
 * @param {Function}    props.onMove   Saves one of Pro's bumps moved by -1 or 1.
 * @param {Function}    props.onRemove Deletes a bump.
 * @param {Function}    props.onShow   Saves how many bumps one checkout shows.
 * @return {JSX.Element} List page.
 */
export default function BumpList( { rows, more, show, onOpen, onToggle, onMove, onRemove, onShow } ) {
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ upgrade, setUpgrade ] = useState( false );
	// The bump the merchant asked to delete, until they confirm or cancel.
	const [ deleting, setDeleting ] = useState( null );
	// Lite's bump, deleted or never saved, is not listed; adding one fills it first.
	const mainFree = MAIN !== rows[ 0 ]?.id;
	const firstOfPro = mainFree ? 0 : 1;
	const full = more && ! mainFree && rows.length - 1 >= more.MOST;

	// Run one save at a time, and say how it went.
	const saving = ( request, done ) => {
		setBusy( true );
		setNotice( null );
		request()
			.then( () => setNotice( { status: 'success', text: done } ) )
			.catch( ( error ) => setNotice( { status: 'error', text: error.message } ) )
			.finally( () => setBusy( false ) );
	};

	const toggle = ( bump, enabled ) => {
		const name = bumpName( bump );

		saving( () => onToggle( bump.id, enabled ), enabled ? sprintf( shown, name ) : sprintf( hidden, name ) );
	};

	const remove = ( bump ) => {
		setDeleting( null );
		saving( () => onRemove( bump.id ), __( 'Order bump deleted.', 'checkout-lift-for-woocommerce' ) );
	};

	const add = () => ( more || mainFree ? onOpen( NEW ) : setUpgrade( true ) );
	const shown = /* translators: %s: name of the order bump. */ __( '“%s” is now shown on checkout.', 'checkout-lift-for-woocommerce' );
	const hidden = /* translators: %s: name of the order bump. */ __( '“%s” is no longer shown on checkout.', 'checkout-lift-for-woocommerce' );
	const deleteTitle = /* translators: %s: name of the order bump. */ __( 'Delete “%s”?', 'checkout-lift-for-woocommerce' );
	const toggleLabel = /* translators: %s: name of the order bump. */ __( 'Show “%s” on checkout', 'checkout-lift-for-woocommerce' );

	return (
		<div className="scfe-app scfe-bump-list">
			<div className="scfe-bump-list__head">
				<h1>{ __( 'Order bumps', 'checkout-lift-for-woocommerce' ) }</h1>
				<Button variant="primary" icon="plus-alt2" onClick={ add } disabled={ busy || full }>
					{ __( 'Add order bump', 'checkout-lift-for-woocommerce' ) }
				</Button>
			</div>
			<p className="scfe-app__lede">{ __( 'Offer extra products above the Place order button. The shopper adds one with one tick; it is never ticked for them.', 'checkout-lift-for-woocommerce' ) }</p>

			{ upgrade && <MoreBumpsUpgrade /> }
			{ full && <p className="scfe-bump-list__note">{ __( 'This store has ten order bumps, the most it can have. Delete one to add another.', 'checkout-lift-for-woocommerce' ) }</p> }
			{ more && <more.ShowChoice show={ show } disabled={ busy } onChange={ ( choice ) => saving( () => onShow( choice ), __( 'Saved.', 'checkout-lift-for-woocommerce' ) ) } /> }
			{ notice && <Notice status={ notice.status } onRemove={ () => setNotice( null ) }>{ notice.text }</Notice> }

			<table className="scfe-table scfe-bump-table">
				<thead>
					<tr>
						<th>{ __( 'Name', 'checkout-lift-for-woocommerce' ) }</th>
						<th>{ __( 'Product', 'checkout-lift-for-woocommerce' ) }</th>
						<th>{ __( 'Shown', 'checkout-lift-for-woocommerce' ) }</th>
						<th>{ __( 'Created', 'checkout-lift-for-woocommerce' ) }</th>
						<th>{ __( 'Last modified', 'checkout-lift-for-woocommerce' ) }</th>
						{ more && <th><span className="screen-reader-text">{ __( 'Actions', 'checkout-lift-for-woocommerce' ) }</span></th> }
					</tr>
				</thead>
				<tbody>
					{ 0 === rows.length && (
						<tr><td colSpan={ more ? 6 : 5 }>{ __( 'No order bumps yet. Add one to offer it on checkout.', 'checkout-lift-for-woocommerce' ) }</td></tr>
					) }
					{ rows.map( ( bump, index ) => {
						const notOffered = warning( bump );

						return (
							<tr key={ bump.id }>
								<td><OpenLink id={ bump.id } onOpen={ onOpen }>{ bumpName( bump ) }</OpenLink></td>
								<td>
									{ bump.product_name || '—' }
									{ notOffered && <span className="scfe-bump-flag">{ __( 'Not offered', 'checkout-lift-for-woocommerce' ) }</span> }
								</td>
								<td>
									<FormToggle
										checked={ !! bump.enabled }
										disabled={ busy }
										aria-label={ sprintf( toggleLabel, bumpName( bump ) ) }
										onChange={ () => toggle( bump, ! bump.enabled ) }
									/>
								</td>
								<td>{ bump.created || '—' }</td>
								<td>{ bump.modified || '—' }</td>
								{ more && (
									<td className="scfe-bump-table__actions">
										{ MAIN !== bump.id && (
											<>
												<Button icon="arrow-up-alt2" size="small" label={ __( 'Move up', 'checkout-lift-for-woocommerce' ) } disabled={ busy || index <= firstOfPro } onClick={ () => saving( () => onMove( bump.id, -1 ), __( 'The new order is saved.', 'checkout-lift-for-woocommerce' ) ) } />
												<Button icon="arrow-down-alt2" size="small" label={ __( 'Move down', 'checkout-lift-for-woocommerce' ) } disabled={ busy || index === rows.length - 1 } onClick={ () => saving( () => onMove( bump.id, 1 ), __( 'The new order is saved.', 'checkout-lift-for-woocommerce' ) ) } />
											</>
										) }
										<Button icon="trash" size="small" isDestructive label={ __( 'Delete', 'checkout-lift-for-woocommerce' ) } disabled={ busy } onClick={ () => setDeleting( bump ) } />
									</td>
								) }
							</tr>
						);
					} ) }
				</tbody>
			</table>

			{ deleting && (
				<BumpConfirm
					title={ sprintf( deleteTitle, bumpName( deleting ) ) }
					text={ __( 'The order bump and its settings are removed. This cannot be undone.', 'checkout-lift-for-woocommerce' ) }
					confirmLabel={ __( 'Delete order bump', 'checkout-lift-for-woocommerce' ) }
					isDestructive
					onConfirm={ () => remove( deleting ) }
					onCancel={ () => setDeleting( null ) }
				/>
			) }
		</div>
	);
}
