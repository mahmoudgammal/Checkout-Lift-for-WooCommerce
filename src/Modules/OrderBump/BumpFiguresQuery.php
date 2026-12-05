<?php
/**
 * Reads the order bump's figures.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames;
use DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\CheckoutEvent;

/**
 * Bounded aggregates for one period and currency. Impressions and
 * acceptances are counted by the attempt's first visit, as the rest of the
 * Revenue Analytics page counts attempts; orders and revenue by the time the
 * order was placed.
 */
final class BumpFiguresQuery {

	/**
	 * Create the query.
	 *
	 * @param TableNames $tables Plugin table names.
	 */
	public function __construct( private TableNames $tables ) {
	}

	/**
	 * Count the attempts that were shown the bump and those that accepted it.
	 *
	 * @param array{from: string, to: string, currency: string} $filters Period in UTC and currency.
	 * @return array{shown: int, accepted: int}
	 */
	public function attempts( array $filters ): array {
		global $wpdb;

		$sql = 'SELECT e.event, COUNT(DISTINCT e.attempt_id) AS attempts FROM %i e INNER JOIN %i a ON a.id=e.attempt_id WHERE e.event IN (%s,%s) AND a.first_seen_at>=%s AND a.first_seen_at<%s AND a.currency=%s GROUP BY e.event';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bounded aggregate over module-owned indexed tables; identifiers and values are bound.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $this->tables->name( TableNames::EVENTS ), $this->tables->name( TableNames::ATTEMPTS ), CheckoutEvent::BUMP_SHOWN, CheckoutEvent::BUMP_ACCEPTED, $filters['from'], $filters['to'], $filters['currency'] ), ARRAY_A );

		$counts = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$counts[ (string) $row['event'] ] = (int) $row['attempts'];
		}

		return array(
			'shown'    => $counts[ CheckoutEvent::BUMP_SHOWN ] ?? 0,
			'accepted' => $counts[ CheckoutEvent::BUMP_ACCEPTED ] ?? 0,
		);
	}

	/**
	 * Count the orders placed with the bump and what the bump brought in
	 * after refunds.
	 *
	 * @param array{from: string, to: string, currency: string} $filters Period in UTC and currency.
	 * @return array{orders: int, revenue: string}
	 */
	public function orders( array $filters ): array {
		global $wpdb;

		$sql = 'SELECT COUNT(DISTINCT order_id) AS orders, COALESCE(SUM(amount-refunded_amount),0) AS revenue FROM %i WHERE currency=%s AND created_at>=%s AND created_at<%s';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bounded aggregate on a module-owned indexed table; identifier and values are bound.
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $this->tables->name( TableNames::BUMP_ORDERS ), $filters['currency'], $filters['from'], $filters['to'] ), ARRAY_A );

		return array(
			'orders'  => (int) ( $row['orders'] ?? 0 ),
			'revenue' => (string) wc_format_decimal( max( 0, (float) ( $row['revenue'] ?? 0 ) ), 4 ),
		);
	}
}
