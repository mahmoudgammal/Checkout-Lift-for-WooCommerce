<?php
/**
 * REST routes of the cash on delivery screen.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Settings (read and save) and figures, for store managers only.
 */
final class CodController {

	public const NAMESPACE = 'scfe/v1';

	public const SETTINGS_ROUTE = '/cod-guard/settings';

	public const STATS_ROUTE = '/cod-guard/stats';

	/**
	 * Create the controller.
	 *
	 * @param CodSettings   $settings Merchant settings.
	 * @param CodRepository $orders   Confirmation rows.
	 */
	public function __construct(
		private CodSettings $settings,
		private CodRepository $orders
	) {
	}

	/**
	 * `rest_api_init`.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			self::SETTINGS_ROUTE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'permitted' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_settings' ),
					'permission_callback' => array( $this, 'permitted' ),
					'args'                => array(
						'enabled'         => array( 'type' => 'boolean' ),
						'hold'            => array( 'type' => 'boolean' ),
						'confirm_hours'   => array(
							'type'    => 'integer',
							'minimum' => CodSettings::MIN_HOURS,
							'maximum' => CodSettings::MAX_HOURS,
						),
						'return_statuses' => array(
							'type'     => 'array',
							'items'    => array(
								'type'    => 'string',
								'pattern' => '^[a-z0-9_-]{1,17}$',
							),
							'maxItems' => 20,
						),
					),
				),
				'schema' => array( CodRouteSchemas::class, 'settings' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			self::STATS_ROUTE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_stats' ),
					'permission_callback' => array( $this, 'permitted' ),
					'args'                => array(
						'days' => array(
							'type'    => 'integer',
							'enum'    => array( 7, 30, 90 ),
							'default' => 30,
						),
					),
				),
				'schema' => array( CodRouteSchemas::class, 'stats' ),
			)
		);
	}

	/**
	 * Store managers only.
	 */
	public function permitted(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Current settings and the statuses the merchant may count as returns.
	 */
	public function get_settings(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'settings'       => $this->settings->values(),
				'return_choices' => $this->settings->return_choices(),
				'cod_available'  => $this->cod_enabled(),
			),
			200
		);
	}

	/**
	 * Save the submitted settings.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function save_settings( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$values = array();

		foreach ( array( 'enabled', 'hold', 'confirm_hours', 'return_statuses' ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$values[ $key ] = $request->get_param( $key );
			}
		}

		if ( ! $this->settings->replace( $values ) ) {
			return new WP_Error( 'scfe_cod_not_saved', __( 'The settings could not be saved.', 'checkout-lift-for-woocommerce' ), array( 'status' => 500 ) );
		}

		return $this->get_settings();
	}

	/**
	 * Counts and values per currency.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function get_stats( WP_REST_Request $request ): WP_REST_Response {
		$days = (int) $request->get_param( 'days' );
		$rows = $this->orders->figures( gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) );
		$data = array(
			'enabled'    => $this->settings->enabled(),
			'days'       => $days,
			'currencies' => array_map( array( $this, 'currency_figures' ), $rows ),
		);

		/**
		 * Figures of the cash on delivery card.
		 *
		 * @since 1.5.0
		 *
		 * @param array<string, mixed> $data Figures.
		 * @param int                  $days Days covered.
		 */
		$filtered = apply_filters( 'scfe_cod_guard_stats', $data, $days );

		return new WP_REST_Response( is_array( $filtered ) ? $filtered : $data, 200 );
	}

	/**
	 * Figures of one currency.
	 *
	 * @param array<string, mixed> $row Database row.
	 * @return array<string, mixed>
	 */
	private function currency_figures( array $row ): array {
		$figures = array(
			'currency'           => (string) $row['currency'],
			'asked'              => (int) $row['asked'],
			'customer_cancelled' => (int) $row['customer_cancelled_count'],
		);

		foreach ( array( 'confirmed', 'cancelled', 'unconfirmed', 'delivered', 'returned' ) as $state ) {
			$figures[ $state ] = array(
				'count' => (int) $row[ $state . '_count' ],
				'value' => wc_format_decimal( (string) $row[ $state . '_value' ], wc_get_price_decimals() ),
			);
		}

		return $figures;
	}

	/**
	 * Whether the store offers cash on delivery at all.
	 */
	private function cod_enabled(): bool {
		$gateways = function_exists( 'WC' ) && null !== WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		$cod      = $gateways[ CodStarter::GATEWAY ] ?? null;

		return is_object( $cod ) && isset( $cod->enabled ) && 'yes' === $cod->enabled;
	}
}
