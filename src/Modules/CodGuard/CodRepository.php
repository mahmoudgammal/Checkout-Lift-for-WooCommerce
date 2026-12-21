<?php
/**
 * Storage for cash on delivery confirmations.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table with no WordPress API; every read must be current because answers and sends depend on it.

/**
 * One row per cash on delivery order that asked for confirmation.
 *
 * `answer` is what the customer said (confirmed or cancelled), `outcome` is
 * what became of the order (delivered, returned or cancelled), and
 * `flagged_at` marks an order nobody confirmed in time. Every change is a
 * single conditional UPDATE, so two requests cannot both win.
 */
final class CodRepository {

	public const CONFIRMED = 'confirmed';

	public const CANCELLED = 'cancelled';

	public const DELIVERED = 'delivered';

	public const RETURNED = 'returned';

	public const BY_CUSTOMER = 'customer';

	public const BY_STORE = 'store';

	public const MAX_ATTEMPTS = 3;

	private const LEASE_SECONDS = 300;

	/**
	 * Create the repository.
	 *
	 * @param TableNames $tables Table names.
	 */
	public function __construct( private TableNames $tables ) {
	}

	/**
	 * Store a new order waiting for confirmation; nothing when it already has a row.
	 *
	 * @param array{order_id: int, email_hash: string, phone_hash: string, currency: string, order_total: string, due_at: string} $row Values.
	 * @return bool Whether a row was added.
	 */
	public function start( array $row ): bool {
		global $wpdb;

		$now = $this->now();

		return 1 === $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (order_id, email_hash, phone_hash, currency, order_total, due_at, created_at, updated_at) VALUES (%d, %s, %s, %s, %s, %s, %s, %s)',
				$this->table(),
				$row['order_id'],
				$row['email_hash'],
				$row['phone_hash'],
				$row['currency'],
				$row['order_total'],
				$row['due_at'],
				$now,
				$now
			)
		);
	}

	/**
	 * The row of an order.
	 *
	 * @param int $order_id Order ID.
	 * @return array<string, mixed>|null
	 */
	public function find_by_order( int $order_id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d', $this->table(), $order_id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * The row a link token belongs to.
	 *
	 * @param string $token_hash Hash of the token in the link.
	 * @return array<string, mixed>|null
	 */
	public function find_by_token_hash( string $token_hash ): ?array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s', $this->table(), $token_hash ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Whether an order is still waiting for its customer's answer.
	 *
	 * @param int $order_id Order ID.
	 */
	public function awaiting( int $order_id ): bool {
		$row = $this->find_by_order( $order_id );

		return null !== $row && '' === $row['answer'] && '' === $row['outcome'];
	}

	/**
	 * Take the right to send for one attempt: nobody else is sending, it was
	 * not sent, nobody answered, and attempts remain.
	 *
	 * @param int $id Row ID.
	 */
	public function claim( int $id ): bool {
		global $wpdb;

		$now = $this->now();

		return 1 === $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET attempts = attempts + 1, lease_until = %s, updated_at = %s WHERE id = %d AND sent_at IS NULL AND answer = '' AND outcome = '' AND attempts < %d AND (lease_until IS NULL OR lease_until < %s)",
				$this->table(),
				gmdate( 'Y-m-d H:i:s', time() + self::LEASE_SECONDS ),
				$now,
				$id,
				self::MAX_ATTEMPTS,
				$now
			)
		);
	}

	/**
	 * Record the token whose link goes out with this attempt.
	 *
	 * @param int    $id         Row ID.
	 * @param string $token_hash Hash of the token.
	 */
	public function set_token( int $id, string $token_hash ): bool {
		return $this->update( $id, array( 'token_hash' => $token_hash ) );
	}

	/**
	 * Record a sent request.
	 *
	 * @param int    $id      Row ID.
	 * @param string $channel `email` or `message`.
	 */
	public function mark_sent( int $id, string $channel ): bool {
		return $this->update(
			$id,
			array(
				'sent_at'     => $this->now(),
				'channel'     => $channel,
				'lease_until' => null,
			)
		);
	}

	/**
	 * Free the row for a later attempt after a failed send.
	 *
	 * @param int $id Row ID.
	 */
	public function release( int $id ): bool {
		return $this->update( $id, array( 'lease_until' => null ) );
	}

	/**
	 * Make a sent or failed request ready to send again, while nobody
	 * answered: its link stops working at once and the attempts start over.
	 *
	 * @param int $id Row ID.
	 * @return bool Whether the row was reopened.
	 */
	public function reopen( int $id ): bool {
		global $wpdb;

		return 1 === $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET token_hash = NULL, sent_at = NULL, channel = '', attempts = 0, lease_until = NULL, updated_at = %s WHERE id = %d AND answer = '' AND outcome = '' AND (sent_at IS NOT NULL OR attempts >= %d)",
				$this->table(),
				$this->now(),
				$id,
				self::MAX_ATTEMPTS
			)
		);
	}

	/**
	 * Orders flagged as not confirmed in time that are still open, newest
	 * deadline first.
	 *
	 * @param int $limit Most orders.
	 * @return list<int>
	 */
	public function unconfirmed_order_ids( int $limit ): array {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT order_id FROM %i WHERE answer = '' AND outcome = '' AND flagged_at IS NOT NULL ORDER BY due_at DESC LIMIT %d",
				$this->table(),
				$limit
			)
		);

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Rows to send now: not sent, not answered, attempts left, not being sent.
	 *
	 * @param int $limit Most rows.
	 * @return list<array<string, mixed>>
	 */
	public function due_to_send( int $limit ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE sent_at IS NULL AND answer = '' AND outcome = '' AND attempts < %d AND (lease_until IS NULL OR lease_until < %s) ORDER BY id LIMIT %d",
				$this->table(),
				self::MAX_ATTEMPTS,
				$this->now(),
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Rows whose time to confirm passed without an answer and that are not flagged yet.
	 *
	 * @param int $limit Most rows.
	 * @return list<array<string, mixed>>
	 */
	public function due_to_flag( int $limit ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE answer = '' AND outcome = '' AND flagged_at IS NULL AND due_at <= %s ORDER BY due_at LIMIT %d",
				$this->table(),
				$this->now(),
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Flag a row as not confirmed in time, once.
	 *
	 * @param int $id Row ID.
	 */
	public function flag( int $id ): bool {
		global $wpdb;

		$now = $this->now();

		return 1 === $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET flagged_at = %s, updated_at = %s WHERE id = %d AND flagged_at IS NULL AND answer = '' AND outcome = ''",
				$this->table(),
				$now,
				$now,
				$id
			)
		);
	}

	/**
	 * Record the customer's confirmation, once, before anything else ended it.
	 *
	 * @param int $id Row ID.
	 */
	public function confirm( int $id ): bool {
		global $wpdb;

		$now = $this->now();

		return 1 === $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET answer = %s, answered_at = %s, updated_at = %s WHERE id = %d AND answer = '' AND outcome = ''",
				$this->table(),
				self::CONFIRMED,
				$now,
				$now,
				$id
			)
		);
	}

	/**
	 * Record a cancellation, once, while the order has no outcome.
	 *
	 * @param int    $id     Row ID.
	 * @param string $source `customer` or `store`.
	 */
	public function cancel( int $id, string $source ): bool {
		global $wpdb;

		$now    = $this->now();
		$answer = self::BY_CUSTOMER === $source ? self::CANCELLED : '';

		return 1 === $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET answer = IF(%s = '', answer, %s), answered_at = IF(%s = '', answered_at, %s), outcome = %s, cancel_source = %s, outcome_at = %s, updated_at = %s WHERE id = %d AND outcome = ''",
				$this->table(),
				$answer,
				$answer,
				$answer,
				$now,
				self::CANCELLED,
				$source,
				$now,
				$now,
				$id
			)
		);
	}

	/**
	 * Record a delivered or returned order; true only when it changed. An
	 * order the customer cancelled from the link was never shipped, so it
	 * never becomes a delivery or a return.
	 *
	 * @param int    $id      Row ID.
	 * @param string $outcome `delivered` or `returned`.
	 */
	public function set_outcome( int $id, string $outcome ): bool {
		global $wpdb;

		$now = $this->now();

		return 1 === $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET outcome = %s, cancel_source = %s, outcome_at = %s, updated_at = %s WHERE id = %d AND outcome <> %s AND cancel_source <> %s',
				$this->table(),
				$outcome,
				'',
				$now,
				$now,
				$id,
				$outcome,
				self::BY_CUSTOMER
			)
		);
	}

	/**
	 * Returned orders of one email or phone code since a time.
	 *
	 * @param string $column `email_hash` or `phone_hash`.
	 * @param string $hash   Keyed code.
	 * @param string $since  UTC time.
	 */
	public function returns_since( string $column, string $hash, string $since ): int {
		global $wpdb;

		if ( '' === $hash || ! in_array( $column, array( 'email_hash', 'phone_hash' ), true ) ) {
			return 0;
		}

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE %i = %s AND outcome = %s AND outcome_at >= %s',
				$this->table(),
				$column,
				$hash,
				self::RETURNED,
				$since
			)
		);
	}

	/**
	 * Counts and values per currency for rows created since a time.
	 *
	 * @param string $from UTC time.
	 * @return list<array<string, mixed>>
	 */
	public function figures( string $from ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT currency, COUNT(*) AS asked,
				SUM(answer = %s) AS confirmed_count, COALESCE(SUM(CASE WHEN answer = %s THEN order_total END), 0) AS confirmed_value,
				SUM(outcome = %s) AS cancelled_count, COALESCE(SUM(CASE WHEN outcome = %s THEN order_total END), 0) AS cancelled_value,
				SUM(outcome = %s AND cancel_source = %s) AS customer_cancelled_count,
				SUM(flagged_at IS NOT NULL AND answer = '') AS unconfirmed_count, COALESCE(SUM(CASE WHEN flagged_at IS NOT NULL AND answer = '' THEN order_total END), 0) AS unconfirmed_value,
				SUM(outcome = %s) AS delivered_count, COALESCE(SUM(CASE WHEN outcome = %s THEN order_total END), 0) AS delivered_value,
				SUM(outcome = %s) AS returned_count, COALESCE(SUM(CASE WHEN outcome = %s THEN order_total END), 0) AS returned_value
				FROM %i WHERE created_at >= %s GROUP BY currency ORDER BY asked DESC",
				self::CONFIRMED,
				self::CONFIRMED,
				self::CANCELLED,
				self::CANCELLED,
				self::CANCELLED,
				self::BY_CUSTOMER,
				self::DELIVERED,
				self::DELIVERED,
				self::RETURNED,
				self::RETURNED,
				$this->table(),
				$from
			),
			ARRAY_A
		);

		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Rows of one email code, for a personal data export.
	 *
	 * @param string $email_hash Keyed email code.
	 * @return list<array<string, mixed>>
	 */
	public function for_email( string $email_hash ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email_hash = %s ORDER BY id', $this->table(), $email_hash ), ARRAY_A );

		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Delete the rows of one email code.
	 *
	 * @param string $email_hash Keyed email code.
	 * @return int Rows deleted.
	 */
	public function delete_for_email( string $email_hash ): int {
		global $wpdb;

		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email_hash = %s', $this->table(), $email_hash ) );
	}

	/**
	 * Set an order's total after a line was added to it. `updated_at` stays
	 * as it was: the confirmation link's expiry counts from it (`CodLink`).
	 *
	 * @param int    $order_id Order ID.
	 * @param string $total    The order's total now.
	 */
	public function set_order_total( int $order_id, string $total ): void {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET order_total = %s WHERE order_id = %d', $this->table(), $total, $order_id ) );
	}

	/**
	 * Delete the row of a deleted order.
	 *
	 * @param int $order_id Order ID.
	 */
	public function delete_for_order( int $order_id ): void {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE order_id = %d', $this->table(), $order_id ) );
	}

	/**
	 * Delete rows created before a time, a batch at a time.
	 *
	 * @param string $cutoff UTC time.
	 * @param int    $limit  Most rows.
	 */
	public function delete_older_than( string $cutoff, int $limit ): void {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s ORDER BY id LIMIT %d', $this->table(), $cutoff, $limit ) );
	}

	/**
	 * Change columns of one row.
	 *
	 * @param int                  $id     Row ID.
	 * @param array<string, mixed> $values Columns and values.
	 */
	private function update( int $id, array $values ): bool {
		global $wpdb;

		$values['updated_at'] = $this->now();

		return false !== $wpdb->update( $this->table(), $values, array( 'id' => $id ) );
	}

	/**
	 * Prefixed table name.
	 */
	private function table(): string {
		return $this->tables->name( TableNames::COD_ORDERS );
	}

	/**
	 * Current UTC time in MySQL format.
	 */
	private function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
