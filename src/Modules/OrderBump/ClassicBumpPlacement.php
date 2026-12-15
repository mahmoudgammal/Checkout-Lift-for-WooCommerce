<?php
/**
 * Where the classic checkout draws the order bump.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * Draws the offers at the one place this request uses.
 *
 * WooCommerce draws some places again on every checkout update, inside the
 * fragments it sends back. The others it draws once, so their offers are
 * sent back as one more fragment, or a ticked offer would show unticked.
 */
final class ClassicBumpPlacement {

	private const WRAPPER = 'scfe-order-bump-place';

	/**
	 * Create the placement.
	 *
	 * @param BumpPlaces       $places Which place is in use.
	 * @param ClassicBumpField $field  The offers.
	 */
	public function __construct(
		private BumpPlaces $places,
		private ClassicBumpField $field
	) {
	}

	/**
	 * Listen at every place; only the one in use draws.
	 */
	public function register_hooks(): void {
		foreach ( BumpPlaces::all() as $place => $where ) {
			add_action(
				$where['classic'],
				function () use ( $place, $where ): void {
					$this->render_at( $place, $where['table_row'] );
				}
			);
		}

		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'with_fragment' ) );
	}

	/**
	 * Draw the offers when this is the place in use.
	 *
	 * @param string $place     Place name.
	 * @param bool   $table_row Whether the action prints inside the order review table.
	 */
	public function render_at( string $place, bool $table_row ): void {
		if ( $this->places->current() !== $place ) {
			return;
		}

		if ( ! BumpPlaces::all()[ $place ]['refreshed'] ) {
			echo $this->wrapped( $place ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The offers are escaped where drawn; the class is a constant and a place name.
			return;
		}

		if ( ! $table_row ) {
			$this->field->render();
			return;
		}

		$offers = $this->offers();

		if ( '' === $offers ) {
			return;
		}

		// Inside the review table a row is the only valid parent. The offers are already escaped.
		echo '<tr class="scfe-order-bump-row"><td colspan="2">' . $offers . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Add the offers of a place WooCommerce does not draw again to the
	 * checkout update's fragments.
	 *
	 * @param mixed $fragments Fragments by selector.
	 * @return mixed
	 */
	public function with_fragment( $fragments ) {
		$place = $this->places->current();

		if ( ! is_array( $fragments ) || BumpPlaces::all()[ $place ]['refreshed'] ) {
			return $fragments;
		}

		$fragments[ '.' . self::WRAPPER . '--' . $place ] = $this->wrapped( $place );

		return $fragments;
	}

	/**
	 * The offers in an element the update can replace, kept even when empty
	 * so offers that appear later have a place to go.
	 *
	 * @param string $place Place name.
	 */
	private function wrapped( string $place ): string {
		return '<div class="' . esc_attr( self::WRAPPER . ' ' . self::WRAPPER . '--' . $place ) . '">' . $this->offers() . '</div>';
	}

	/**
	 * The offers as drawn.
	 */
	private function offers(): string {
		ob_start();
		$this->field->render();

		return (string) ob_get_clean();
	}
}
