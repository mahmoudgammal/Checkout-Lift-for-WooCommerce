<?php
/**
 * Unsubscribe records in WordPress personal-data requests.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe;

/**
 * Exports an address's opt-out and keeps it through erasure.
 *
 * Erasing the opt-out would let recovery emails reach the address again, so
 * the eraser keeps it and says why. The record holds a keyed hash, not the
 * address.
 */
final class UnsubscribePrivacy {

	/**
	 * Exporter and eraser key.
	 */
	private const ID = 'checkout-lift-for-woocommerce-pro-unsubscribe';

	/**
	 * Create the privacy hooks.
	 *
	 * @param SuppressionKey   $key   Site secret.
	 * @param SuppressionTable $table Opt-out storage.
	 */
	public function __construct(
		private SuppressionKey $key,
		private SuppressionTable $table
	) {
	}

	/**
	 * Add the exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Registered exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_exporter( array $exporters ): array {
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'Recovery email opt-out', 'checkout-lift-for-woocommerce' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Add the eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Registered erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_eraser( array $erasers ): array {
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'Recovery email opt-out', 'checkout-lift-for-woocommerce' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Export the opt-out of one address, if it has one.
	 *
	 * @param string $email_address Address being exported.
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public function export( string $email_address ): array {
		$added_at = $this->added_at( $email_address );

		if ( null === $added_at ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		return array(
			'data' => array(
				array(
					'group_id'    => 'scfe-recovery-opt-out',
					'group_label' => __( 'Recovery email opt-out', 'checkout-lift-for-woocommerce' ),
					'item_id'     => 'scfe-recovery-opt-out',
					'data'        => array(
						array(
							'name'  => __( 'Unsubscribed from recovery emails', 'checkout-lift-for-woocommerce' ),
							'value' => $added_at . ' UTC',
						),
					),
				),
			),
			'done' => true,
		);
	}

	/**
	 * Keep the opt-out of one address and say why.
	 *
	 * @param string $email_address Address being erased.
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public function erase( string $email_address ): array {
		$kept = null !== $this->added_at( $email_address );

		return array(
			'items_removed'  => false,
			'items_retained' => $kept,
			'messages'       => $kept
				? array( __( 'Kept the record that this address unsubscribed from recovery emails, so that none are sent to it again. The record holds a keyed hash of the address, not the address itself.', 'checkout-lift-for-woocommerce' ) )
				: array(),
			'done'           => true,
		);
	}

	/**
	 * When the address opted out, if it did.
	 *
	 * @param string $email_address Address.
	 */
	private function added_at( string $email_address ): ?string {
		if ( ! is_email( $email_address ) ) {
			return null;
		}

		return $this->table->added_at( $this->key->email_hash( $email_address ) );
	}
}
