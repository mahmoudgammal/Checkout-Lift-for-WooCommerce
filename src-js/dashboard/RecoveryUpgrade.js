/**
 * The recovery add-on card on the Recovery screen.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { __ } from '@wordpress/i18n';
import { Button } from '@wordpress/components';

/**
 * Offer the recovery add-on, unless it is already installed.
 *
 * `proActive` comes from the server (`scfe_is_pro`, which the add-on sets),
 * because the add-on's own admin script is not loaded on this screen.
 *
 * @return {JSX.Element|null} The card, or nothing when the add-on is active.
 */
export default function RecoveryUpgrade() {
	if ( window.scfe_admin?.proActive ) {
		return null;
	}

	return (
		<div className="scfe-card scfe-upgrade-card">
			<div className="scfe-card__head"><span className="scfe-card__title">{ __( 'You can see the potential value. The add-on helps recover it.', 'checkout-lift-for-woocommerce' ) }</span></div>
			<div className="scfe-fields">
				<p>{ __( 'Automated recovery emails, secure cart-resume links, and recovered-revenue reporting are provided by a separate add-on.', 'checkout-lift-for-woocommerce' ) }</p>
				<Button variant="primary" href="https://mahmoudgamal.net/products/checkout-lift-for-woocommerce" target="_blank" rel="noreferrer">{ __( 'Explore recovery add-ons', 'checkout-lift-for-woocommerce' ) }</Button>
			</div>
		</div>
	);
}
