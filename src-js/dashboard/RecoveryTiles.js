/**
 * The three counts at the top of the Recovery screen.
 *
 * @package SimpleCheckoutFieldsEditor
 */

import { __, sprintf } from '@wordpress/i18n';

import StatTile from './StatTile';
import { formatAmount } from './format';

/**
 * Counts of tracked checkouts by where they stand.
 *
 * The value of abandoned checkouts is what was in the carts, which is not
 * money the store lost or will get back, and the tile says so.
 *
 * @param {Object} props         Props.
 * @param {Object} props.summary Counts, values and currency from the stats route.
 * @return {JSX.Element} Tiles.
 */
export default function RecoveryTiles( { summary } ) {
	const { carts, value, currency } = summary;

	return <div className="scfe-stats">
		<StatTile label={ __( 'Abandoned checkouts', 'checkout-lift-for-woocommerce' ) } value={ carts.abandoned } help={ sprintf(
			/* translators: %s: value of the abandoned carts, with its currency. */
			__( '%s of captured cart value: potential, not guaranteed lost or recoverable revenue', 'checkout-lift-for-woocommerce' ),
			formatAmount( value.abandoned, currency )
		) } emphasis />
		<StatTile label={ __( 'In progress', 'checkout-lift-for-woocommerce' ) } value={ carts.open } help={ __( 'Still being filled in', 'checkout-lift-for-woocommerce' ) } />
		<StatTile label={ __( 'Orders placed', 'checkout-lift-for-woocommerce' ) } value={ carts.completed } help={ __( 'Tracked checkouts that became orders', 'checkout-lift-for-woocommerce' ) } />
	</div>;
}
