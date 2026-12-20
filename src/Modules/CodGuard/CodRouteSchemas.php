<?php
/**
 * Response schemas of the cash on delivery routes.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

/**
 * What `GET /scfe/v1/cod-guard/settings` and `GET /scfe/v1/cod-guard/stats`
 * return, for the route index and the `OPTIONS` request.
 */
final class CodRouteSchemas {

	/**
	 * The settings reply.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'scfe-cod-guard-settings',
			'type'       => 'object',
			'properties' => array(
				'settings'       => array(
					'type'       => 'object',
					'context'    => array( 'view' ),
					'readonly'   => true,
					'properties' => array(
						'enabled'         => array( 'type' => 'boolean' ),
						'confirm_hours'   => array(
							'type'    => 'integer',
							'minimum' => CodSettings::MIN_HOURS,
							'maximum' => CodSettings::MAX_HOURS,
						),
						'hold'            => array( 'type' => 'boolean' ),
						'return_statuses' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
				),
				'return_choices' => array(
					'description'          => 'Order statuses other plugins added, label by slug without wc-.',
					'type'                 => 'object',
					'context'              => array( 'view' ),
					'readonly'             => true,
					'additionalProperties' => array( 'type' => 'string' ),
				),
				'cod_available'  => array(
					'description' => 'Whether the store has cash on delivery switched on.',
					'type'        => 'boolean',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);
	}

	/**
	 * The figures reply. Checkout Lift Pro adds `estimate` to a currency.
	 *
	 * @return array<string, mixed>
	 */
	public static function stats(): array {
		$state = array(
			'type'       => 'object',
			'properties' => array(
				'count' => array( 'type' => 'integer' ),
				'value' => array(
					'description' => 'Order totals as a decimal string.',
					'type'        => 'string',
				),
			),
		);

		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'scfe-cod-guard-stats',
			'type'       => 'object',
			'properties' => array(
				'enabled'    => array(
					'type'     => 'boolean',
					'context'  => array( 'view' ),
					'readonly' => true,
				),
				'days'       => array(
					'type'     => 'integer',
					'context'  => array( 'view' ),
					'readonly' => true,
				),
				'currencies' => array(
					'type'     => 'array',
					'context'  => array( 'view' ),
					'readonly' => true,
					'items'    => array(
						'type'       => 'object',
						'properties' => array(
							'currency'           => array( 'type' => 'string' ),
							'asked'              => array( 'type' => 'integer' ),
							'customer_cancelled' => array( 'type' => 'integer' ),
							'confirmed'          => $state,
							'cancelled'          => $state,
							'unconfirmed'        => $state,
							'delivered'          => $state,
							'returned'           => $state,
						),
					),
				),
			),
		);
	}
}
