<?php
/**
 * Who and what checkout analytics records.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings;
use WC_Order;
use WC_Payment_Gateway;

/**
 * Decides whether a checkout visit, and the order it ends in, belong in the
 * analytics: recording must be on, and store managers, known bots and test
 * payments are left out, so the numbers describe real shoppers.
 */
final class RecordingPolicy {

	/**
	 * User-Agent fragments of crawlers, speed tests and uptime monitors.
	 * A browser's User-Agent contains none of them.
	 */
	private const BOT_FRAGMENTS = array( 'bot', 'crawl', 'spider', 'slurp', 'headless', 'lighthouse', 'pingdom', 'uptime' );

	/**
	 * Gateway settings that mean test or sandbox mode when set to `yes`.
	 */
	private const TEST_MODE_SETTINGS = array( 'testmode', 'test_mode', 'sandbox' );

	/**
	 * Create the policy.
	 *
	 * @param PrivacySettings $privacy Recording preference.
	 */
	public function __construct( private PrivacySettings $privacy ) {
	}

	/**
	 * Whether the current visitor's checkout is recorded.
	 */
	public function records_visitor(): bool {
		return $this->privacy->tracking_enabled()
			&& ! current_user_can( 'manage_woocommerce' )
			&& ! $this->is_bot( $this->user_agent() );
	}

	/**
	 * Whether an order was paid through a gateway in test or sandbox mode.
	 *
	 * Gateways have no common way to say so. WooPayments and Stripe answer
	 * through their own classes; others are read from the usual setting
	 * names. `scfe_is_test_checkout` lets a store or gateway decide.
	 *
	 * @param WC_Order $order Placed order.
	 */
	public function is_test_order( WC_Order $order ): bool {
		$method = (string) $order->get_payment_method();
		$test   = '' !== $method && $this->gateway_in_test_mode( $method );

		/**
		 * Filter whether a placed order counts as a test, and is left out of checkout analytics.
		 *
		 * @param bool     $test  Whether the order's gateway reports test or sandbox mode.
		 * @param WC_Order $order Placed order.
		 */
		return (bool) apply_filters( 'scfe_is_test_checkout', $test, $order );
	}

	/**
	 * Whether a User-Agent belongs to a bot. A request without one is treated as a bot.
	 *
	 * @param string $user_agent User-Agent header.
	 */
	private function is_bot( string $user_agent ): bool {
		if ( '' === trim( $user_agent ) ) {
			return true;
		}

		$user_agent = strtolower( $user_agent );

		foreach ( self::BOT_FRAGMENTS as $fragment ) {
			if ( str_contains( $user_agent, $fragment ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Read the request's User-Agent through WooCommerce, which unslashes and cleans it.
	 */
	private function user_agent(): string {
		return function_exists( 'wc_get_user_agent' ) ? (string) wc_get_user_agent() : '';
	}

	/**
	 * Ask the order's gateway whether it is in test mode.
	 *
	 * @param string $method Gateway id stored on the order.
	 */
	private function gateway_in_test_mode( string $method ): bool {
		if ( str_starts_with( $method, 'woocommerce_payments' ) && is_callable( array( 'WC_Payments', 'mode' ) ) ) {
			// Called by name: the class exists only while WooPayments is active.
			$mode = call_user_func( array( 'WC_Payments', 'mode' ) );

			return is_object( $mode ) && method_exists( $mode, 'is_test' ) && true === $mode->is_test();
		}

		if ( 'stripe' === $method && is_callable( array( 'WC_Stripe_Mode', 'is_test' ) ) ) {
			return true === call_user_func( array( 'WC_Stripe_Mode', 'is_test' ) );
		}

		$gateway = $this->gateway( $method );

		if ( null === $gateway ) {
			return false;
		}

		foreach ( self::TEST_MODE_SETTINGS as $setting ) {
			if ( 'yes' === $gateway->get_option( $setting ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Return the registered gateway with an id, if any.
	 *
	 * @param string $method Gateway id.
	 */
	private function gateway( string $method ): ?WC_Payment_Gateway {
		if ( ! function_exists( 'WC' ) || null === WC()->payment_gateways() ) {
			return null;
		}

		$gateway = WC()->payment_gateways()->payment_gateways()[ $method ] ?? null;

		return $gateway instanceof WC_Payment_Gateway ? $gateway : null;
	}
}
