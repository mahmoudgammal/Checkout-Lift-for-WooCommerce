<?php
/**
 * Personal data of cash on delivery confirmations.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings;

/**
 * Rows go after the store's retention period, can be exported and erased
 * by email, and are described in the privacy policy guide.
 */
final class CodPrivacy {

	private const ID = 'checkout-lift-for-woocommerce-cod-confirmation';

	private const BATCH = 500;

	/**
	 * Create the privacy handler.
	 *
	 * @param CodRepository   $orders   Confirmation rows.
	 * @param CodIdentity     $identity Keyed codes.
	 * @param PrivacySettings $settings Retention setting.
	 * @param CodSettings     $cod      Whether the feature is on.
	 */
	public function __construct(
		private CodRepository $orders,
		private CodIdentity $identity,
		private PrivacySettings $settings,
		private CodSettings $cod
	) {
	}

	/**
	 * `wp_privacy_personal_data_exporters`.
	 *
	 * @param mixed $exporters Exporters.
	 * @return mixed
	 */
	public function register_exporter( $exporters ) {
		$exporters             = is_array( $exporters ) ? $exporters : array();
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'Cash on delivery confirmations', 'checkout-lift-for-woocommerce' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * `wp_privacy_personal_data_erasers`.
	 *
	 * @param mixed $erasers Erasers.
	 * @return mixed
	 */
	public function register_eraser( $erasers ) {
		$erasers             = is_array( $erasers ) ? $erasers : array();
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'Cash on delivery confirmations', 'checkout-lift-for-woocommerce' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Export the rows of one email.
	 *
	 * @param mixed $email_address Email.
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public function export( $email_address ): array {
		$hash = $this->identity->email( (string) $email_address );
		$data = array();

		foreach ( '' === $hash ? array() : $this->orders->for_email( $hash ) as $row ) {
			$data[] = array(
				'group_id'    => 'scfe-cod-confirmations',
				'group_label' => __( 'Cash on delivery confirmations', 'checkout-lift-for-woocommerce' ),
				'item_id'     => 'scfe-cod-' . (int) $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Order', 'checkout-lift-for-woocommerce' ),
						'value' => (string) (int) $row['order_id'],
					),
					array(
						'name'  => __( 'Answer', 'checkout-lift-for-woocommerce' ),
						'value' => '' === $row['answer'] ? __( 'None', 'checkout-lift-for-woocommerce' ) : (string) $row['answer'],
					),
					array(
						'name'  => __( 'Outcome', 'checkout-lift-for-woocommerce' ),
						'value' => '' === $row['outcome'] ? __( 'None', 'checkout-lift-for-woocommerce' ) : (string) $row['outcome'],
					),
					array(
						'name'  => __( 'Created', 'checkout-lift-for-woocommerce' ),
						'value' => (string) $row['created_at'] . ' UTC',
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erase the rows of one email.
	 *
	 * @param mixed $email_address Email.
	 * @return array<string, mixed>
	 */
	public function erase( $email_address ): array {
		$hash    = $this->identity->email( (string) $email_address );
		$removed = '' === $hash ? 0 : $this->orders->delete_for_email( $hash );

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * `RetentionSweep::HOOK`: delete rows older than the retention period,
	 * never before the longest time a customer may have to confirm.
	 */
	public function sweep(): void {
		$seconds = max( $this->settings->retention_days() * DAY_IN_SECONDS, CodSettings::MAX_HOURS * HOUR_IN_SECONDS );

		$this->orders->delete_older_than( gmdate( 'Y-m-d H:i:s', time() - $seconds ), self::BATCH );
	}

	/**
	 * Privacy policy guide text, while the feature is on.
	 */
	public function add_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) || ! $this->cod->enabled() ) {
			return;
		}

		wp_add_privacy_policy_content(
			__( 'Checkout Lift: cash on delivery confirmation', 'checkout-lift-for-woocommerce' ),
			wp_kses_post(
				wpautop(
					__( 'When a customer chooses cash on delivery, this store asks them to confirm the order by email, with a link to confirm or cancel it. Checkout Lift keeps the order number, the amount, when the request was sent, the answer and what became of the order (delivered, returned or cancelled), with keyed codes made from the email address and phone number, not the values themselves. These records are deleted after the retention period the store sets, and never kept less than 7 days.', 'checkout-lift-for-woocommerce' )
				)
			)
		);
	}
}
