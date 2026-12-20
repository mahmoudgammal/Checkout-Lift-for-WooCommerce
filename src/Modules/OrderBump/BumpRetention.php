<?php
/**
 * Delete bump rows older than the retention period.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings;

/**
 * Bump rows hold no personal data, but the store keeps every tracked record
 * for the one period it sets (owner decision G2, 2026-12-19). Runs on the
 * daily retention sweep, which runs whatever features are on, in bounded
 * batches.
 */
final class BumpRetention {

	private const BATCH = 500;

	/**
	 * Create the sweep.
	 *
	 * @param BumpOrderRepository $rows     Bump rows.
	 * @param PrivacySettings     $settings Retention period.
	 */
	public function __construct( private BumpOrderRepository $rows, private PrivacySettings $settings ) {
	}

	/**
	 * `RetentionSweep::HOOK`.
	 */
	public function sweep(): void {
		$this->rows->delete_older_than( gmdate( 'Y-m-d H:i:s', time() - $this->settings->retention_days() * DAY_IN_SECONDS ), self::BATCH );
	}
}
