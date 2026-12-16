<?php
/**
 * Failed-payment figures for the Recovery screen.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Read-only route for store managers. Counts are always given; a rate is
 * given only from 30 rescues, below which it would mislead.
 */
final class RescueStatsController {

	public const NAMESPACE = 'scfe/v1';

	public const ROUTE = '/payment-rescue/stats';

	/**
	 * Rescues needed before a rate is shown.
	 */
	public const RATE_FLOOR = 30;

	/**
	 * Create the controller.
	 *
	 * @param RescueRepository $rescues  Storage.
	 * @param RescueSettings   $settings Merchant settings.
	 */
	public function __construct(
		private RescueRepository $rescues,
		private RescueSettings $settings
	) {
	}

	/**
	 * Register the route.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'permitted' ),
				'args'                => array(
					'days'     => array(
						'type'    => 'integer',
						'enum'    => array( 7, 30, 90 ),
						'default' => 30,
					),
					'currency' => array(
						'type'    => 'string',
						'pattern' => '^[A-Z]{3}$',
					),
				),
			)
		);
	}

	/**
	 * Only store managers see the figures.
	 */
	public function permitted(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Return the figures of rescues that started in the period, by currency.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function handle( WP_REST_Request $request ): WP_REST_Response {
		$days     = (int) $request->get_param( 'days' );
		$currency = $request->get_param( 'currency' );
		$rows     = $this->rescues->figures(
			gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
			is_string( $currency ) ? $currency : null
		);

		return new WP_REST_Response(
			array(
				'enabled'    => $this->settings->enabled(),
				'days'       => $days,
				'rate_floor' => self::RATE_FLOOR,
				'currencies' => array_map( array( $this, 'currency_figures' ), $rows ),
			),
			200
		);
	}

	/**
	 * Shape one currency's row.
	 *
	 * @param array<string, mixed> $row Query row.
	 * @return array<string, mixed>
	 */
	private function currency_figures( array $row ): array {
		$started = (int) $row['started'];
		$link    = (int) $row['link_count'];
		$after   = (int) $row['after_count'];
		$rated   = $started >= self::RATE_FLOOR;

		return array(
			'currency'       => (string) $row['currency'],
			'started'        => $started,
			'reminders_sent' => (int) $row['reminders_sent'],
			'paid_via_link'  => array(
				'count' => $link,
				'value' => wc_format_decimal( (string) $row['link_value'], wc_get_price_decimals() ),
				'rate'  => $rated ? round( $link / $started * 100, 1 ) : null,
			),
			'paid_after'     => array(
				'count' => $after,
				'value' => wc_format_decimal( (string) $row['after_value'], wc_get_price_decimals() ),
				'rate'  => $rated ? round( $after / $started * 100, 1 ) : null,
			),
		);
	}
}
