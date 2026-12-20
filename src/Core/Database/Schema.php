<?php
/**
 * Custom table definitions.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core\Database;

/**
 * Builds the CREATE TABLE statements handed to dbDelta.
 *
 * Statement formatting follows dbDelta's parser, which is stricter than SQL:
 * one field per line, two spaces after PRIMARY KEY, and KEY definitions on
 * their own lines. Reformatting these carelessly makes dbDelta re-run ALTER
 * statements on every request.
 */
final class Schema {

	/**
	 * Create the schema builder.
	 *
	 * @param TableNames $tables Table name resolver.
	 */
	public function __construct( private TableNames $tables ) {
	}

	/**
	 * Return every CREATE TABLE statement for the current version.
	 *
	 * @return list<string>
	 */
	public function statements(): array {
		return array( $this->carts(), $this->messages(), $this->attempts(), $this->events(), $this->bump_orders(), $this->rescues(), $this->rescue_messages(), $this->cod_orders() );
	}

	/**
	 * Checkouts that were started, whether or not they completed.
	 *
	 * Personal data is deliberately minimal: only what a recovery message
	 * needs. `expires_at` is written on every row so retention is enforceable
	 * without reconstructing it later, and consent is recorded alongside the
	 * contact details it applies to rather than in a separate store.
	 */
	private function carts(): string {
		$table = $this->tables->name( TableNames::CARTS );

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token_hash char(64) NOT NULL,
			session_key varchar(64) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			email varchar(191) NOT NULL DEFAULT '',
			phone varchar(32) NOT NULL DEFAULT '',
			first_name varchar(191) NOT NULL DEFAULT '',
			last_name varchar(191) NOT NULL DEFAULT '',
			country char(2) NOT NULL DEFAULT '',
			currency char(3) NOT NULL DEFAULT '',
			total decimal(19,4) NOT NULL DEFAULT 0.0000,
			item_count smallint(5) unsigned NOT NULL DEFAULT 0,
			items longtext NULL,
			status varchar(20) NOT NULL DEFAULT 'open',
			checkout_step varchar(32) NOT NULL DEFAULT '',
			payment_method varchar(64) NOT NULL DEFAULT '',
			shipping_method varchar(64) NOT NULL DEFAULT '',
			recovered_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			recovered_total decimal(19,4) NOT NULL DEFAULT 0.0000,
			consent tinyint(1) NOT NULL DEFAULT 0,
			consent_source varchar(32) NOT NULL DEFAULT '',
			consent_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			expires_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY status_updated (status,updated_at),
			KEY expires_at (expires_at),
			KEY session_key (session_key),
			KEY email (email)
		) {$this->charset_collate()};";
	}

	/**
	 * Recovery messages, queued and sent.
	 *
	 * Kept separate from carts so a cart can carry a whole workflow, and so a
	 * delivery retry never rewrites the cart row.
	 */
	private function messages(): string {
		$table = $this->tables->name( TableNames::MESSAGES );

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			cart_id bigint(20) unsigned NOT NULL,
			channel varchar(20) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			scheduled_at datetime NOT NULL,
			sent_at datetime NULL,
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			last_error varchar(191) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY cart_channel (cart_id,channel),
			KEY status_scheduled (status,scheduled_at)
		) {$this->charset_collate()};";
	}

	/**
	 * Privacy-minimized checkout attempt lifecycle.
	 *
	 * `device` and `country` are groups, not identifiers: phone or computer,
	 * and a country code. Both are empty on attempts stored before schema 5,
	 * and `country` is empty when the store cannot tell.
	 */
	private function attempts(): string {
		$table = $this->tables->name( TableNames::ATTEMPTS );

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token_hash char(64) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'open',
			runtime varchar(16) NOT NULL DEFAULT 'classic',
			device varchar(8) NOT NULL DEFAULT '',
			country char(2) NOT NULL DEFAULT '',
			currency char(3) NOT NULL DEFAULT '',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_total decimal(19,4) NOT NULL DEFAULT 0.0000,
			first_seen_at datetime NOT NULL,
			last_seen_at datetime NOT NULL,
			abandoned_at datetime NULL,
			placed_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash),
			KEY order_id (order_id),
			KEY status_last_seen (status,last_seen_at),
			KEY currency_first_seen (currency,first_seen_at)
		) {$this->charset_collate()};";
	}

	/**
	 * Return the checkout events table.
	 *
	 * One row per friction event of an attempt. It holds what happened and to
	 * which field or method, never what the shopper typed; the attempt row
	 * holds the timing, outcome and order.
	 *
	 * attempt_event lets the friction reports answer "which events did this
	 * attempt have, when, on which field" from the index alone. Without it,
	 * 34,000 attempts in a 30-day period meant about 100,000 row reads and
	 * reports of 20 to 90 seconds (HANDOFF 2026-12-14, E-WP6). attempt_id
	 * stays so a new install matches an upgraded one, since dbDelta never
	 * drops a key.
	 */
	private function events(): string {
		$table = $this->tables->name( TableNames::EVENTS );

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			attempt_id bigint(20) unsigned NOT NULL,
			event varchar(24) NOT NULL,
			subject varchar(64) NOT NULL DEFAULT '',
			reason varchar(16) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY attempt_id (attempt_id),
			KEY attempt_event (attempt_id,event,created_at,subject,reason),
			KEY event_created (event,created_at)
		) {$this->charset_collate()};";
	}

	/**
	 * Return the bump orders table.
	 *
	 * One row per order and bump: what the bump brought in and what was
	 * refunded of it. No personal data; the row is tied to its checkout
	 * attempt and goes with it.
	 */
	private function bump_orders(): string {
		$table = $this->tables->name( TableNames::BUMP_ORDERS );

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL,
			bump_id varchar(64) NOT NULL,
			attempt_id bigint(20) unsigned NOT NULL,
			currency char(3) NOT NULL DEFAULT '',
			amount decimal(19,4) NOT NULL DEFAULT 0.0000,
			refunded_amount decimal(19,4) NOT NULL DEFAULT 0.0000,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY order_bump (order_id,bump_id),
			KEY attempt_id (attempt_id),
			KEY currency_created (currency,created_at)
		) {$this->charset_collate()};";
	}

	/**
	 * Return the failed-payment rescue table definition.
	 *
	 * One row per failed order. It holds no name, address, email or item: the
	 * email is read from the order when a reminder is sent, and only a keyed
	 * hash of it is kept, for erasure and for spotting a later paid order.
	 */
	private function rescues(): string {
		$table = $this->tables->name( TableNames::RESCUES );

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL,
			email_hash char(64) NOT NULL,
			currency char(3) NOT NULL DEFAULT '',
			order_total decimal(19,4) NOT NULL DEFAULT 0.0000,
			payment_method varchar(64) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'active',
			stop_reason varchar(32) NOT NULL DEFAULT '',
			failed_at datetime NOT NULL,
			expires_at datetime NOT NULL,
			clicked_at datetime NULL,
			paid_at datetime NULL,
			paid_via_link tinyint(1) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY order_id (order_id),
			KEY status_expires (status,expires_at),
			KEY email_status (email_hash,status),
			KEY currency_failed (currency,failed_at)
		) {$this->charset_collate()};";
	}

	/**
	 * Return the payment reminder table definition.
	 */
	private function rescue_messages(): string {
		$table = $this->tables->name( TableNames::RESCUE_MESSAGES );

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			rescue_id bigint(20) unsigned NOT NULL,
			step tinyint(3) unsigned NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			token_hash char(64) NULL,
			scheduled_at datetime NOT NULL,
			sent_at datetime NULL,
			clicked_at datetime NULL,
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			last_error varchar(191) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY rescue_step (rescue_id,step),
			UNIQUE KEY token_hash (token_hash),
			KEY status_scheduled (status,scheduled_at)
		) {$this->charset_collate()};";
	}

	/**
	 * Return the cash on delivery confirmation table definition.
	 *
	 * One row per cash on delivery order that asked the customer to confirm.
	 * Like payment rescues it holds keyed hashes, not the email or phone.
	 */
	private function cod_orders(): string {
		$table = $this->tables->name( TableNames::COD_ORDERS );

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL,
			email_hash char(64) NOT NULL,
			phone_hash char(64) NOT NULL DEFAULT '',
			currency char(3) NOT NULL DEFAULT '',
			order_total decimal(19,4) NOT NULL DEFAULT 0.0000,
			token_hash char(64) NULL,
			channel varchar(10) NOT NULL DEFAULT '',
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			lease_until datetime NULL,
			sent_at datetime NULL,
			due_at datetime NOT NULL,
			flagged_at datetime NULL,
			answer varchar(10) NOT NULL DEFAULT '',
			answered_at datetime NULL,
			outcome varchar(10) NOT NULL DEFAULT '',
			cancel_source varchar(10) NOT NULL DEFAULT '',
			outcome_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY order_id (order_id),
			UNIQUE KEY token_hash (token_hash),
			KEY answer_due (answer,outcome,due_at),
			KEY email_outcome (email_hash,outcome),
			KEY phone_outcome (phone_hash,outcome),
			KEY currency_created (currency,created_at)
		) {$this->charset_collate()};";
	}

	/**
	 * Return the site's charset and collation clause.
	 */
	private function charset_collate(): string {
		global $wpdb;

		return $wpdb->get_charset_collate();
	}
}
