<?php
/**
 * Read-only history of finished A/B tests.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RecoveryDashboard;

use WP_REST_Response;
use WP_REST_Server;

/**
 * Lists the tests that ended, with the results frozen when they ended.
 *
 * Pro runs the tests and writes their records; this route only reads them, so
 * a store keeps its test history after Pro is switched off.
 */
final class PastTestsController {

	public const ROUTE = '/experiments/history';

	/**
	 * Option Pro keeps the test records in.
	 */
	private const OPTION = 'scfe_experiments';

	/**
	 * States of a test that ended.
	 */
	private const ENDED = array( 'completed', 'archived' );

	/**
	 * What the history shows of a record. The settings each version compared
	 * stay out: they belong to Pro's own screen.
	 */
	private const SHOWN = array( 'id', 'area', 'name', 'status', 'started_at', 'ended_at', 'end_reason', 'applied', 'result' );

	/**
	 * Register the route.
	 */
	public function register_routes(): void {
		register_rest_route(
			StatsController::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'permitted' ),
			)
		);
	}

	/**
	 * Only store managers read test results.
	 */
	public function permitted(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * The ended tests, newest end first.
	 */
	public function handle(): WP_REST_Response {
		return new WP_REST_Response( array( 'tests' => self::ended() ), 200 );
	}

	/**
	 * Whether any test has ended, so the screen knows to offer the history.
	 */
	public static function any(): bool {
		return array() !== self::ended();
	}

	/**
	 * The ended tests as shown, newest end first.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function ended(): array {
		$stored = get_option( self::OPTION, array() );
		$tests  = array();

		foreach ( is_array( $stored ) ? $stored : array() as $record ) {
			if ( is_array( $record ) && in_array( $record['status'] ?? null, self::ENDED, true ) ) {
				$tests[] = array_merge( array_fill_keys( self::SHOWN, null ), array_intersect_key( $record, array_flip( self::SHOWN ) ) );
			}
		}

		usort( $tests, static fn( array $a, array $b ): int => strcmp( (string) $b['ended_at'], (string) $a['ended_at'] ) );

		return $tests;
	}
}
