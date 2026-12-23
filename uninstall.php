<?php
/**
 * Uninstall script for Checkout Lift.
 *
 * This file runs when the plugin is deleted from WordPress.
 * It removes plugin settings and the custom tables it owns.
 *
 * @package SimpleCheckoutFieldsEditor
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/*
 * Stored checkout activity describes people who never completed a purchase.
 * Whether deleting the plugin also destroys it is the merchant's decision, so
 * the setting is read before anything is dropped. Absent means never
 * configured, and the safer default for personal data is removal.
 *
 * Values are read directly rather than through the plugin's classes, because
 * uninstall.php runs without the plugin bootstrapped.
 */
$scfe_privacy     = get_option( 'scfe_privacy', array() );
$scfe_delete_data = ! is_array( $scfe_privacy ) || ! array_key_exists( 'delete_on_uninstall', $scfe_privacy )
	? true
	: (bool) $scfe_privacy['delete_on_uninstall'];

if ( ! $scfe_delete_data ) {
	// The merchant asked to keep their data. Leave the tables and the schema
	// version in place so a reinstall picks up exactly where it left off.
	return;
}

delete_option( 'scfe_checkout_fields' );
delete_option( 'scfe_disable_shipping' );
delete_option( 'scfe_multilingual_notice_dismissed' );
delete_metadata( 'user', 0, 'scfe_payment_rescue_notice_dismissed', '', true );
wp_clear_scheduled_hook( 'scfe_payment_rescue_send' );
wp_clear_scheduled_hook( 'scfe_cod_guard_run' );
wp_unschedule_hook( 'scfe_cod_guard_send' );
delete_option( 'scfe_cod_guard' );
delete_option( 'scfe_cod_key' );
delete_option( 'scfe_pro_cod_guard' );
delete_option( 'scfe_pro_cod_db_version' );
delete_option( 'scfe_db_version' );
delete_option( 'scfe_privacy' );
delete_option( 'scfe_recovery' );
delete_option( 'scfe_modules' );
delete_option( 'scfe_order_bump' );
delete_option( 'scfe_order_bump_archive' );
delete_option( 'scfe_block_width_migration' );
delete_option( 'scfe_order_bump_placement' );
// Checkout Lift Pro: its order bumps, how many one checkout shows, their discounts and their targeting rules.
delete_option( 'scfe_pro_order_bumps' );
delete_option( 'scfe_pro_order_bumps_shown' );
delete_option( 'scfe_pro_order_bump_discounts' );
delete_option( 'scfe_pro_order_bump_targets' );
// Checkout Lift Pro: post-purchase offers, the version of their table (dropped
// below), and who dismissed their notice.
delete_option( 'scfe_pro_post_purchase' );
delete_option( 'scfe_pro_post_purchase_db_version' );
delete_metadata( 'user', 0, 'scfe_post_purchase_notice_dismissed', '', true );
// Checkout Lift Pro: exit offers, the version of their table (dropped below),
// and who dismissed their notice. The codes they gave are ordinary WooCommerce
// coupons and stay, as recovery coupons do.
delete_option( 'scfe_pro_exit_offers' );
delete_option( 'scfe_pro_exit_offers_db_version' );
delete_metadata( 'user', 0, 'scfe_exit_offers_notice_dismissed', '', true );
// Checkout Lift Pro: the version of its revenue table (dropped below), so a
// reinstall creates the table again, and the recovery email opt-out list.
delete_option( 'scfe_pro_revenue_db_version' );
delete_option( 'scfe_pro_suppression_db_version' );
delete_option( 'scfe_pro_suppression_key' );
// Checkout Lift Pro: address autocomplete settings, which hold the merchant's Google key.
delete_option( 'scfe_address_autocomplete' );
// Checkout Lift Pro: address checks and delivery estimates settings, and who dismissed their notice.
delete_option( 'scfe_address_rules' );
delete_option( 'scfe_delivery_estimates' );
delete_metadata( 'user', 0, 'scfe_address_delivery_notice_dismissed', '', true );
// Checkout Lift Pro: the weekly summary email settings and its timer.
delete_option( 'scfe_pro_revenue_summary' );
wp_clear_scheduled_hook( 'scfe_pro_revenue_summary_send' );
// Checkout Lift Pro: the day's pause of the order source backfill.
delete_transient( 'scfe_pro_source_backfill_idle' );
// Checkout Lift Pro: its log of when settings changed. Removed after the
// settings above, whose removal Pro would log if it were still running.
delete_option( 'scfe_pro_settings_changes' );
// Checkout Lift Pro: A/B tests, their table's version (the table is dropped
// below) and their daily check.
delete_option( 'scfe_experiments' );
delete_option( 'scfe_pro_experiments_db_version' );
wp_clear_scheduled_hook( 'scfe_experiments_daily' );
// Checkout Lift Pro: WhatsApp and SMS settings, sealed provider keys, loaded
// templates, the key behind number hashes and the version of its tables
// (dropped below).
delete_option( 'scfe_pro_messaging' );
delete_option( 'scfe_pro_messaging_secrets' );
delete_option( 'scfe_pro_messaging_templates' );
delete_option( 'scfe_pro_phone_key' );
delete_option( 'scfe_pro_phone_key_check' );
delete_option( 'scfe_pro_messaging_db_version' );
// Checkout Lift Pro: its license as the Licentra client stores it (key,
// sealed activation secret, last answers) and its cached checks. The
// activation slot is freed only by deactivating on the License screen first.
foreach ( array( 'license_key', 'client_secret', 'status', 'domain', 'plan', 'features', 'limits', 'expires_at', 'last_good', 'grace_expires', 'instance_id' ) as $scfe_license_field ) {
	delete_option( 'scfe_pro_license_' . $scfe_license_field );
}
delete_transient( 'scfe_pro_license_validation' );
delete_transient( 'scfe_pro_license_plugin_info' );
wp_clear_scheduled_hook( 'scfe_pro_license_check' );

global $wpdb;

foreach ( array( 'scfe_carts', 'scfe_messages', 'scfe_checkout_attempts', 'scfe_checkout_events', 'scfe_bump_orders', 'scfe_payment_rescues', 'scfe_payment_rescue_messages', 'scfe_cod_orders', 'scfe_pro_cod_blocks', 'scfe_attributions', 'scfe_email_suppressions', 'scfe_recovery_resumes', 'scfe_experiment_exposures', 'scfe_pro_message_log', 'scfe_pro_message_consents', 'scfe_pro_phone_suppressions', 'scfe_pro_post_purchase', 'scfe_pro_exit_offers' ) as $scfe_table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . $scfe_table . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Identifiers cannot be bound, and the name is built from a hardcoded suffix plus the site prefix.
}
