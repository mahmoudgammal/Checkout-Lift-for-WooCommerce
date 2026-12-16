<?php
/**
 * The one notice that tells store managers the reminders exist.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Admin\AdminMenu;
use DesignTich\SimpleCheckoutFieldsEditor\Modules\Settings\SettingsPage;

/**
 * Shown on the plugin's own screens only, until the manager dismisses it or
 * turns reminders on. Dismissal is kept per user. It works without
 * JavaScript: the dismiss link is a signed request.
 */
final class RescueNotice {

	public const DISMISS_ACTION = 'scfe_dismiss_payment_rescue_notice';

	private const USER_META = 'scfe_payment_rescue_notice_dismissed';

	/**
	 * Create the notice.
	 *
	 * @param RescueSettings $settings Merchant settings.
	 */
	public function __construct( private RescueSettings $settings ) {
	}

	/**
	 * Print the notice on the plugin's screens.
	 */
	public function render(): void {
		if ( ! $this->due() ) {
			return;
		}

		$settings = add_query_arg(
			array(
				'page' => SettingsPage::SLUG,
				'tab'  => 'recovery',
			),
			admin_url( 'admin.php' )
		);
		$dismiss  = wp_nonce_url( add_query_arg( 'action', self::DISMISS_ACTION, admin_url( 'admin-post.php' ) ), self::DISMISS_ACTION );

		printf(
			'<div class="notice notice-info"><p>%1$s</p><p><a class="button button-primary" href="%2$s">%3$s</a> <a href="%4$s">%5$s</a></p></div>',
			esc_html__( 'New: payment reminders for failed card payments. Off until you turn it on.', 'checkout-lift-for-woocommerce' ),
			esc_url( $settings ),
			esc_html__( 'Set up payment reminders', 'checkout-lift-for-woocommerce' ),
			esc_url( $dismiss ),
			esc_html__( 'Dismiss', 'checkout-lift-for-woocommerce' )
		);
	}

	/**
	 * Remember that the current user dismissed the notice, then go back.
	 */
	public function dismiss(): void {
		check_admin_referer( self::DISMISS_ACTION );

		if ( ! current_user_can( AdminMenu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'checkout-lift-for-woocommerce' ), '', array( 'response' => 403 ) );
		}

		update_user_meta( get_current_user_id(), self::USER_META, 1 );

		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . SettingsPage::SLUG ) );
		exit;
	}

	/**
	 * Whether the notice belongs on this screen for this user.
	 */
	private function due(): bool {
		if ( $this->settings->enabled() || ! current_user_can( AdminMenu::CAPABILITY ) || get_user_meta( get_current_user_id(), self::USER_META, true ) ) {
			return false;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return null !== $screen && str_contains( (string) $screen->id, '_page_scfe-' );
	}
}
