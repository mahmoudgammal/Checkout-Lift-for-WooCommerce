<?php
/**
 * A bump's stored figures, as a whole.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames;
use DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\CheckoutEvent;

/**
 * Moves or removes every stored figure of one bump: the times it was shown
 * and accepted, and its revenue rows. Orders are never changed: their lines
 * keep the product and the bump marker.
 *
 * Each statement changes a bounded batch and runs again until nothing is
 * left, so a store with years of rows is never locked by one long query.
 */
final class BumpRecords {

	/**
	 * Most rows one statement changes.
	 */
	private const BATCH = 1000;

	/**
	 * Create the records.
	 *
	 * @param TableNames $tables Module table names.
	 */
	public function __construct( private TableNames $tables ) {
	}

	/**
	 * File a bump's figures under another id.
	 *
	 * @param string $from Id the figures are stored under.
	 * @param string $to   Id to store them under.
	 */
	public function move( string $from, string $to ): bool {
		return $this->in_batches( 'UPDATE %i SET subject=%s WHERE event IN (%s,%s) AND subject=%s LIMIT %d', array( $this->tables->name( TableNames::EVENTS ), $to, CheckoutEvent::BUMP_SHOWN, CheckoutEvent::BUMP_ACCEPTED, $from ) )
			&& $this->in_batches( 'UPDATE %i SET bump_id=%s WHERE bump_id=%s LIMIT %d', array( $this->tables->name( TableNames::BUMP_ORDERS ), $to, $from ) );
	}

	/**
	 * Remove a bump's figures for good.
	 *
	 * @param string $id Bump id.
	 */
	public function purge( string $id ): bool {
		return $this->in_batches( 'DELETE FROM %i WHERE event IN (%s,%s) AND subject=%s LIMIT %d', array( $this->tables->name( TableNames::EVENTS ), CheckoutEvent::BUMP_SHOWN, CheckoutEvent::BUMP_ACCEPTED, $id ) )
			&& $this->in_batches( 'DELETE FROM %i WHERE bump_id=%s LIMIT %d', array( $this->tables->name( TableNames::BUMP_ORDERS ), $id ) );
	}

	/**
	 * Run a statement one batch at a time until a batch changes fewer rows
	 * than it may.
	 *
	 * @param string            $sql  Statement whose last placeholder is the batch size.
	 * @param array<int, mixed> $args Values for the other placeholders.
	 */
	private function in_batches( string $sql, array $args ): bool {
		global $wpdb;

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bounded change on module-owned tables; identifiers and values are bound.
			$changed = $wpdb->query( $wpdb->prepare( $sql, ...array_merge( $args, array( self::BATCH ) ) ) );

			if ( false === $changed ) {
				return false;
			}
		} while ( $changed >= self::BATCH );

		return true;
	}
}
