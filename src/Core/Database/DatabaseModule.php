<?php
/**
 * Custom table lifecycle module.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Database;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module;

/**
 * Keeps the custom tables in step with the schema this build expects.
 */
final class DatabaseModule implements Module {

	/**
	 * Create the database module.
	 *
	 * @param Migrator $migrator Schema migrator.
	 */
	public function __construct( private Migrator $migrator ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'database';
	}

	/**
	 * {@inheritDoc}
	 */
	public function dependencies(): array {
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot(): void {
		// An up-to-date store only reads the version option here.
		if ( ! $this->migrator->needs_migration() ) {
			return;
		}

		// On whichever request first loads a newer build, shopper requests
		// included: a store updated without an admin visit would otherwise
		// run checkout against the old tables and fail its writes (owner
		// decision P7, 2026-12-03). Early, so the tables are ready before
		// anything on the request writes to them.
		add_action( 'init', array( $this, 'run_migration' ), 0 );
	}

	/**
	 * Run the migration, discarding its result.
	 *
	 * An action callback must not return a value, while `migrate()` reports
	 * whether it did any work for callers that care.
	 */
	public function run_migration(): void {
		$this->migrator->migrate();
	}
}
