<?php
/**
 * Checkout friction report.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

/**
 * Turns friction counts into what the Revenue Analytics page shows, under
 * the owner's 30-attempt floor: nothing for a period with fewer than 30
 * attempts, and no count for a row with fewer than 30 attempts behind it.
 */
final class FrictionReport {

	/**
	 * Fewest attempts behind any number shown (owner decision, 2026-12-01).
	 */
	public const MIN_ATTEMPTS = 30;

	/**
	 * Fields listed by name, at most.
	 */
	private const TOP_FIELDS = 5;

	/**
	 * Furthest steps, by the number `FrictionQuery::abandoned_stops()` uses.
	 */
	private const STEPS = array( 'opened', 'shipping', 'payment', 'place_order' );

	/**
	 * Create the report.
	 *
	 * @param FrictionQuery  $query  Friction counts.
	 * @param FrictionLabels $labels Subject names.
	 */
	public function __construct(
		private FrictionQuery $query,
		private FrictionLabels $labels
	) {
	}

	/**
	 * The report for a period and currency.
	 *
	 * @param array{from: string, to: string, currency: string} $filters Period and currency.
	 * @return array<string, mixed>
	 */
	public function for_filters( array $filters ): array {
		$health   = $this->query->health( $filters );
		$attempts = $health['attempts'];
		$report   = array(
			'attempts' => $attempts,
			'minimum'  => self::MIN_ATTEMPTS,
			'ready'    => $attempts >= self::MIN_ATTEMPTS,
		);

		if ( ! $report['ready'] ) {
			return $report;
		}

		return $report + array(
			'failure_rate' => $this->percent( $health['with_failures'], $attempts ),
			'fields'       => $this->fields( $this->query->failures( $filters ), $attempts ),
			'stops'        => $this->stops( $this->query->abandoned_stops( $filters ) ),
		);
	}

	/**
	 * The report for a period, with the failing share of the period before.
	 *
	 * The earlier share is null when that period has fewer than 30 attempts,
	 * so a comparison is never drawn from a handful of checkouts.
	 *
	 * @param array{from: string, to: string, currency: string} $filters  Period and currency.
	 * @param array{from: string, to: string, currency: string} $previous The period before, same currency.
	 * @return array<string, mixed>
	 */
	public function compared_with( array $filters, array $previous ): array {
		$report = $this->for_filters( $filters );

		if ( ! $report['ready'] ) {
			return $report;
		}

		$before = $this->query->health( $previous );

		$report['previous_failure_rate'] = $before['attempts'] >= self::MIN_ATTEMPTS
			? $this->percent( $before['with_failures'], $before['attempts'] )
			: null;

		return $report;
	}

	/**
	 * The fields that failed in the most attempts, each with at least 30
	 * behind it; whether any others failed is said without a number.
	 *
	 * @param array{fields: array<string, int>, reasons: array<string, array<string, int>>} $failures Counts.
	 * @param int                                                                           $attempts Attempts in the period.
	 * @return array{rows: list<array<string, mixed>>, others: bool}
	 */
	private function fields( array $failures, int $attempts ): array {
		$rows   = array();
		$others = false;

		arsort( $failures['fields'] );

		foreach ( $failures['fields'] as $subject => $count ) {
			if ( $count < self::MIN_ATTEMPTS || CheckoutEvent::SUBJECT_OTHER === $subject || count( $rows ) >= self::TOP_FIELDS ) {
				$others = true;
				continue;
			}

			$reasons = $failures['reasons'][ $subject ] ?? array();
			arsort( $reasons );

			$rows[] = array(
				'label'        => $this->labels->label( (string) $subject ),
				'configurable' => $this->labels->is_configurable( (string) $subject ),
				'attempts'     => $count,
				'share'        => $this->percent( $count, $attempts ),
				'reason'       => (string) ( array_key_first( $reasons ) ?? CheckoutEvent::REASON_OTHER ),
			);
		}

		return array(
			'rows'   => $rows,
			'others' => $others,
		);
	}

	/**
	 * Abandoned attempts by the furthest step reached; a step with fewer
	 * than 30 attempts has no count.
	 *
	 * @param array<int, int> $stops Attempts by step number.
	 * @return array{abandoned: int, rows: list<array{step: string, attempts: int|null, share: float|null}>}
	 */
	private function stops( array $stops ): array {
		$abandoned = array_sum( $stops );
		$rows      = array();

		foreach ( self::STEPS as $number => $step ) {
			$count  = $stops[ $number ] ?? 0;
			$shown  = $count >= self::MIN_ATTEMPTS;
			$rows[] = array(
				'step'     => $step,
				'attempts' => $shown ? $count : null,
				'share'    => $shown ? $this->percent( $count, $abandoned ) : null,
			);
		}

		return array(
			'abandoned' => $abandoned,
			'rows'      => $rows,
		);
	}

	/**
	 * A share as a percentage with one decimal.
	 *
	 * @param int $part  Part.
	 * @param int $whole Whole.
	 */
	private function percent( int $part, int $whole ): float {
		return $whole > 0 ? round( ( $part / $whole ) * 100, 1 ) : 0.0;
	}
}
