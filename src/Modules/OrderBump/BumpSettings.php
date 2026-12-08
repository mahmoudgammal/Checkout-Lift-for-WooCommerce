<?php
/**
 * The merchant's order bump.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * Reads and writes the one bump a store may offer.
 *
 * The same cleaning runs on what the merchant submits and on what the option
 * holds, so a value edited outside the screen cannot reach checkout unchecked.
 */
final class BumpSettings {

	/**
	 * Id of the one bump Lite offers, as events and order lines name it.
	 */
	public const BUMP_ID = 'main';

	/**
	 * Show the offered product's own image.
	 */
	public const IMAGE_PRODUCT = 'product';

	/**
	 * Show no image.
	 */
	public const IMAGE_NONE = 'none';

	/**
	 * Show an image the merchant chose from the media library.
	 */
	public const IMAGE_CUSTOM = 'custom';

	/**
	 * Image choices, the first being the default.
	 */
	public const IMAGES = array( self::IMAGE_PRODUCT, self::IMAGE_NONE, self::IMAGE_CUSTOM );

	/**
	 * Longest title, in characters.
	 */
	public const TITLE_LENGTH = 120;

	/**
	 * Longest description, in characters.
	 */
	public const DESCRIPTION_LENGTH = 500;

	private const OPTION_NAME = 'scfe_order_bump';

	/**
	 * The bump as read for this request.
	 *
	 * @var array{enabled: bool, product_id: int, title: string, description: string, image: string, image_id: int, created_at: string, modified_at: string}|null
	 */
	private ?array $cached = null;

	/**
	 * The stored bump. A store that never saved one has it switched off.
	 *
	 * @return array{enabled: bool, product_id: int, title: string, description: string, image: string, image_id: int, created_at: string, modified_at: string}
	 */
	public function bump(): array {
		if ( null === $this->cached ) {
			$stored       = get_option( self::OPTION_NAME, array() );
			$this->cached = $this->clean( is_array( $stored ) ? $stored : array() );
		}

		return $this->cached;
	}

	/**
	 * Replace the stored bump with what the merchant submitted. Its dates
	 * stay as stored: a bump saved for the first time is created now, and
	 * the route marks it changed with touch() once it knows what changed.
	 *
	 * @param array<string, mixed> $submitted Submitted bump.
	 */
	public function replace( array $submitted ): bool {
		$stored = $this->bump();

		return $this->store(
			array_merge(
				$this->clean( $submitted ),
				array(
					'created_at'  => $this->saved() ? $stored['created_at'] : BumpDates::now(),
					'modified_at' => $stored['modified_at'],
				)
			)
		);
	}

	/**
	 * Record that the bump changed now.
	 */
	public function touch(): bool {
		return $this->store( array_merge( $this->bump(), array( 'modified_at' => BumpDates::now() ) ) );
	}

	/**
	 * Store a cleaned bump unless it is already the stored one.
	 *
	 * @param array{enabled: bool, product_id: int, title: string, description: string, image: string, image_id: int, created_at: string, modified_at: string} $bump Cleaned bump.
	 */
	private function store( array $bump ): bool {
		if ( $bump === $this->bump() ) {
			return true;
		}

		if ( ! update_option( self::OPTION_NAME, $bump ) ) {
			return false;
		}

		$this->cached = $bump;

		return true;
	}

	/**
	 * Stop offering the bump at checkout, recorded as a change now. A bump
	 * already off, or never saved, is left as it is.
	 */
	public function switch_off(): bool {
		$bump = $this->bump();

		if ( ! $bump['enabled'] ) {
			return true;
		}

		return $this->store(
			array_merge(
				$bump,
				array(
					'enabled'     => false,
					'modified_at' => BumpDates::now(),
				)
			)
		);
	}

	/**
	 * Remove the stored bump, so the store has it switched off and empty as
	 * if it never saved one. A store with nothing stored has nothing to remove.
	 */
	public function delete(): bool {
		if ( ! $this->saved() ) {
			return true;
		}

		if ( ! delete_option( self::OPTION_NAME ) ) {
			return false;
		}

		$this->cached = null;

		return true;
	}

	/**
	 * Whether the store has a saved bump: never saved, or deleted, it has none.
	 */
	public function saved(): bool {
		return false !== get_option( self::OPTION_NAME, false );
	}

	/**
	 * One bump with every value typed and bounded; Pro cleans its bumps
	 * with it too.
	 *
	 * @param array<string, mixed> $raw Stored or submitted bump.
	 * @return array{enabled: bool, product_id: int, title: string, description: string, image: string, image_id: int, created_at: string, modified_at: string}
	 */
	public function clean( array $raw ): array {
		$image    = in_array( $raw['image'] ?? '', self::IMAGES, true ) ? (string) $raw['image'] : self::IMAGE_PRODUCT;
		$image_id = self::IMAGE_CUSTOM === $image ? absint( $raw['image_id'] ?? 0 ) : 0;

		// A custom image that is not an image in the library has nothing to show.
		if ( self::IMAGE_CUSTOM === $image && ! wp_attachment_is_image( $image_id ) ) {
			$image    = self::IMAGE_PRODUCT;
			$image_id = 0;
		}

		return array(
			'enabled'     => ! empty( $raw['enabled'] ),
			'product_id'  => absint( $raw['product_id'] ?? 0 ),
			'title'       => mb_substr( sanitize_text_field( $this->text( $raw['title'] ?? '' ) ), 0, self::TITLE_LENGTH ),
			'description' => mb_substr( sanitize_textarea_field( $this->text( $raw['description'] ?? '' ) ), 0, self::DESCRIPTION_LENGTH ),
			'image'       => $image,
			'image_id'    => $image_id,
			'created_at'  => BumpDates::clean( $raw['created_at'] ?? '' ),
			'modified_at' => BumpDates::clean( $raw['modified_at'] ?? '' ),
		);
	}

	/**
	 * A stored or submitted value as text; anything that is not text is empty.
	 *
	 * @param mixed $value Stored or submitted value.
	 */
	private function text( $value ): string {
		return is_string( $value ) ? $value : '';
	}
}
