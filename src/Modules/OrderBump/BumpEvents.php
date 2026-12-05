<?php
/**
 * Impressions and acceptances of the order bump.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\CheckoutEvent;
use DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\CheckoutEventRecorder;

/**
 * Records that a shopper was shown the bump, and that they accepted it, as
 * events of their checkout attempt.
 *
 * The recorder applies the store's recording rules, so a store manager or an
 * excluded visitor sees and can accept the bump without being counted, and
 * the event store keeps each of the two at most once per attempt.
 */
final class BumpEvents {

	/**
	 * Fired when the offer is drawn for a shopper.
	 */
	public const SHOWN = 'scfe_order_bump_shown';

	/**
	 * Fired when a shopper's yes put the bump in the cart.
	 */
	public const ACCEPTED = 'scfe_order_bump_accepted';

	/**
	 * Create the recorder.
	 *
	 * @param CheckoutEventRecorder $recorder Records events for the visitor's attempt.
	 */
	public function __construct( private CheckoutEventRecorder $recorder ) {
	}

	/**
	 * Record an impression.
	 *
	 * Counted when the checkout page itself is drawn. The classic checkout
	 * draws the offer again with every order review refresh; those are the
	 * same impression and are not sent to the database.
	 *
	 * @param mixed $bump_id Bump id.
	 */
	public function shown( $bump_id ): void {
		if ( wp_doing_ajax() ) {
			return;
		}

		$this->recorder->record( CheckoutEvent::bump_shown( is_string( $bump_id ) ? $bump_id : '' ) );
	}

	/**
	 * Record an acceptance.
	 *
	 * @param mixed $bump_id Bump id.
	 */
	public function accepted( $bump_id ): void {
		$this->recorder->record( CheckoutEvent::bump_accepted( is_string( $bump_id ) ? $bump_id : '' ) );
	}
}
