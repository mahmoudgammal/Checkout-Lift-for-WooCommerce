<?php
/**
 * Authenticated Lite checkout-value endpoint.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings;
use DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpFigures;
use DateTimeImmutable;
use DateTimeZone;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Serves free checkout funnel and abandoned-value aggregates.
 */
final class RevenueController {

	public const NAMESPACE = 'scfe/v1';
	public const ROUTE     = '/revenue/overview';

	/**
	 * Longest chosen range, counted as days between its two dates.
	 */
	private const MAX_DAYS = 365;

	/**
	 * Create the Lite revenue controller.
	 *
	 * @param RevenueQuery    $query    Lite aggregate reader.
	 * @param PrivacySettings $privacy  Tracking settings.
	 * @param FrictionReport  $friction Checkout friction for the same period and currency.
	 * @param BumpFigures     $bump     Order bump figures for the same period and currency.
	 */
	public function __construct(
		private RevenueQuery $query,
		private PrivacySettings $privacy,
		private FrictionReport $friction,
		private BumpFigures $bump
	) {
	}

	/** Register the read-only route. */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'permitted' ),
				'args'                => $this->args(),
			)
		);
	}

	/** Require WooCommerce report access. */
	public function permitted(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Return the Lite overview of a period, in the store's currency unless
	 * the request names another.
	 *
	 * @param WP_REST_Request $request Validated request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle( WP_REST_Request $request ) {
		$currency = strtoupper( (string) $request->get_param( 'currency' ) );

		if ( '' === $currency ) {
			$currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';
		}

		$range = $this->requested_range( $request );

		if ( null === $range ) {
			return new WP_Error( 'scfe_invalid_range', __( 'Choose a first and a last day, at most a year apart, with the first day not in the future.', 'checkout-lift-for-woocommerce' ), array( 'status' => 400 ) );
		}

		[ $before, $from, $to, $days ] = $range;
		$filters                       = array(
			'from'     => $from,
			'to'       => $to,
			'currency' => $currency,
		);
		$earlier                       = array(
			'from'     => $before,
			'to'       => $from,
			'currency' => $currency,
		);

		return new WP_REST_Response(
			array(
				'tracking' => $this->privacy->tracking_enabled(),
				'period'   => array(
					'days' => $days,
					'from' => $from,
					'to'   => $to,
				),
				'filters'  => array(
					'currency' => $currency,
				),
				'totals'   => $this->query->overview( $filters ),
				'previous' => $this->query->overview( $earlier ),
				'friction' => $this->friction->compared_with( $filters, $earlier ),
				'bump'     => $this->bump->for_filters( $filters ),
			),
			200
		);
	}

	/**
	 * Define route arguments.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function args(): array {
		return array(
			'period'   => array(
				'type'    => 'integer',
				'default' => 30,
				'enum'    => array( 7, 30 ),
			),
			'from'     => $this->date_arg(),
			'to'       => $this->date_arg(),
			'currency' => array(
				'type'              => 'string',
				'default'           => '',
				'pattern'           => '^[A-Za-z]{3}$|^$',
				'sanitize_callback' => static fn( string $value ): string => strtoupper( $value ),
			),
		);
	}

	/**
	 * A calendar date argument, empty when the period is given in days.
	 *
	 * @return array<string, mixed>
	 */
	private function date_arg(): array {
		return array(
			'type'    => 'string',
			'default' => '',
			'pattern' => '^[0-9]{4}-[0-9]{2}-[0-9]{2}$|^$',
		);
	}

	/**
	 * The range a request asks for: its two dates when it has them, else its
	 * number of days. Null when the dates do not make a usable range.
	 *
	 * @param WP_REST_Request $request Validated request.
	 * @return array{0:string,1:string,2:string,3:int}|null
	 */
	private function requested_range( WP_REST_Request $request ): ?array {
		$from = (string) $request->get_param( 'from' );
		$to   = (string) $request->get_param( 'to' );
		$zone = wp_timezone();
		$now  = new DateTimeImmutable( 'now', $zone );

		if ( '' === $from && '' === $to ) {
			$days = (int) $request->get_param( 'period' );

			return $this->bounds( $now->setTime( 0, 0 )->modify( '-' . ( $days - 1 ) . ' days' ), $now, $days );
		}

		$first = $this->day( $from, $zone );
		$last  = $this->day( $to, $zone );

		if ( null === $first || null === $last || $first > $now ) {
			return null;
		}

		$days = (int) $first->diff( $last )->format( '%r%a' );

		if ( $days < 0 || $days > self::MAX_DAYS ) {
			return null;
		}

		return $this->bounds( $first, min( $last->modify( '+1 day' ), $now ), $days + 1 );
	}

	/**
	 * Parse a strict calendar date at the start of its day.
	 *
	 * @param string       $value Submitted date.
	 * @param DateTimeZone $zone  Merchant timezone.
	 */
	private function day( string $value, DateTimeZone $zone ): ?DateTimeImmutable {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $zone );

		return false !== $date && $date->format( 'Y-m-d' ) === $value ? $date : null;
	}

	/**
	 * The UTC bounds of a period and the start of the period before it.
	 *
	 * A period that includes today ends now, so today is only partly over. The
	 * period before it lasts exactly as long and ends where the period starts,
	 * so the two are compared over the same length of time.
	 *
	 * @param DateTimeImmutable $from Start of the period.
	 * @param DateTimeImmutable $to   End of the period.
	 * @param int               $days Calendar days the period covers.
	 * @return array{0:string,1:string,2:string,3:int}
	 */
	private function bounds( DateTimeImmutable $from, DateTimeImmutable $to, int $days ): array {
		$length = $to->getTimestamp() - $from->getTimestamp();
		$utc    = new DateTimeZone( 'UTC' );

		return array(
			$from->modify( '-' . $length . ' seconds' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			$from->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			$to->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			$days,
		);
	}
}
