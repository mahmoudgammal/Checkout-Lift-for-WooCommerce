<?php
/**
 * Checkout friction event storage.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames;

/**
 * Stores friction events per attempt, within the per-attempt limits.
 */
final class CheckoutEventRepository {

	/**
	 * Events kept for one attempt, whatever they are.
	 */
	public const MAX_PER_ATTEMPT = 50;

	/**
	 * Times the same field can fail for the same reason, or be returned to,
	 * in one attempt.
	 */
	public const MAX_SAME_FAILURE = 3;

	/**
	 * Events about one field, kept at most that many times.
	 */
	private const FIELD_EVENTS = array( CheckoutEvent::VALIDATION_FAILED, CheckoutEvent::FIELD_RETURNED );

	/**
	 * Create the repository.
	 *
	 * @param TableNames $tables Table name resolver.
	 */
	public function __construct( private TableNames $tables ) {
	}

	/**
	 * Store one event unless it would pass a limit of its attempt.
	 *
	 * The limits are checked in the same statement as the insert, so the row
	 * count is read and written together.
	 *
	 * @param int           $attempt_id Attempt the event belongs to.
	 * @param CheckoutEvent $event      Event to store.
	 * @return bool Whether a row was stored.
	 */
	public function record( int $attempt_id, CheckoutEvent $event ): bool {
		global $wpdb;

		if ( $attempt_id < 1 ) {
			return false;
		}

		$table      = $this->tables->name( TableNames::EVENTS );
		$same_limit = $this->same_limit( $event->event() );
		$sql        = 'INSERT INTO %i (attempt_id,event,subject,reason,created_at) SELECT %d,%s,%s,%s,%s FROM DUAL WHERE (SELECT COUNT(*) FROM %i WHERE attempt_id=%d) < %d AND (SELECT COUNT(*) FROM %i WHERE attempt_id=%d AND event=%s AND subject=%s AND reason=%s) < %d';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Module-owned indexed table; identifiers and values are bound.
		$stored = $wpdb->query(
			$wpdb->prepare(
				$sql,
				$table,
				$attempt_id,
				$event->event(),
				$event->subject(),
				$event->reason(),
				gmdate( 'Y-m-d H:i:s' ),
				$table,
				$attempt_id,
				self::MAX_PER_ATTEMPT,
				$table,
				$attempt_id,
				$event->event(),
				$event->subject(),
				$event->reason(),
				$same_limit
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return 1 === $stored;
	}

	/**
	 * The subject of the attempt's latest stored event of this name, or
	 * null when it has none.
	 *
	 * @param int    $attempt_id Attempt.
	 * @param string $event      Event name.
	 */
	public function last_subject( int $attempt_id, string $event ): ?string {
		global $wpdb;

		$sql = 'SELECT subject FROM %i WHERE attempt_id=%d AND event=%s ORDER BY id DESC LIMIT 1';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Indexed read on a module-owned table; identifier and values are bound.
		$subject = $wpdb->get_var( $wpdb->prepare( $sql, $this->tables->name( TableNames::EVENTS ), $attempt_id, $event ) );

		return is_string( $subject ) ? $subject : null;
	}

	/**
	 * Whether the attempt stored this same event, subject and reason after
	 * the given time.
	 *
	 * @param int           $attempt_id Attempt.
	 * @param CheckoutEvent $event      Event.
	 * @param string        $after      UTC time, `Y-m-d H:i:s`.
	 */
	public function stored_after( int $attempt_id, CheckoutEvent $event, string $after ): bool {
		global $wpdb;

		$sql = 'SELECT COUNT(*) FROM %i WHERE attempt_id=%d AND event=%s AND subject=%s AND reason=%s AND created_at>%s';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Indexed read on a module-owned table; identifier and values are bound.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $this->tables->name( TableNames::EVENTS ), $attempt_id, $event->event(), $event->subject(), $event->reason(), $after ) ) > 0;
	}

	/**
	 * How many times an attempt keeps the same event, subject and reason.
	 *
	 * @param string $event Event name.
	 */
	private function same_limit( string $event ): int {
		if ( in_array( $event, CheckoutEvent::ONCE, true ) ) {
			return 1;
		}

		return in_array( $event, self::FIELD_EVENTS, true ) ? self::MAX_SAME_FAILURE : self::MAX_PER_ATTEMPT;
	}

	/**
	 * Delete the events of the given attempts.
	 *
	 * @param array<int|string> $attempt_ids Attempt identifiers.
	 */
	public function delete_for_attempts( array $attempt_ids ): void {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $attempt_ids ) ) );

		if ( array() === $ids ) {
			return;
		}

		$table        = $this->tables->name( TableNames::EVENTS );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$sql          = "DELETE FROM %i WHERE attempt_id IN ({$placeholders})";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Explicit bounded ID list; identifier and IDs are bound.
		$wpdb->query( $wpdb->prepare( $sql, $table, ...$ids ) );
	}
}
