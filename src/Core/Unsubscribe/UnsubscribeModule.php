<?php
/**
 * Unsubscribe from recovery emails.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe;

use DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module;

/**
 * Answers unsubscribe links and reports opt-outs in privacy requests.
 *
 * Registered whether or not recovery emails are switched on, so a link in an
 * email that was already sent keeps working.
 */
final class UnsubscribeModule implements Module {

	/**
	 * Create the module.
	 *
	 * @param SuppressionTable   $table   Opt-out storage.
	 * @param UnsubscribePage    $page    Link handler.
	 * @param UnsubscribePrivacy $privacy Privacy exporter and eraser.
	 */
	public function __construct(
		private SuppressionTable $table,
		private UnsubscribePage $page,
		private UnsubscribePrivacy $privacy
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'recovery-unsubscribe';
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
		add_action( 'admin_init', array( $this->table, 'migrate' ) );
		add_action( 'template_redirect', array( $this->page, 'maybe_answer' ), 0 );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this->privacy, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this->privacy, 'register_eraser' ) );
	}
}
