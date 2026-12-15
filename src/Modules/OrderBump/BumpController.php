<?php
/**
 * Order bump settings endpoint.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\SettingsLock;
use DesignTich\SimpleCheckoutFieldsEditor\Core\Admin\AdminMenu;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Reads and writes the bump for the Order Bump screen.
 *
 * Besides the stored values the screen is told the chosen product's name and
 * whether it can be offered today, so the merchant learns from the screen,
 * not from a missing offer at checkout, that the product is out of stock.
 * A product another bump offers is refused, since a product is offered by
 * one bump only (owner decision, 2026-12-05).
 *
 * The bump can be deleted only where an add-on lets a store have more than
 * one: Lite alone offers this one bump (owner decision, 2026-12-05).
 */
final class BumpController {

	/**
	 * REST namespace.
	 */
	public const NAMESPACE = 'scfe/v1';

	/**
	 * Route for reading and writing the bump.
	 */
	public const ROUTE = '/order-bump';

	/**
	 * Create the controller.
	 *
	 * @param BumpSettings $settings Stored bump.
	 * @param BumpFormat   $format   A bump as the screen sends and receives it.
	 * @param BumpList     $bumps    The store's bumps, to find a product another offers.
	 * @param BumpArchive  $archive  Deleted bumps, kept for their figures.
	 * @param BumpRecords  $records  Stored figures, moved to the archived bump.
	 */
	public function __construct(
		private BumpSettings $settings,
		private BumpFormat $format,
		private BumpList $bumps,
		private BumpArchive $archive,
		private BumpRecords $records
	) {
	}

	/**
	 * Register the route.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'read' ),
					'permission_callback' => array( $this, 'permitted' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'write' ),
					'permission_callback' => array( $this, 'permitted' ),
					'args'                => $this->args(),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => array( $this, 'permitted' ),
				),
			)
		);
	}

	/**
	 * Allow only users who may manage the store.
	 */
	public function permitted(): bool {
		return current_user_can( AdminMenu::CAPABILITY );
	}

	/**
	 * Return the bump.
	 */
	public function read(): WP_REST_Response {
		return $this->response();
	}

	/**
	 * Store the submitted bump.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function write( WP_REST_Request $request ) {
		$left_out = $this->left_out( $request );

		if ( array() !== $left_out ) {
			return new WP_Error(
				'rest_missing_callback_param',
				/* translators: %s: names of the values left out, separated by commas. */
				sprintf( __( 'The order bump was sent without these values: %s. Reload the page and try again.', 'checkout-lift-for-woocommerce' ), implode( ', ', $left_out ) ),
				array(
					'status' => 400,
					'params' => $left_out,
				)
			);
		}

		$submitted = array();

		foreach ( array_keys( $this->args() ) as $key ) {
			$submitted[ $key ] = $request->get_param( $key );
		}

		if ( $this->offered_elsewhere( absint( $submitted['product_id'] ) ) ) {
			return new WP_Error(
				'scfe_bump_product_taken',
				__( 'Another order bump already offers this product. Choose another product.', 'checkout-lift-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		$problem = $this->extra_problem( $submitted );

		if ( null !== $problem ) {
			return $problem;
		}

		$refusal = ( new SettingsLock() )->refusal( SettingsLock::ORDER_BUMP, $submitted );

		if ( null !== $refusal ) {
			return $refusal;
		}

		$before = BumpFormat::content( $this->current() );

		if ( ! $this->settings->replace( $submitted ) || ! $this->extra_saved( $submitted ) || ! $this->marked_if_changed( $before ) ) {
			return new WP_Error(
				'scfe_save_failed',
				__( 'The order bump could not be saved. Try again.', 'checkout-lift-for-woocommerce' ),
				array( 'status' => 500 )
			);
		}

		// Stored values go back so the screen shows what cleaning kept.
		return $this->response();
	}

	/**
	 * Delete the bump, an add-on's fields included, where an add-on allows it.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete() {
		/**
		 * Filters whether the merchant may delete Lite's bump. Lite alone
		 * offers one bump and keeps it; an add-on that offers more allows it.
		 *
		 * @param bool $deletable False unless an add-on allows it.
		 */
		if ( true !== apply_filters( 'scfe_order_bump_deletable', false ) ) {
			return new WP_Error(
				'scfe_bump_not_deletable',
				__( 'This order bump cannot be deleted. Switch it off to stop offering it.', 'checkout-lift-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}

		// Deleting is saving no bump at all.
		$refusal = ( new SettingsLock() )->refusal( SettingsLock::ORDER_BUMP, array() );

		if ( null !== $refusal ) {
			return $refusal;
		}

		// Off first, then the add-on's fields, then its figures to the archive,
		// then the bump: a step that fails leaves the bump saved and off, so
		// checkout never offers it half removed and deleting it again finishes
		// the job.
		if ( ! $this->settings->switch_off() || ! $this->extra_deleted() || ! $this->archived() || ! $this->settings->delete() || ! $this->archive->finish() ) {
			return new WP_Error(
				'scfe_delete_failed',
				__( 'The order bump could not be deleted. Try again.', 'checkout-lift-for-woocommerce' ),
				array( 'status' => 500 )
			);
		}

		return $this->response();
	}

	/**
	 * Keep the saved bump in the archive and move its figures to the id it
	 * is kept under, so a bump saved later starts its own (owner decision,
	 * 2026-12-06). A bump never saved has nothing to keep.
	 */
	private function archived(): bool {
		if ( ! $this->settings->saved() ) {
			return true;
		}

		$id = $this->archive->begin( $this->settings->bump() );

		return '' !== $id && $this->records->move( BumpSettings::BUMP_ID, $id );
	}

	/**
	 * The bump with what the screen shows beside it, and whether it is saved:
	 * a bump never saved, or deleted, is not in the screen's list.
	 */
	private function response(): WP_REST_Response {
		return new WP_REST_Response( array_merge( $this->current(), array( 'saved' => $this->settings->saved() ) ), 200 );
	}

	/**
	 * The stored bump with what the screen shows beside it.
	 *
	 * @return array<string, mixed>
	 */
	private function current(): array {
		return $this->format->describe( array_merge( array( 'id' => BumpSettings::BUMP_ID ), $this->settings->bump() ) );
	}

	/**
	 * Record the bump as changed now when what it offers or shows differs
	 * from before the save, an add-on's fields included; a save that changed
	 * nothing leaves its date alone.
	 *
	 * @param array<string, mixed> $before The bump's content before the save.
	 */
	private function marked_if_changed( array $before ): bool {
		return BumpFormat::content( $this->current() ) === $before || $this->settings->touch();
	}

	/**
	 * Let an add-on refuse the fields it added to the bump.
	 *
	 * @param array<string, mixed> $submitted Submitted values, the add-on's included.
	 */
	private function extra_problem( array $submitted ): ?WP_Error {
		/**
		 * Filters what is wrong with the fields an add-on added to a bump,
		 * checked before anything is stored. Return a WP_Error to refuse the
		 * save with it; null lets it go on.
		 *
		 * @param WP_Error|null        $problem   Null until an add-on finds one.
		 * @param string               $bump_id   Id of the bump saved.
		 * @param array<string, mixed> $submitted Submitted values.
		 */
		$problem = apply_filters( 'scfe_order_bump_check', null, BumpSettings::BUMP_ID, $submitted );

		return $problem instanceof WP_Error ? $problem : null;
	}

	/**
	 * Whether the fields an add-on added to the bump were stored.
	 *
	 * @param array<string, mixed> $submitted Submitted values.
	 */
	private function extra_saved( array $submitted ): bool {
		/**
		 * Filters whether the fields an add-on added to a bump were stored.
		 * Return false when they could not be; the route then reports the
		 * save as failed.
		 *
		 * @param bool                 $saved     True until an add-on fails.
		 * @param string               $bump_id   Id of the bump saved.
		 * @param array<string, mixed> $submitted Submitted values.
		 */
		return true === apply_filters( 'scfe_order_bump_saved', true, BumpSettings::BUMP_ID, $submitted );
	}

	/**
	 * Whether the fields an add-on added to the bump were removed with it.
	 */
	private function extra_deleted(): bool {
		/**
		 * Filters whether the fields an add-on added to a bump were removed
		 * when the bump was deleted. Return false when they could not be; the
		 * route then reports the delete as failed.
		 *
		 * @param bool   $deleted True until an add-on fails.
		 * @param string $bump_id Id of the bump deleted.
		 */
		return true === apply_filters( 'scfe_order_bump_deleted', true, BumpSettings::BUMP_ID );
	}

	/**
	 * Whether a bump other than this one offers the product.
	 *
	 * @param int $product_id Product chosen.
	 */
	private function offered_elsewhere( int $product_id ): bool {
		foreach ( $this->bumps->all() as $bump ) {
			if ( $product_id > 0 && BumpSettings::BUMP_ID !== $bump['id'] && $bump['product_id'] === $product_id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Describe accepted parameters.
	 *
	 * Every value is required: a write replaces the whole bump, so a request
	 * that left one out would silently reset it. WordPress counts a required
	 * value sent as null as left out, so a value that may be null, such as an
	 * add-on's "no rules", is not marked required; left_out() requires it.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function args(): array {
		return array_map( static fn( array $value ): array => array_merge( $value, array( 'required' => ! self::nullable( $value ) ) ), $this->format->schema() );
	}

	/**
	 * Whether a value's schema allows null.
	 *
	 * @param array<string, mixed> $schema The value's schema.
	 */
	private static function nullable( array $schema ): bool {
		return in_array( 'null', (array) ( $schema['type'] ?? array() ), true );
	}

	/**
	 * The values that may be null and were not sent at all.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return list<string>
	 */
	private function left_out( WP_REST_Request $request ): array {
		$left_out = array();

		foreach ( $this->args() as $key => $arg ) {
			if ( ! $arg['required'] && ! $request->has_param( $key ) ) {
				$left_out[] = (string) $key;
			}
		}

		return $left_out;
	}
}
