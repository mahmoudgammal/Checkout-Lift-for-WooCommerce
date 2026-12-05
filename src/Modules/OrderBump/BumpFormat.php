<?php
/**
 * One bump as the admin screen sends and receives it.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * The fields a bump route accepts, and a stored bump with what the screen
 * shows beside it. Lite's route for its bump and Pro's route for its list
 * describe a bump the same way. Pro adds its own fields of a bump, such as
 * its discount, through `scfe_order_bump_schema` and
 * `scfe_order_bump_described`, and stores them itself.
 */
final class BumpFormat {

	/**
	 * Create the format.
	 *
	 * @param BumpProduct $products The offered product's name and problem.
	 */
	public function __construct( private BumpProduct $products ) {
	}

	/**
	 * REST schema of a bump's stored fields, with any an add-on adds.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function schema(): array {
		$own = $this->own_schema();

		/**
		 * Filters the fields a bump route accepts. An add-on adds the schema
		 * of fields it stores itself; Lite's own fields cannot be removed.
		 *
		 * @param array<string, array<string, mixed>> $schema Field schemas by name.
		 */
		$schema = apply_filters( 'scfe_order_bump_schema', $own );

		return is_array( $schema ) ? array_merge( $schema, $own ) : $own;
	}

	/**
	 * REST schema of the fields Lite stores.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function own_schema(): array {
		return array(
			'enabled'     => array( 'type' => 'boolean' ),
			'product_id'  => array(
				'type'    => 'integer',
				'minimum' => 0,
			),
			'title'       => array(
				'type'      => 'string',
				'maxLength' => BumpSettings::TITLE_LENGTH,
			),
			'description' => array(
				'type'      => 'string',
				'maxLength' => BumpSettings::DESCRIPTION_LENGTH,
			),
			'image'       => array(
				'type' => 'string',
				'enum' => BumpSettings::IMAGES,
			),
			'image_id'    => array(
				'type'    => 'integer',
				'minimum' => 0,
			),
		);
	}

	/**
	 * A stored bump with the product's name, why it is not offered, the
	 * chosen image's address, the product's own image and price for the
	 * screen's preview, and its dates as the site shows dates.
	 *
	 * @param array{id: string, enabled: bool, product_id: int, title: string, description: string, image: string, image_id: int, created_at: string, modified_at: string} $bump Stored bump.
	 * @return array<string, mixed>
	 */
	public function describe( array $bump ): array {
		$product_id = $bump['product_id'];
		$image_url  = BumpSettings::IMAGE_CUSTOM === $bump['image'] ? wp_get_attachment_image_url( $bump['image_id'], 'thumbnail' ) : '';

		$described = array_merge(
			$bump,
			array(
				'product_name'      => $this->products->name( $product_id ),
				'problem'           => $product_id > 0 ? $this->products->problem( $product_id ) : '',
				'image_url'         => is_string( $image_url ) ? $image_url : '',
				'product_image_url' => $this->products->image_url( $product_id ),
				'price_text'        => $this->products->price_text( $product_id ),
				'created'           => BumpDates::label( $bump['created_at'] ),
				'modified'          => BumpDates::label( $bump['modified_at'] ),
			)
		);

		/**
		 * Filters a bump as the admin screen receives it. An add-on adds the
		 * values of fields it stores itself.
		 *
		 * @param array<string, mixed> $described The bump with what the screen shows beside it.
		 * @param array                $bump      The stored bump, with its id.
		 */
		$filtered = apply_filters( 'scfe_order_bump_described', $described, $bump );

		return is_array( $filtered ) ? array_merge( $filtered, $described ) : $described;
	}

	/**
	 * What a described bump offers and shows, without its dates: two
	 * descriptions that differ here mean the merchant changed the bump.
	 *
	 * @param array<string, mixed> $described A described bump.
	 * @return array<string, mixed>
	 */
	public static function content( array $described ): array {
		return array_diff_key( $described, array_flip( array( 'created_at', 'modified_at', 'created', 'modified' ) ) );
	}
}
