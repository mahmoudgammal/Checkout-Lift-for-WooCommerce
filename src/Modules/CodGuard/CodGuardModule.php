<?php
/**
 * Cash on delivery confirmation.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\RetentionSweep;
use DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueWorker;

/**
 * Asks a cash on delivery customer to confirm the order, can keep it on hold
 * until then, flags orders nobody confirmed, and counts how they ended.
 *
 * Starting follows the merchant's switch. Links already sent, outcomes,
 * the returned status and personal data are handled whatever the switch
 * says, so stored rows stay correct after it is turned off.
 */
final class CodGuardModule implements Module {

	/**
	 * Create the module.
	 *
	 * @param CodStarter     $starter    Starts confirmations.
	 * @param CodWorker      $worker     Sends and flags.
	 * @param CodLink        $link       Answers links.
	 * @param CodOutcome     $outcome    Follows order statuses.
	 * @param ReturnedStatus $returned   The returned status.
	 * @param CodOrderScreen $screen     Order screen box.
	 * @param CodResend      $resend     Sending again.
	 * @param CodReviewList  $review     Orders list filter and column.
	 * @param CodController  $controller REST routes.
	 * @param CodPrivacy     $privacy    Personal data.
	 */
	public function __construct(
		private CodStarter $starter,
		private CodWorker $worker,
		private CodLink $link,
		private CodOutcome $outcome,
		private ReturnedStatus $returned,
		private CodOrderScreen $screen,
		private CodResend $resend,
		private CodReviewList $review,
		private CodController $controller,
		private CodPrivacy $privacy
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'cod-guard';
	}

	/**
	 * {@inheritDoc}
	 */
	public function dependencies(): array {
		return array( 'database' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		add_action( 'woocommerce_checkout_order_processed', array( $this->starter, 'classic' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this->starter, 'blocks' ) );
		add_filter( 'woocommerce_cod_process_payment_order_status', array( $this->starter, 'pay_page' ), 5, 2 );
		add_filter( 'woocommerce_cod_process_payment_order_status', array( $this->starter, 'hold_status' ), 10, 2 );

		add_filter( 'cron_schedules', array( RescueWorker::class, 'add_schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- 15 minutes, the interval payment reminders already add.
		add_action( CodWorker::HOOK, array( $this->worker, 'run' ) );
		add_action( CodWorker::SEND_HOOK, array( $this->worker, 'send' ) );
		// Scheduling touches options, so it is kept off customer requests.
		add_action( 'admin_init', array( $this->worker, 'sync_schedule' ) );

		add_action( 'template_redirect', array( $this->link, 'maybe_answer' ), 0 );

		add_action( 'woocommerce_order_status_changed', array( $this->outcome, 'status_changed' ), 10, 3 );
		add_action( 'woocommerce_before_delete_order', array( $this->outcome, 'order_deleted' ) );
		// Fired by Pro's post-purchase offers after adding a line to a placed order.
		add_action( 'scfe_cod_guard_order_total_changed', array( $this->outcome, 'total_changed' ) );
		add_action( 'before_delete_post', array( $this->outcome, 'post_deleted' ) );

		add_filter( 'woocommerce_register_shop_order_post_statuses', array( $this->returned, 'register' ) );
		add_filter( 'wc_order_statuses', array( $this->returned, 'add_to_list' ) );
		add_action( 'woocommerce_order_status_' . ReturnedStatus::SLUG, array( $this->returned, 'restore_stock' ) );
		add_filter( 'woocommerce_analytics_excluded_order_statuses', array( $this->returned, 'exclude_from_reports' ) );

		add_action( 'add_meta_boxes', array( $this->screen, 'add_box' ), 10, 2 );
		add_action( 'admin_post_' . CodResend::ACTION, array( $this->resend, 'handle' ) );

		add_action( 'woocommerce_order_list_table_restrict_manage_orders', array( $this->review, 'dropdown' ) );
		add_action( 'restrict_manage_posts', array( $this->review, 'dropdown' ) );
		add_filter( 'woocommerce_shop_order_list_table_prepare_items_query_args', array( $this->review, 'hpos_args' ) );
		add_filter( 'request', array( $this->review, 'posts_vars' ) );
		add_filter( 'woocommerce_shop_order_list_table_columns', array( $this->review, 'columns' ) );
		add_filter( 'manage_edit-shop_order_columns', array( $this->review, 'columns' ) );
		add_action( 'woocommerce_shop_order_list_table_custom_column', array( $this->review, 'hpos_cell' ), 10, 2 );
		add_action( 'manage_shop_order_posts_custom_column', array( $this->review, 'posts_cell' ), 10, 2 );

		add_action( 'rest_api_init', array( $this->controller, 'register_routes' ) );

		add_action( RetentionSweep::HOOK, array( $this->privacy, 'sweep' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this->privacy, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this->privacy, 'register_eraser' ) );
		add_action( 'admin_init', array( $this->privacy, 'add_policy_text' ) );
	}
}
