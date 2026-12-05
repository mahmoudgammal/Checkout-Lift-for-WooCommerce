/**
 * The edit page of one order bump: its fields beside a preview of the offer.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Notice } from '@wordpress/components';

import BumpFields from './OrderBumpFields';
import BumpConfirm from './BumpConfirm';
import { address, bumpName, storedValues } from './orderBumpData';

/**
 * The image the offer shows for the bump's image choice.
 *
 * @param {Object} values Bump being edited.
 * @return {string} Image address, or an empty string for none.
 */
function offerImage( values ) {
	if ( 'custom' === values.image ) {
		return values.image_url || '';
	}

	return 'product' === values.image ? values.product_image_url || '' : '';
}

/**
 * A guide to the offer as the shopper sees it, drawn from the values being
 * edited. An add-on may add a short note, such as the discount, through
 * `window.scfe_admin_extensions.OrderBumpFields.previewNote`.
 *
 * @param {Object} props        Component props.
 * @param {Object} props.values Bump being edited.
 * @return {JSX.Element} Preview.
 */
function BumpPreview( { values } ) {
	if ( ! values.product_id ) {
		return <p className="scfe-bump-preview__empty">{ __( 'Choose a product to see the offer.', 'checkout-lift-for-woocommerce' ) }</p>;
	}

	const image = offerImage( values );
	const note = window.scfe_admin_extensions?.OrderBumpFields?.previewNote?.( values ) || '';

	return (
		<>
			<div className="scfe-bump-preview">
				<span className="scfe-bump-preview__tick" />
				{ image && <img className="scfe-bump-preview__image" src={ image } alt="" /> }
				<div className="scfe-bump-preview__text">
					<strong className="scfe-bump-preview__title">{ values.title || values.product_name }</strong>
					{ ( values.price_text || note ) && (
						<span className="scfe-bump-preview__price">
							{ values.price_text }
							{ note && <span className="scfe-bump-preview__note">{ note }</span> }
						</span>
					) }
					{ values.description && <span className="scfe-bump-preview__description">{ values.description }</span> }
				</div>
			</div>
			<p className="scfe-bump-preview__help">
				{ __( 'A guide to the offer. On checkout it takes your theme’s look.', 'checkout-lift-for-woocommerce' ) }
				{ ! values.price_text && ` ${ __( 'The price shows once the order bump is saved.', 'checkout-lift-for-woocommerce' ) }` }
			</p>
		</>
	);
}

/**
 * Whether the stored values being edited differ from the saved ones.
 *
 * @param {Object} draft Bump being edited.
 * @param {Object} saved Bump as saved.
 * @return {boolean} Whether there are unsaved changes.
 */
function changed( draft, saved ) {
	return JSON.stringify( storedValues( draft ) ) !== JSON.stringify( storedValues( saved ) );
}

/**
 * Where the bump stands: shown or not, and when it was created and last
 * changed.
 *
 * @param {Object} props      Component props.
 * @param {Object} props.bump Bump as saved.
 * @return {JSX.Element} Status rows.
 */
function BumpStatus( { bump } ) {
	return (
		<dl className="scfe-bump-status">
			<dt>{ __( 'Status', 'checkout-lift-for-woocommerce' ) }</dt>
			<dd>
				<span className={ bump.enabled ? 'scfe-bump-badge is-on' : 'scfe-bump-badge' }>
					{ bump.enabled ? __( 'Shown on checkout', 'checkout-lift-for-woocommerce' ) : __( 'Not shown', 'checkout-lift-for-woocommerce' ) }
				</span>
			</dd>
			<dt>{ __( 'Created', 'checkout-lift-for-woocommerce' ) }</dt>
			<dd>{ bump.created || '—' }</dd>
			<dt>{ __( 'Last modified', 'checkout-lift-for-woocommerce' ) }</dt>
			<dd>{ bump.modified || '—' }</dd>
		</dl>
	);
}

/**
 * The edit page of one bump. Its fields fill the main column; the side
 * column keeps the preview, the bump's status, the Save button and what the
 * save said in view.
 * Whether the bump is shown is switched in the list.
 *
 * @param {Object}      props        Component props.
 * @param {Object|null} props.bump   Bump to edit, a new one without an id, or null when there is none.
 * @param {Function}    props.onSave Saves the bump; resolves with it as saved.
 * @param {Function}    props.onBack Opens the list.
 * @return {JSX.Element} Edit page.
 */
export default function BumpEditor( { bump, onSave, onBack } ) {
	const [ draft, setDraft ] = useState( bump );
	const [ saved, setSaved ] = useState( bump );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	// Whether the merchant is asked to leave with unsaved changes.
	const [ leaving, setLeaving ] = useState( false );

	const back = ( event ) => {
		event.preventDefault();

		if ( draft && changed( draft, saved ) ) {
			setLeaving( true );
		} else {
			onBack();
		}
	};

	const backLink = (
		<a className="scfe-bump-edit__back" href={ address( '' ) } onClick={ back }>
			{ __( '← All order bumps', 'checkout-lift-for-woocommerce' ) }
		</a>
	);

	if ( ! draft ) {
		return (
			<div className="scfe-app scfe-bump-edit">
				{ backLink }
				<Notice status="warning" isDismissible={ false }>{ __( 'This order bump does not exist. It may have been deleted.', 'checkout-lift-for-woocommerce' ) }</Notice>
			</div>
		);
	}

	const unsaved = changed( draft, saved ) || ! saved.id;

	const save = () => {
		setSaving( true );
		setNotice( null );

		onSave( draft )
			.then( ( stored ) => {
				setDraft( stored );
				setSaved( stored );
				setNotice( { status: 'success', text: __( 'Order bump saved.', 'checkout-lift-for-woocommerce' ) } );
			} )
			.catch( ( error ) => setNotice( { status: 'error', text: error.message } ) )
			.finally( () => setSaving( false ) );
	};

	return (
		<div className="scfe-app scfe-bump-edit">
			{ backLink }
			<h1>{ saved.id ? bumpName( saved ) : __( 'New order bump', 'checkout-lift-for-woocommerce' ) }</h1>
			<div className="scfe-bump-edit__layout">
				<div className="scfe-bump-edit__main scfe-settings">
					<BumpFields
						values={ draft }
						onChange={ ( values ) => setDraft( { ...draft, ...values } ) }
						onError={ ( text ) => setNotice( { status: 'error', text } ) }
					/>
				</div>

				<aside className="scfe-bump-edit__side">
					<div className="scfe-card">
						<div className="scfe-card__head"><span className="scfe-card__title">{ __( 'Preview', 'checkout-lift-for-woocommerce' ) }</span></div>
						<div className="scfe-fields"><BumpPreview values={ draft } /></div>
					</div>

					<div className="scfe-card">
						<div className="scfe-fields">
							{ saved.id && <BumpStatus bump={ saved } /> }
							{ ! saved.enabled && <p className="scfe-bump-status__hint">{ __( 'Switch the order bump on in the list of order bumps.', 'checkout-lift-for-woocommerce' ) }</p> }
							<Button variant="primary" className="scfe-bump-edit__save" onClick={ save } isBusy={ saving } disabled={ saving || ! unsaved }>
								{ __( 'Save order bump', 'checkout-lift-for-woocommerce' ) }
							</Button>
							{ notice && <Notice status={ notice.status } onRemove={ () => setNotice( null ) }>{ notice.text }</Notice> }
							{ unsaved && saved.id && <p className="scfe-bump-status__unsaved">{ __( 'You have unsaved changes.', 'checkout-lift-for-woocommerce' ) }</p> }
						</div>
					</div>
				</aside>
			</div>

			{ leaving && (
				<BumpConfirm
					title={ __( 'Leave without saving?', 'checkout-lift-for-woocommerce' ) }
					text={ __( 'Your changes to this order bump are not saved and will be lost.', 'checkout-lift-for-woocommerce' ) }
					confirmLabel={ __( 'Leave without saving', 'checkout-lift-for-woocommerce' ) }
					isDestructive
					onConfirm={ onBack }
					onCancel={ () => setLeaving( false ) }
				/>
			) }
		</div>
	);
}
