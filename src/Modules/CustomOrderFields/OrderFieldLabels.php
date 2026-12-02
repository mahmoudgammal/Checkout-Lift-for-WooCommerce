<?php
/**
 * Field labels kept with an order.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\CustomOrderFields;

use WC_Order;

/**
 * Keeps, on the order, the label and type of each custom field it answered.
 *
 * Order screens and emails name an answer from the field's current settings.
 * Once the merchant deletes the field there is nothing to name it by, and the
 * answer would no longer be shown; the copy kept here is what names it then.
 */
final class OrderFieldLabels {

	private const META_KEY = '_scfe_field_labels';

	/**
	 * Keep the label and type of the given fields on the order, replacing
	 * what an earlier attempt at the same order kept. The caller saves the order.
	 *
	 * @param WC_Order                                          $order       Order being created.
	 * @param array<string, array{label: string, type: string}> $definitions Definitions of the answered fields, by field key.
	 */
	public function remember( WC_Order $order, array $definitions ): void {
		if ( array() === $definitions ) {
			$order->delete_meta_data( self::META_KEY );

			return;
		}

		$labels = array();

		foreach ( $definitions as $field_key => $definition ) {
			$labels[ $field_key ] = array(
				'label' => $definition['label'],
				'type'  => $definition['type'],
			);
		}

		$order->update_meta_data( self::META_KEY, $labels );
	}

	/**
	 * Return the fields kept on an order, by field key.
	 *
	 * Stored meta is read back as untrusted: anything not in the kept shape is left out.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, array{label: string, type: string}>
	 */
	public function of( WC_Order $order ): array {
		$stored = $order->get_meta( self::META_KEY, true );
		$labels = array();

		foreach ( is_array( $stored ) ? $stored : array() as $field_key => $kept ) {
			if ( is_string( $field_key ) && is_array( $kept ) && is_string( $kept['label'] ?? null ) && is_string( $kept['type'] ?? null ) ) {
				$labels[ $field_key ] = array(
					'label' => $kept['label'],
					'type'  => $kept['type'],
				);
			}
		}

		return $labels;
	}
}
