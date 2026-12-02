<?php
/**
 * Checkout friction aggregates.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames;

/**
 * Counts checkout attempts by what happened in them, for the attempts first
 * seen in a period and currency, as the revenue overview counts them.
 *
 * Every number is a count of distinct attempts, never of events, so an
 * attempt that failed on a field three times counts once for that field.
 */
final class FrictionQuery {

	/**
	 * Fields read at most; a checkout has far fewer.
	 */
	private const MAX_FIELDS = 100;

	/**
	 * Create the query.
	 *
	 * @param TableNames $tables Table name resolver.
	 */
	public function __construct( private TableNames $tables ) {
	}

	/**
	 * Attempts in the period, and those with at least one validation failure.
	 *
	 * @param array{from: string, to: string, currency: string} $filters Period and currency.
	 * @return array{attempts: int, with_failures: int}
	 */
	public function health( array $filters ): array {
		global $wpdb;

		$sql = 'SELECT COUNT(*) AS attempts, COALESCE(SUM(EXISTS(SELECT 1 FROM %i e WHERE e.attempt_id=a.id AND e.event=%s)),0) AS with_failures FROM %i a WHERE a.first_seen_at>=%s AND a.first_seen_at<%s AND a.currency=%s';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bounded aggregate over module-owned indexed tables; identifiers and values are bound.
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $this->events_table(), CheckoutEvent::VALIDATION_FAILED, $this->attempts_table(), $filters['from'], $filters['to'], $filters['currency'] ), ARRAY_A );

		return array(
			'attempts'      => (int) ( $row['attempts'] ?? 0 ),
			'with_failures' => (int) ( $row['with_failures'] ?? 0 ),
		);
	}

	/**
	 * Attempts that failed on each field, and on each field and reason.
	 *
	 * @param array{from: string, to: string, currency: string} $filters Period and currency.
	 * @return array{fields: array<string, int>, reasons: array<string, array<string, int>>}
	 */
	public function failures( array $filters ): array {
		global $wpdb;

		$by_field_sql  = 'SELECT e.subject, COUNT(DISTINCT e.attempt_id) AS attempts FROM %i e INNER JOIN %i a ON a.id=e.attempt_id WHERE e.event=%s AND a.first_seen_at>=%s AND a.first_seen_at<%s AND a.currency=%s GROUP BY e.subject ORDER BY attempts DESC LIMIT %d';
		$by_reason_sql = 'SELECT e.subject, e.reason, COUNT(DISTINCT e.attempt_id) AS attempts FROM %i e INNER JOIN %i a ON a.id=e.attempt_id WHERE e.event=%s AND a.first_seen_at>=%s AND a.first_seen_at<%s AND a.currency=%s GROUP BY e.subject, e.reason LIMIT %d';
		$args          = array( $this->events_table(), $this->attempts_table(), CheckoutEvent::VALIDATION_FAILED, $filters['from'], $filters['to'], $filters['currency'] );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bounded aggregates over module-owned indexed tables; identifiers and values are bound.
		$fields  = $wpdb->get_results( $wpdb->prepare( $by_field_sql, ...array_merge( $args, array( self::MAX_FIELDS ) ) ), ARRAY_A );
		$reasons = $wpdb->get_results( $wpdb->prepare( $by_reason_sql, ...array_merge( $args, array( self::MAX_FIELDS * 4 ) ) ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		$by_field  = array();
		$by_reason = array();

		foreach ( is_array( $fields ) ? $fields : array() as $row ) {
			$by_field[ (string) $row['subject'] ] = (int) $row['attempts'];
		}

		foreach ( is_array( $reasons ) ? $reasons : array() as $row ) {
			$by_reason[ (string) $row['subject'] ][ (string) $row['reason'] ] = (int) $row['attempts'];
		}

		return array(
			'fields'  => $by_field,
			'reasons' => $by_reason,
		);
	}

	/**
	 * Abandoned attempts by the furthest step they reached: 0 opened checkout
	 * only, 1 chose shipping, 2 chose payment, 3 pressed Place order.
	 *
	 * @param array{from: string, to: string, currency: string} $filters Period and currency.
	 * @return array<int, int> Attempts by step.
	 */
	public function abandoned_stops( array $filters ): array {
		global $wpdb;

		$sql = 'SELECT t.step, COUNT(*) AS attempts FROM (SELECT a.id, COALESCE(MAX(CASE e.event WHEN %s THEN 3 WHEN %s THEN 2 WHEN %s THEN 1 ELSE 0 END),0) AS step FROM %i a LEFT JOIN %i e ON e.attempt_id=a.id WHERE a.status=%s AND a.first_seen_at>=%s AND a.first_seen_at<%s AND a.currency=%s GROUP BY a.id) t GROUP BY t.step';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bounded aggregate over module-owned indexed tables; identifiers and values are bound.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, CheckoutEvent::PLACE_PRESSED, CheckoutEvent::PAYMENT_CHOSEN, CheckoutEvent::SHIPPING_CHOSEN, $this->attempts_table(), $this->events_table(), 'abandoned', $filters['from'], $filters['to'], $filters['currency'] ), ARRAY_A );

		$stops = array_fill( 0, 4, 0 );

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$step = (int) $row['step'];

			if ( isset( $stops[ $step ] ) ) {
				$stops[ $step ] = (int) $row['attempts'];
			}
		}

		return $stops;
	}

	/**
	 * The attempts table.
	 */
	private function attempts_table(): string {
		return $this->tables->name( TableNames::ATTEMPTS );
	}

	/**
	 * The events table.
	 */
	private function events_table(): string {
		return $this->tables->name( TableNames::EVENTS );
	}
}
