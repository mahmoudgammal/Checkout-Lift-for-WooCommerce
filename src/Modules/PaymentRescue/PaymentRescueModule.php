<?php
/**
 * Failed payment reminders.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\RetentionSweep;

/**
 * Emails a customer whose card or online payment failed, with a link to pay
 * for the same order on WooCommerce's order-pay page.
 *
 * Starting and sending follow the merchant's switch. The hooks that end
 * rescues, answer links already sent, and handle personal data always run,
 * so rows already stored stay correct after the switch is turned off.
 */
final class PaymentRescueModule implements Module {

	/**
	 * Create the module.
	 *
	 * @param RescueStarter         $starter Starts rescues.
	 * @param RescueWorker          $worker  Sends reminders.
	 * @param RescueLink            $link    Answers reminder links.
	 * @param RescueOutcome         $outcome Ends rescues.
	 * @param RescueOrderScreen     $screen  Order screen box.
	 * @param RescuePrivacy         $privacy Personal data.
	 * @param RescueStatsController $stats   Figures route.
	 * @param RescueNotice          $notice  One-time notice.
	 */
	public function __construct(
		private RescueStarter $starter,
		private RescueWorker $worker,
		private RescueLink $link,
		private RescueOutcome $outcome,
		private RescueOrderScreen $screen,
		private RescuePrivacy $privacy,
		private RescueStatsController $stats,
		private RescueNotice $notice
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'payment-rescue';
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
		add_action( 'woocommerce_order_status_failed', array( $this->starter, 'start' ), 10, 2 );

		add_filter( 'cron_schedules', array( RescueWorker::class, 'add_schedule' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- 15 minutes, the same interval cart tracking adds.
		add_action( RescueWorker::HOOK, array( $this->worker, 'run' ) );
		// Scheduling touches options, so it is kept off customer requests.
		add_action( 'admin_init', array( $this->worker, 'sync_schedule' ) );

		add_action( 'template_redirect', array( $this->link, 'maybe_answer' ), 0 );

		add_action( 'woocommerce_order_status_changed', array( $this->outcome, 'status_changed' ), 10, 4 );
		add_action( 'woocommerce_before_delete_order', array( $this->outcome, 'order_removed' ) );
		add_action( 'woocommerce_trash_order', array( $this->outcome, 'order_removed' ) );
		add_action( 'wp_trash_post', array( $this->outcome, 'post_removed' ) );
		add_action( 'before_delete_post', array( $this->outcome, 'post_removed' ) );
		add_action( 'scfe_email_unsubscribed', array( $this->outcome, 'unsubscribed' ) );

		add_action( 'add_meta_boxes', array( $this->screen, 'add_box' ), 10, 2 );
		add_action( 'admin_post_' . RescueOrderScreen::STOP_ACTION, array( $this->screen, 'handle_stop' ) );

		add_action( RetentionSweep::HOOK, array( $this->privacy, 'sweep' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this->privacy, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this->privacy, 'register_eraser' ) );
		add_action( 'admin_init', array( $this->privacy, 'add_policy_text' ) );

		add_action( 'rest_api_init', array( $this->stats, 'register_routes' ) );

		add_action( 'admin_notices', array( $this->notice, 'render' ) );
		add_action( 'admin_post_' . RescueNotice::DISMISS_ACTION, array( $this->notice, 'dismiss' ) );
	}
}
