<?php
/**
 * What the store learns from the order bump.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * Registers the bump's order line marker, its stored revenue and its two
 * events.
 */
final class BumpTracking {

	/**
	 * Create the tracking.
	 *
	 * @param BumpOrderLine     $line   Marks the bump's order line.
	 * @param BumpOrderRecorder $orders Keeps stored bump revenue in step with orders.
	 * @param BumpEvents        $events Impressions and acceptances.
	 */
	public function __construct(
		private BumpOrderLine $line,
		private BumpOrderRecorder $orders,
		private BumpEvents $events
	) {
	}

	/**
	 * Register the tracking hooks.
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this->line, 'mark' ), 10, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this->line, 'hide' ) );

		// After the attempt tracker (20) tied the attempt to the order.
		add_action( 'woocommerce_checkout_order_processed', array( $this->orders, 'from_classic_checkout' ), 30 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this->orders, 'from_store_api' ), 30 );
		add_action( BumpEvents::SHOWN, array( $this->events, 'shown' ) );
		add_action( BumpEvents::ACCEPTED, array( $this->events, 'accepted' ) );
	}
}
