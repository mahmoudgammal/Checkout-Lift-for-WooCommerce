<?php
/**
 * The order bump on the classic checkout.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

/**
 * Draws the bumps this shopper is shown above the Place order button of the
 * classic checkout, each with its fields keyed by the bump's id.
 *
 * The tick box is ticked only when the bump is already in the cart, so the
 * offer is never pre-selected. A variable product adds a list of its
 * variations, which starts on the first one a shopper can buy (owner
 * decision, 2026-12-05). WooCommerce refreshes the order review when a tick
 * box or a list inside an `update_totals_on_change` wrapper changes, so the
 * offer needs no script of its own.
 */
final class ClassicBumpField {

	/**
	 * Name of the tick box: present in the form when the shopper wants the bump.
	 */
	public const FIELD = 'scfe_order_bump';

	/**
	 * Name of the field that says the offer was on the page. Without it a
	 * missing tick box would read as a refusal on a form that never had one.
	 */
	public const SHOWN_FIELD = 'scfe_order_bump_shown';

	/**
	 * Name of the list of variations, on the offer of a variable product.
	 */
	public const VARIATION_FIELD = 'scfe_order_bump_variation';

	/**
	 * Name of the lists of values for attributes the chosen variation leaves
	 * open, under the bump's id and then the attribute's cart key.
	 */
	public const VALUES_FIELD = 'scfe_order_bump_attribute';

	/**
	 * Create the field.
	 *
	 * @param BumpOffers        $offers  Which bumps this shopper is shown.
	 * @param BumpContent       $content What an offer says.
	 * @param ClassicBumpScript $script  The script an offer on the page needs.
	 */
	public function __construct(
		private BumpOffers $offers,
		private BumpContent $content,
		private ClassicBumpScript $script
	) {
	}

	/**
	 * Print each offer this shopper is shown, in the merchant's order.
	 */
	public function render(): void {
		$offers = $this->offers->shown();

		if ( array() !== $offers ) {
			$this->script->enqueue();
		}

		foreach ( $offers as $offer ) {
			$this->render_offer( $offer );
		}
	}

	/**
	 * Print one offer. Its fields are keyed by the bump's id, so the answers
	 * to several offers travel in one form.
	 *
	 * @param BumpOffer $offer The offer.
	 */
	private function render_offer( BumpOffer $offer ): void {
		$id       = $offer->id();
		$selected = $offer->selected();
		$parts    = $this->content->parts( $offer, $selected );
		$input_id = 'scfe-order-bump-' . $id;

		/**
		 * Fires when an order bump is drawn for a shopper.
		 *
		 * @param string $bump_id Bump id.
		 */
		do_action( 'scfe_order_bump_shown', $id );
		?>
		<div class="scfe-order-bump update_totals_on_change">
			<input type="hidden" name="<?php echo esc_attr( self::SHOWN_FIELD . '[' . $id . ']' ); ?>" value="1" />
			<label class="scfe-order-bump__label" for="<?php echo esc_attr( $input_id ); ?>">
				<input type="checkbox" class="scfe-order-bump__input input-checkbox" id="<?php echo esc_attr( $input_id ); ?>" name="<?php echo esc_attr( self::FIELD . '[' . $id . ']' ); ?>" value="1" <?php checked( $offer->accepted() ); ?> />
				<?php if ( '' !== $parts['image'] ) : ?>
					<span class="scfe-order-bump__image"><?php echo wp_kses_post( $parts['image'] ); ?></span>
				<?php endif; ?>
				<span class="scfe-order-bump__text">
					<span class="scfe-order-bump__title"><?php echo esc_html( $parts['title'] ); ?></span>
					<span class="scfe-order-bump__price"><?php echo wp_kses_post( $parts['price'] ); ?></span>
					<?php if ( '' !== $parts['description'] ) : ?>
						<span class="scfe-order-bump__description"><?php echo nl2br( esc_html( $parts['description'] ) ); ?></span>
					<?php endif; ?>
				</span>
			</label>
			<?php if ( array() !== $parts['choices'] ) : ?>
				<select class="scfe-order-bump__choice" name="<?php echo esc_attr( self::VARIATION_FIELD . '[' . $id . ']' ); ?>" aria-label="<?php echo esc_attr( $parts['title'] ); ?>">
					<?php foreach ( $parts['choices'] as $choice ) : ?>
						<option value="<?php echo esc_attr( (string) $choice['id'] ); ?>" <?php selected( $choice['id'], $selected ); ?>><?php echo esc_html( $choice['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php $this->render_open_values( $offer, $parts['choices'], $selected ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Print a list of values for each attribute the selected variation leaves open.
	 *
	 * @param BumpOffer                                                                                                                                             $offer    The offer.
	 * @param list<array{id: int, label: string, price: string, open: list<array{key: string, label: string, options: list<array{value: string, label: string}>}>}> $choices  Offered variations.
	 * @param int                                                                                                                                                   $selected Selected variation.
	 */
	private function render_open_values( BumpOffer $offer, array $choices, int $selected ): void {
		$values = $offer->selected_values();

		foreach ( $choices as $choice ) {
			if ( $choice['id'] !== $selected ) {
				continue;
			}

			foreach ( $choice['open'] as $open ) {
				?>
				<select class="scfe-order-bump__choice" name="<?php echo esc_attr( self::VALUES_FIELD . '[' . $offer->id() . '][' . $open['key'] . ']' ); ?>" aria-label="<?php echo esc_attr( $open['label'] ); ?>">
					<?php foreach ( $open['options'] as $option ) : ?>
						<option value="<?php echo esc_attr( $option['value'] ); ?>" <?php selected( $option['value'], $values[ $open['key'] ] ?? '' ); ?>><?php echo esc_html( $option['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php
			}
		}
	}
}
