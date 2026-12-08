<?php
/**
 * Deleted order bumps, kept for their figures.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * Remembers each deleted bump's name, so its figures stay in analytics under
 * it until the merchant deletes them for good (owner decision, 2026-12-06).
 * A deleted bump cannot be restored: only its id, name and date are kept.
 *
 * Lite's bump always has the id `main`, so its figures are moved to an id of
 * their own when it is deleted. That id is chosen once and remembered until
 * the move is finished, so a delete tried again moves to the same one.
 */
final class BumpArchive {

	private const OPTION_NAME = 'scfe_order_bump_archive';

	/**
	 * The deleted bumps, newest first.
	 *
	 * @return list<array{id: string, name: string, archived_at: string}>
	 */
	public function entries(): array {
		return $this->stored()['entries'];
	}

	/**
	 * Name of each deleted bump, by id.
	 *
	 * @return array<string, string>
	 */
	public function names(): array {
		return array_column( $this->entries(), 'name', 'id' );
	}

	/**
	 * Whether this id is a deleted bump's.
	 *
	 * @param string $id Bump id.
	 */
	public function has( string $id ): bool {
		return isset( $this->names()[ $id ] );
	}

	/**
	 * Keep a deleted bump under its own id. A bump kept already has its
	 * name and date brought up to date.
	 *
	 * @param string               $id   Bump id.
	 * @param array<string, mixed> $bump The bump as it was stored.
	 */
	public function add( string $id, array $bump ): bool {
		$stored            = $this->stored();
		$stored['entries'] = array_merge(
			array(
				array(
					'id'          => $id,
					'name'        => self::name_of( $bump ),
					'archived_at' => BumpDates::now(),
				),
			),
			array_values( array_filter( $stored['entries'], static fn( array $entry ): bool => $entry['id'] !== $id ) )
		);

		return $this->store( $stored );
	}

	/**
	 * Keep Lite's bump under a new id, the one a delete tried before chose
	 * if it did not finish.
	 *
	 * @param array<string, mixed> $bump Lite's bump as it is stored.
	 * @return string The id its figures move to, or '' when it could not be kept.
	 */
	public function begin( array $bump ): string {
		$stored = $this->stored();
		$id     = '' !== $stored['moving'] ? $stored['moving'] : 'a' . bin2hex( random_bytes( 5 ) );

		if ( '' === $stored['moving'] ) {
			$stored['moving'] = $id;

			if ( ! $this->store( $stored ) ) {
				return '';
			}
		}

		return $this->add( $id, $bump ) ? $id : '';
	}

	/**
	 * Forget the id chosen for Lite's bump once its delete is finished, so
	 * the next one is kept apart.
	 */
	public function finish(): bool {
		$stored = $this->stored();

		if ( '' === $stored['moving'] ) {
			return true;
		}

		$stored['moving'] = '';

		return $this->store( $stored );
	}

	/**
	 * Forget a deleted bump.
	 *
	 * @param string $id Bump id.
	 */
	public function remove( string $id ): bool {
		$stored            = $this->stored();
		$stored['entries'] = array_values( array_filter( $stored['entries'], static fn( array $entry ): bool => $entry['id'] !== $id ) );

		return $this->store( $stored );
	}

	/**
	 * The name the merchant knows a bump by: its title, else its product's
	 * name, else none.
	 *
	 * @param array<string, mixed> $bump A stored bump.
	 */
	private static function name_of( array $bump ): string {
		$title = is_string( $bump['title'] ?? null ) ? $bump['title'] : '';

		if ( '' !== $title ) {
			return $title;
		}

		$product = absint( $bump['product_id'] ?? 0 ) > 0 ? wc_get_product( absint( $bump['product_id'] ) ) : null;

		return $product instanceof \WC_Product ? $product->get_name() : '';
	}

	/**
	 * The stored archive, cleaned.
	 *
	 * @return array{entries: list<array{id: string, name: string, archived_at: string}>, moving: string}
	 */
	private function stored(): array {
		$stored  = get_option( self::OPTION_NAME, array() );
		$stored  = is_array( $stored ) ? $stored : array();
		$entries = array();

		foreach ( is_array( $stored['entries'] ?? null ) ? $stored['entries'] : array() as $entry ) {
			$id = is_array( $entry ) && is_string( $entry['id'] ?? null ) ? sanitize_key( $entry['id'] ) : '';

			if ( '' !== $id ) {
				$entries[] = array(
					'id'          => $id,
					'name'        => is_string( $entry['name'] ?? null ) ? sanitize_text_field( $entry['name'] ) : '',
					'archived_at' => BumpDates::clean( $entry['archived_at'] ?? '' ),
				);
			}
		}

		return array(
			'entries' => $entries,
			'moving'  => is_string( $stored['moving'] ?? null ) ? sanitize_key( $stored['moving'] ) : '',
		);
	}

	/**
	 * Store the archive; one unchanged is already stored. It is read on the
	 * Order Bump screen and in analytics only, so it is not autoloaded.
	 *
	 * @param array{entries: list<array{id: string, name: string, archived_at: string}>, moving: string} $archive Archive.
	 */
	private function store( array $archive ): bool {
		if ( $archive === $this->stored() ) {
			return true;
		}

		return update_option( self::OPTION_NAME, $archive, false );
	}
}
