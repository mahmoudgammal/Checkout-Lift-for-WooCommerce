<?php
/**
 * Analytics retention worker.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings;

/**
 * Removes analytics facts using the merchant's recovery retention period.
 */
final class RevenueRetention {

	private const BATCH_LIMIT = 500;

	/**
	 * Create the worker.
	 *
	 * @param AttemptRepository       $attempts Attempt storage.
	 * @param CheckoutEventRepository $events   Friction events of the attempts.
	 * @param PrivacySettings         $privacy  Retention setting.
	 */
	public function __construct(
		private AttemptRepository $attempts,
		private CheckoutEventRepository $events,
		private PrivacySettings $privacy
	) {
	}

	/**
	 * Delete one bounded batch in dependency order: an attempt's events first,
	 * so none is left without its attempt if the run stops between the two.
	 */
	public function run(): void {
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $this->privacy->retention_days() * DAY_IN_SECONDS ) );
		$ids    = $this->attempts->expired_ids( $cutoff, self::BATCH_LIMIT );

		$this->events->delete_for_attempts( $ids );
		$this->attempts->delete_ids( $ids );
	}
}
