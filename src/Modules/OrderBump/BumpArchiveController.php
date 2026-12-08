<?php
/**
 * Archive of deleted order bumps endpoint.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Admin\AdminMenu;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Lists the deleted bumps on the Order Bump screen, and deletes one's
 * figures for good when the merchant asks (owner decision, 2026-12-06).
 * Orders are left as they are.
 */
final class BumpArchiveController {

	/**
	 * Route for the archive.
	 */
	public const ROUTE = '/order-bump/archive';

	/**
	 * Create the controller.
	 *
	 * @param BumpArchive $archive Deleted bumps.
	 * @param BumpRecords $records Stored figures.
	 * @param BumpList    $bumps   The store's bumps: one still offered is not listed.
	 */
	public function __construct(
		private BumpArchive $archive,
		private BumpRecords $records,
		private BumpList $bumps
	) {
	}

	/**
	 * Register the routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			BumpController::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'read' ),
				'permission_callback' => array( $this, 'permitted' ),
			)
		);

		register_rest_route(
			BumpController::NAMESPACE,
			self::ROUTE . '/(?P<id>[a-z0-9]{1,64})',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete' ),
				'permission_callback' => array( $this, 'permitted' ),
				'args'                => array(
					'id' => array(
						'type'     => 'string',
						'pattern'  => '^[a-z0-9]{1,64}$',
						'required' => true,
					),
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
	 * Return the deleted bumps.
	 */
	public function read(): WP_REST_Response {
		return $this->response();
	}

	/**
	 * Delete a deleted bump's figures for good, then forget it.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete( WP_REST_Request $request ) {
		$id = (string) $request->get_param( 'id' );

		if ( ! $this->archive->has( $id ) ) {
			return new WP_Error(
				'scfe_bump_not_archived',
				__( 'This order bump is not in the archive. Reload the page.', 'checkout-lift-for-woocommerce' ),
				array( 'status' => 404 )
			);
		}

		// The figures first: a delete that stops halfway keeps the bump listed
		// so it can be tried again.
		if ( ! $this->records->purge( $id ) || ! $this->archive->remove( $id ) ) {
			return new WP_Error(
				'scfe_archive_delete_failed',
				__( 'The order bump’s figures could not be deleted. Try again.', 'checkout-lift-for-woocommerce' ),
				array( 'status' => 500 )
			);
		}

		return $this->response();
	}

	/**
	 * The deleted bumps with their dates as the site shows dates. A bump
	 * still offered, kept by a save that did not finish, is left out.
	 */
	private function response(): WP_REST_Response {
		$offered = array_column( $this->bumps->all(), 'id' );
		$entries = array();

		foreach ( $this->archive->entries() as $entry ) {
			if ( ! in_array( $entry['id'], $offered, true ) ) {
				$entries[] = array(
					'id'       => $entry['id'],
					'name'     => $entry['name'],
					'archived' => BumpDates::label( $entry['archived_at'] ),
				);
			}
		}

		return new WP_REST_Response( $entries, 200 );
	}
}
