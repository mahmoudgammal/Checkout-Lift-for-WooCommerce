<?php
/**
 * Personal data held for payment reminders.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\SuppressionKey;

/**
 * Export, erasure and retention of rescue rows, found by the keyed hash of
 * the address, and the text this feature adds to the privacy policy guide.
 */
final class RescuePrivacy {

	private const ID = 'checkout-lift-for-woocommerce-payment-reminders';

	/**
	 * Rescues deleted per retention run.
	 */
	private const BATCH = 500;

	/**
	 * Create the privacy handler.
	 *
	 * @param RescueRepository $rescues  Storage.
	 * @param SuppressionKey   $key      Keyed hash of addresses.
	 * @param PrivacySettings  $settings Retention setting.
	 */
	public function __construct(
		private RescueRepository $rescues,
		private SuppressionKey $key,
		private PrivacySettings $settings
	) {
	}

	/**
	 * Add the exporter.
	 *
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public function register_exporter( $exporters ) {
		$exporters             = is_array( $exporters ) ? $exporters : array();
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'Payment reminders', 'checkout-lift-for-woocommerce' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Add the eraser.
	 *
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public function register_eraser( $erasers ) {
		$erasers             = is_array( $erasers ) ? $erasers : array();
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'Payment reminders', 'checkout-lift-for-woocommerce' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Export the reminders kept for an address.
	 *
	 * @param string $email_address Address.
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public function export( $email_address ): array {
		$data = array();

		foreach ( $this->rows( (string) $email_address ) as $row ) {
			$data[] = array(
				'group_id'    => 'scfe-payment-reminders',
				'group_label' => __( 'Payment reminders', 'checkout-lift-for-woocommerce' ),
				'item_id'     => 'scfe-payment-reminder-' . (int) $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Order', 'checkout-lift-for-woocommerce' ),
						'value' => (string) (int) $row['order_id'],
					),
					array(
						'name'  => __( 'Payment failed', 'checkout-lift-for-woocommerce' ),
						'value' => (string) $row['failed_at'] . ' UTC',
					),
					array(
						'name'  => __( 'Reminders sent', 'checkout-lift-for-woocommerce' ),
						'value' => (string) (int) $row['reminders_sent'],
					),
					array(
						'name'  => __( 'Reminder link followed', 'checkout-lift-for-woocommerce' ),
						'value' => null === $row['clicked_at'] ? __( 'No', 'checkout-lift-for-woocommerce' ) : (string) $row['clicked_at'] . ' UTC',
					),
					array(
						'name'  => __( 'Status', 'checkout-lift-for-woocommerce' ),
						'value' => (string) $row['status'],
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
	 * Erase the reminders kept for an address.
	 *
	 * @param string $email_address Address.
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public function erase( $email_address ): array {
		$email   = (string) $email_address;
		$removed = is_email( $email ) ? $this->rescues->delete_for_email( $this->key->email_hash( $email ) ) : 0;

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Delete rescues past the retention setting, never before their 7 days end.
	 */
	public function sweep(): void {
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $this->settings->retention_days() * DAY_IN_SECONDS );

		$this->rescues->delete_older_than( $cutoff, self::BATCH );
		$this->rescues->expire_due();
	}

	/**
	 * Add this feature's text to the privacy policy guide.
	 */
	public function add_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content(
			__( 'Checkout Lift for WooCommerce', 'checkout-lift-for-woocommerce' ),
			wp_kses_post(
				wpautop(
					__( 'When a card or online payment for an order fails, this store may email the customer up to three reminders within 7 days, with a link to pay for the same order. The reminders use the billing email of the order. Checkout Lift keeps the order number, the amount, the payment method, when each reminder was sent and whether its link was followed, and a keyed code made from the email address, not the address itself. Each reminder has an unsubscribe link; an address that unsubscribes gets no more reminders. These records are deleted with the other checkout records after the retention period the store sets, and never kept less than the 7 days a reminder can be sent.', 'checkout-lift-for-woocommerce' )
				)
			)
		);
	}

	/**
	 * Rescue rows of an address.
	 *
	 * @param string $email Address.
	 * @return list<array<string, mixed>>
	 */
	private function rows( string $email ): array {
		return is_email( $email ) ? $this->rescues->for_email( $this->key->email_hash( $email ) ) : array();
	}
}
