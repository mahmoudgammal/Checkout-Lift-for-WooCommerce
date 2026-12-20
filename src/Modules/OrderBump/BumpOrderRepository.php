<?php
/**
 * Stored bump revenue.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames;

/**
 * One row per order and bump: what the bump brought in and what was refunded.
 *
 * The table holds no personal data: ids, a currency and two amounts. A row
 * belongs to the checkout attempt that placed the order and is removed with
 * it, or with the order.
 */
final class BumpOrderRepository {

	/**
	 * Create the repository.
	 *
	 * @param TableNames $tables Module table names.
	 */
	public function __construct( private TableNames $tables ) {
	}

	/**
	 * Store a bump's revenue for an order, once.
	 *
	 * @param int    $order_id   Order id.
	 * @param string $bump_id    Bump id.
	 * @param int    $attempt_id Checkout attempt that placed the order.
	 * @param string $currency   Order currency.
	 * @param string $amount     Revenue, normalized by wc_format_decimal().
	 */
	public function record( int $order_id, string $bump_id, int $attempt_id, string $currency, string $amount ): bool {
		global $wpdb;

		if ( $order_id < 1 || $attempt_id < 1 || '' === $bump_id ) {
			return false;
		}

		$sql = 'INSERT IGNORE INTO %i (order_id,bump_id,attempt_id,currency,amount,created_at) VALUES (%d,%s,%d,%s,%s,%s)';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Module-owned table; identifier and values are bound.
		return 1 === $wpdb->query( $wpdb->prepare( $sql, $this->table(), $order_id, $bump_id, $attempt_id, $currency, $amount, gmdate( 'Y-m-d H:i:s' ) ) );
	}

	/**
	 * Store what has been refunded of a bump in an order.
	 *
	 * @param int    $order_id Order id.
	 * @param string $bump_id  Bump id.
	 * @param string $refunded Refunded amount, normalized by wc_format_decimal().
	 */
	public function set_refunded( int $order_id, string $bump_id, string $refunded ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Module-owned table; identifier and values are bound.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET refunded_amount=%s WHERE order_id=%d AND bump_id=%s', $this->table(), $refunded, $order_id, $bump_id ) );
	}

	/**
	 * Remove an order's rows.
	 *
	 * @param int $order_id Order id.
	 */
	public function delete_for_order( int $order_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Module-owned table; identifier and value are bound.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE order_id=%d', $this->table(), $order_id ) );
	}

	/**
	 * Remove rows whose checkout attempt no longer exists, a bounded batch.
	 *
	 * Attempts are removed by retention and when a test order is discarded;
	 * whichever removed one, its bump rows go here.
	 *
	 * @param int $limit Most rows to remove.
	 */
	public function delete_without_attempt( int $limit ): void {
		global $wpdb;

		$sql = 'DELETE FROM %i WHERE attempt_id NOT IN (SELECT id FROM %i) LIMIT %d';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bounded delete on a module-owned table; identifiers and limit are bound.
		$wpdb->query( $wpdb->prepare( $sql, $this->table(), $this->tables->name( TableNames::ATTEMPTS ), max( 1, $limit ) ) );
	}

	/**
	 * Remove rows created before a time, a bounded batch.
	 *
	 * @param string $cutoff UTC time.
	 * @param int    $limit  Most rows to remove.
	 */
	public function delete_older_than( string $cutoff, int $limit ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bounded delete on a module-owned table; identifier and values are bound.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s LIMIT %d', $this->table(), $cutoff, max( 1, $limit ) ) );
	}

	/**
	 * The table's name on this site.
	 */
	private function table(): string {
		return $this->tables->name( TableNames::BUMP_ORDERS );
	}
}
