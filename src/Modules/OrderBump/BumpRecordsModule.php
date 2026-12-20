<?php
/**
 * Keeps stored order bump revenue true to its orders.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\RetentionSweep;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\ModuleScheduleHooks;

/**
 * Runs whether or not the order bump is switched on: a refund or a deleted
 * order still changes what an earlier bump brought in, so the rows written
 * while the bump was on stay correct for the day it is switched on again.
 * Nothing here shows an offer or writes a new row.
 */
final class BumpRecordsModule implements Module {

	/**
	 * Create the module.
	 *
	 * @param BumpOrderRecorder $orders    Stores bump revenue.
	 * @param BumpRetention     $retention Deletes rows past the retention period.
	 */
	public function __construct( private BumpOrderRecorder $orders, private BumpRetention $retention ) {
	}

	/**
	 * Return the module ID.
	 */
	public function id(): string {
		return 'order-bump-records';
	}

	/**
	 * Return module dependencies.
	 *
	 * @return list<string>
	 */
	public function dependencies(): array {
		// The bump's revenue table is part of the plugin's schema.
		return array( 'database' );
	}

	/**
	 * Register the hooks that keep stored rows correct.
	 */
	public function boot(): void {
		add_action( 'woocommerce_order_refunded', array( $this->orders, 'refunded' ), 10, 2 );
		add_action( 'woocommerce_refund_deleted', array( $this->orders, 'refund_deleted' ), 10, 2 );
		add_action( 'woocommerce_before_delete_order', array( $this->orders, 'forget' ) );
		add_action( 'woocommerce_order_status_changed', array( $this->orders, 'status_changed' ), 10, 3 );
		// After retention (20) removed expired attempts.
		add_action( ModuleScheduleHooks::REVENUE_CLASSIFY, array( $this->orders, 'sweep' ), 30 );
		add_action( RetentionSweep::HOOK, array( $this->retention, 'sweep' ) );
	}
}
