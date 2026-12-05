/**
 * A question the merchant answers before an order bump action goes ahead.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { __ } from '@wordpress/i18n';
import { Button, Modal } from '@wordpress/components';

/**
 * Ask before deleting a bump or leaving unsaved changes.
 *
 * @param {Object}   props               Component props.
 * @param {string}   props.title         Question.
 * @param {string}   props.text          What follows from going ahead.
 * @param {string}   props.confirmLabel  Label of the button that goes ahead.
 * @param {boolean}  props.isDestructive Whether going ahead loses something.
 * @param {Function} props.onConfirm     Goes ahead.
 * @param {Function} props.onCancel      Closes the question.
 * @return {JSX.Element} Dialog.
 */
export default function BumpConfirm( { title, text, confirmLabel, isDestructive, onConfirm, onCancel } ) {
	return (
		<Modal title={ title } onRequestClose={ onCancel } className="scfe-modal scfe-bump-confirm" size="small">
			<p>{ text }</p>
			<div className="scfe-bump-confirm__actions">
				<Button variant="tertiary" onClick={ onCancel }>{ __( 'Cancel', 'checkout-lift-for-woocommerce' ) }</Button>
				<Button variant="primary" isDestructive={ isDestructive } onClick={ onConfirm }>{ confirmLabel }</Button>
			</div>
		</Modal>
	);
}
