<?php
/**
 * Storage for failed-payment rescues and their reminders.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables have no WordPress API; every read must be current because sends and state moves depend on it.

/**
 * Every state move is one guarded statement, so two requests acting on the
 * same rescue or reminder cannot both win.
 */
final class RescueRepository {

	public const ACTIVE = 'active';

	public const PAID = 'paid';

	public const STOPPED = 'stopped';

	public const EXPIRED = 'expired';

	public const PENDING = 'pending';

	public const SENDING = 'sending';

	public const SENT = 'sent';

	public const CANCELLED = 'cancelled';

	public const FAILED = 'failed';

	/**
	 * How long a claimed reminder is held before another run may take it.
	 */
	private const LEASE_SECONDS = 900;

	/**
	 * Tries before a reminder is given up.
	 */
	public const MAX_ATTEMPTS = 3;

	/**
	 * Create the repository.
	 *
	 * @param TableNames $tables Table names.
	 */
	public function __construct( private TableNames $tables ) {
	}

	/**
	 * Start a rescue unless the order already has one.
	 *
	 * @param array{order_id: int, email_hash: string, currency: string, order_total: string, payment_method: string, failed_at: string, expires_at: string} $rescue Row values.
	 * @return int New row id, or 0 when the order already has a rescue.
	 */
	public function start( array $rescue ): int {
		global $wpdb;

		$now     = $this->now();
		$written = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (order_id, email_hash, currency, order_total, payment_method, status, failed_at, expires_at, created_at, updated_at) VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s, %s)',
				$this->rescues(),
				$rescue['order_id'],
				$rescue['email_hash'],
				$rescue['currency'],
				$rescue['order_total'],
				$rescue['payment_method'],
				self::ACTIVE,
				$rescue['failed_at'],
				$rescue['expires_at'],
				$now,
				$now
			)
		);

		return 1 === $written ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Queue one reminder of a rescue; a step already queued is left as it is.
	 *
	 * @param int    $rescue_id    Rescue.
	 * @param int    $step         Reminder number.
	 * @param string $scheduled_at UTC time it is due.
	 */
	public function schedule( int $rescue_id, int $step, string $scheduled_at ): bool {
		global $wpdb;

		$written = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (rescue_id, step, status, scheduled_at, created_at) VALUES (%d, %d, %s, %s, %s)',
				$this->messages(),
				$rescue_id,
				$step,
				self::PENDING,
				$scheduled_at,
				$this->now()
			)
		);

		return 1 === $written;
	}

	/**
	 * Return one rescue.
	 *
	 * @param int $rescue_id Rescue.
	 * @return array<string, mixed>|null
	 */
	public function find( int $rescue_id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->rescues(), $rescue_id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Return the rescue of an order.
	 *
	 * @param int $order_id Order.
	 * @return array<string, mixed>|null
	 */
	public function find_by_order( int $order_id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d', $this->rescues(), $order_id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Return the reminders of a rescue, in step order.
	 *
	 * @param int $rescue_id Rescue.
	 * @return list<array<string, mixed>>
	 */
	public function messages_of( int $rescue_id ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, step, status, scheduled_at, sent_at, clicked_at, last_error FROM %i WHERE rescue_id = %d ORDER BY step', $this->messages(), $rescue_id ), ARRAY_A );

		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Return the reminder a link token belongs to, with its rescue, while the link may still be used.
	 *
	 * @param string $token_hash sha256 of the link token.
	 * @return array<string, mixed>|null Message id as `message_id`, and the rescue's columns.
	 */
	public function find_by_token_hash( string $token_hash ): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT m.id AS message_id, r.* FROM %i m INNER JOIN %i r ON r.id = m.rescue_id WHERE m.token_hash = %s AND m.status IN (%s, %s) AND r.status = %s AND r.expires_at > %s',
				$this->messages(),
				$this->rescues(),
				$token_hash,
				self::SENDING,
				self::SENT,
				self::ACTIVE,
				$this->now()
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Return reminders that are due now, oldest first.
	 *
	 * @param int $limit Most to return.
	 * @return list<array<string, mixed>>
	 */
	public function due( int $limit ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, rescue_id, step, attempts FROM %i WHERE status = %s AND scheduled_at <= %s ORDER BY scheduled_at ASC LIMIT %d',
				$this->messages(),
				self::PENDING,
				$this->now(),
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Lease a due reminder to this run and count the try.
	 *
	 * @param int $message_id Reminder.
	 * @return bool Whether this run holds it.
	 */
	public function claim( int $message_id ): bool {
		global $wpdb;

		$now     = time();
		$changed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET scheduled_at = %s, attempts = attempts + 1 WHERE id = %d AND status = %s AND scheduled_at <= %s',
				$this->messages(),
				gmdate( 'Y-m-d H:i:s', $now + self::LEASE_SECONDS ),
				$message_id,
				self::PENDING,
				gmdate( 'Y-m-d H:i:s', $now )
			)
		);

		return 1 === $changed;
	}

	/**
	 * Mark a claimed reminder as being sent, with the hash of the link it carries.
	 *
	 * A crash after this leaves it in `sending`, which fail_unconfirmed() turns
	 * into `failed`, so a reminder is never sent twice.
	 *
	 * @param int    $message_id Reminder.
	 * @param string $token_hash sha256 of the link token.
	 */
	public function mark_sending( int $message_id, string $token_hash ): bool {
		global $wpdb;

		$changed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, token_hash = %s WHERE id = %d AND status = %s',
				$this->messages(),
				self::SENDING,
				$token_hash,
				$message_id,
				self::PENDING
			)
		);

		return 1 === $changed;
	}

	/**
	 * Record that a reminder went out.
	 *
	 * @param int $message_id Reminder.
	 */
	public function mark_sent( int $message_id ): bool {
		global $wpdb;

		$changed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, sent_at = %s, last_error = %s WHERE id = %d AND status = %s',
				$this->messages(),
				self::SENT,
				$this->now(),
				'',
				$message_id,
				self::SENDING
			)
		);

		return 1 === $changed;
	}

	/**
	 * After a failed send: try again on the next run, or give up after the last try.
	 *
	 * The lease taken by claim() already moved the due time forward.
	 *
	 * @param int    $message_id Reminder.
	 * @param int    $attempts   Tries so far, this one included.
	 * @param string $error      Short reason.
	 * @return bool Whether the reminder was given up.
	 */
	public function record_send_failure( int $message_id, int $attempts, string $error ): bool {
		global $wpdb;

		$given_up = $attempts >= self::MAX_ATTEMPTS;

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, token_hash = NULL, last_error = %s WHERE id = %d AND status = %s',
				$this->messages(),
				$given_up ? self::FAILED : self::PENDING,
				substr( $error, 0, 191 ),
				$message_id,
				self::SENDING
			)
		);

		return $given_up;
	}

	/**
	 * Cancel one reminder that has not gone out.
	 *
	 * @param int    $message_id Reminder.
	 * @param string $reason     Why.
	 */
	public function cancel_message( int $message_id, string $reason ): bool {
		global $wpdb;

		$changed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, last_error = %s WHERE id = %d AND status IN (%s, %s)',
				$this->messages(),
				self::CANCELLED,
				$reason,
				$message_id,
				self::PENDING,
				self::SENDING
			)
		);

		return 1 === $changed;
	}

	/**
	 * Fail reminders left in `sending` after their lease, as the recovery queue does.
	 */
	public function fail_unconfirmed(): int {
		global $wpdb;

		return (int) $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, last_error = %s WHERE status = %s AND scheduled_at <= %s',
				$this->messages(),
				self::FAILED,
				'send_unconfirmed',
				self::SENDING,
				$this->now()
			)
		);
	}

	/**
	 * Move an active rescue to `stopped` and cancel its unsent reminders.
	 *
	 * @param int    $rescue_id Rescue.
	 * @param string $reason    Why.
	 * @return bool Whether this call stopped it.
	 */
	public function stop( int $rescue_id, string $reason ): bool {
		global $wpdb;

		$changed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, stop_reason = %s, updated_at = %s WHERE id = %d AND status = %s',
				$this->rescues(),
				self::STOPPED,
				$reason,
				$this->now(),
				$rescue_id,
				self::ACTIVE
			)
		);

		return $this->finished( 1 === $changed, $rescue_id, $reason );
	}

	/**
	 * Move an active rescue to `paid`, inside its window only, and cancel its unsent reminders.
	 *
	 * @param int $rescue_id Rescue.
	 * @return bool Whether this call marked it paid.
	 */
	public function mark_paid( int $rescue_id ): bool {
		global $wpdb;

		$now     = $this->now();
		$changed = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, paid_at = %s, paid_via_link = IF(clicked_at IS NULL, 0, 1), updated_at = %s WHERE id = %d AND status = %s AND expires_at > %s',
				$this->rescues(),
				self::PAID,
				$now,
				$now,
				$rescue_id,
				self::ACTIVE,
				$now
			)
		);

		return $this->finished( 1 === $changed, $rescue_id, 'paid' );
	}

	/**
	 * Expire every active rescue whose window has ended, and cancel their unsent reminders.
	 */
	public function expire_due(): int {
		global $wpdb;

		$now     = $this->now();
		$expired = (int) $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, updated_at = %s WHERE status = %s AND expires_at <= %s',
				$this->rescues(),
				self::EXPIRED,
				$now,
				self::ACTIVE,
				$now
			)
		);

		if ( $expired > 0 ) {
			$wpdb->query(
				$wpdb->prepare(
					'UPDATE %i m INNER JOIN %i r ON r.id = m.rescue_id SET m.status = %s, m.last_error = %s WHERE r.status = %s AND m.status = %s',
					$this->messages(),
					$this->rescues(),
					self::CANCELLED,
					'expired',
					self::EXPIRED,
					self::PENDING
				)
			);
		}

		return $expired;
	}

	/**
	 * Record the first time a reminder link of a rescue was followed.
	 *
	 * @param int $message_id Reminder whose link was followed.
	 * @param int $rescue_id  Its rescue.
	 */
	public function record_click( int $message_id, int $rescue_id ): void {
		global $wpdb;

		$now = $this->now();

		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET clicked_at = %s WHERE id = %d AND clicked_at IS NULL', $this->messages(), $now, $message_id ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET clicked_at = %s WHERE id = %d AND clicked_at IS NULL', $this->rescues(), $now, $rescue_id ) );
	}

	/**
	 * Whether any rescue is active, so a paid order can skip the address check when none is.
	 */
	public function any_active(): bool {
		global $wpdb;

		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE status = %s LIMIT 1', $this->rescues(), self::ACTIVE ) );
	}

	/**
	 * Return active rescues of an address, optionally only those that failed before a time.
	 *
	 * @param string      $email_hash Keyed hash of the address.
	 * @param string|null $before     UTC time, or null for all.
	 * @return list<array<string, mixed>>
	 */
	public function active_for_email( string $email_hash, ?string $before = null ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, order_id FROM %i WHERE email_hash = %s AND status = %s AND failed_at < %s',
				$this->rescues(),
				$email_hash,
				self::ACTIVE,
				$before ?? '9999-12-31 23:59:59'
			),
			ARRAY_A
		);

		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Return every rescue of an address, newest first, for a personal data export.
	 *
	 * @param string $email_hash Keyed hash of the address.
	 * @return list<array<string, mixed>>
	 */
	public function for_email( string $email_hash ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT r.id, r.order_id, r.status, r.failed_at, r.clicked_at, r.paid_at, (SELECT COUNT(*) FROM %i m WHERE m.rescue_id = r.id AND m.status = %s) AS reminders_sent FROM %i r WHERE r.email_hash = %s ORDER BY r.failed_at DESC',
				$this->messages(),
				self::SENT,
				$this->rescues(),
				$email_hash
			),
			ARRAY_A
		);

		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Delete every rescue of an address and its reminders.
	 *
	 * @param string $email_hash Keyed hash of the address.
	 * @return int Rescues deleted.
	 */
	public function delete_for_email( string $email_hash ): int {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'DELETE m FROM %i m INNER JOIN %i r ON r.id = m.rescue_id WHERE r.email_hash = %s',
				$this->messages(),
				$this->rescues(),
				$email_hash
			)
		);

		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email_hash = %s', $this->rescues(), $email_hash ) );
	}

	/**
	 * Delete rescues whose window has ended and that failed before a cutoff, with their reminders.
	 *
	 * A rescue is kept at least until its window ends, whatever the retention.
	 *
	 * @param string $cutoff UTC time; rescues that failed before it go.
	 * @param int    $limit  Most rescues to delete in one call.
	 * @return int Rescues deleted.
	 */
	public function delete_older_than( string $cutoff, int $limit ): int {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE failed_at < %s AND expires_at <= %s ORDER BY id LIMIT %d',
				$this->rescues(),
				$cutoff,
				$this->now(),
				$limit
			)
		);
		$ids = array_map( 'intval', is_array( $ids ) ? $ids : array() );

		if ( array() === $ids ) {
			return 0;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The placeholders are a list of %d built above, one per id.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE rescue_id IN ({$placeholders})", $this->messages(), ...$ids ) );
		$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$placeholders})", $this->rescues(), ...$ids ) );
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $deleted;
	}

	/**
	 * Figures of rescues that started in a period, by currency.
	 *
	 * "Paid after a reminder" counts paid rescues that had at least one
	 * reminder sent before the payment; it shows timing, not cause.
	 *
	 * @param string      $from     UTC start, inclusive.
	 * @param string|null $currency One currency, or null for all.
	 * @return list<array<string, mixed>>
	 */
	public function figures( string $from, ?string $currency ): array {
		global $wpdb;

		$sent_before_paid = 'EXISTS (SELECT 1 FROM %i m WHERE m.rescue_id = r.id AND m.status = %s AND m.sent_at <= r.paid_at)';
		$sql              = 'SELECT r.currency,'
			. ' COUNT(*) AS started,'
			. ' (SELECT COUNT(*) FROM %i m2 INNER JOIN %i r2 ON r2.id = m2.rescue_id WHERE r2.currency = r.currency AND r2.failed_at >= %s AND m2.status = %s) AS reminders_sent,'
			. ' SUM(r.status = %s AND r.paid_via_link = 1) AS link_count,'
			. ' COALESCE(SUM(CASE WHEN r.status = %s AND r.paid_via_link = 1 THEN r.order_total END), 0) AS link_value,'
			. " SUM(r.status = %s AND {$sent_before_paid}) AS after_count,"
			. " COALESCE(SUM(CASE WHEN r.status = %s AND {$sent_before_paid} THEN r.order_total END), 0) AS after_value"
			. ' FROM %i r WHERE r.failed_at >= %s'
			. ( null === $currency ? '' : ' AND r.currency = %s' )
			. ' GROUP BY r.currency ORDER BY started DESC';
		$args             = array(
			$this->messages(),
			$this->rescues(),
			$from,
			self::SENT,
			self::PAID,
			self::PAID,
			self::PAID,
			$this->messages(),
			self::SENT,
			self::PAID,
			$this->messages(),
			self::SENT,
			$this->rescues(),
			$from,
		);

		if ( null !== $currency ) {
			$args[] = $currency;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is built from fixed fragments with placeholders only; prepare() binds every identifier and value.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A );

		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * After a final move: cancel the rescue's unsent reminders.
	 *
	 * @param bool   $changed   Whether the move happened.
	 * @param int    $rescue_id Rescue.
	 * @param string $reason    Why, stored on each cancelled reminder.
	 */
	private function finished( bool $changed, int $rescue_id, string $reason ): bool {
		if ( ! $changed ) {
			return false;
		}

		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, last_error = %s WHERE rescue_id = %d AND status = %s',
				$this->messages(),
				self::CANCELLED,
				$reason,
				$rescue_id,
				self::PENDING
			)
		);

		return true;
	}

	/**
	 * Current UTC time in the database format.
	 */
	private function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Full name of the rescue table.
	 */
	private function rescues(): string {
		return $this->tables->name( TableNames::RESCUES );
	}

	/**
	 * Full name of the reminder table.
	 */
	private function messages(): string {
		return $this->tables->name( TableNames::RESCUE_MESSAGES );
	}
}
