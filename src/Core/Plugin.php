<?php
/**
 * Main plugin orchestrator.
 *
 * @package SimpleCheckoutFieldsEditor
 */

declare( strict_types=1 );

namespace DesignTich\SimpleCheckoutFieldsEditor\Core;

/**
 * Composes and boots the plugin modules.
 */
final class Plugin {

	/**
	 * Instance of this class.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Return an instance of this class.
	 *
	 * @return self A single instance of this class.
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->includes();
		$this->boot_modules();
		$this->init_hooks();
	}

	/**
	 * Register the modules that have completed direct cutover.
	 *
	 * @throws \UnexpectedValueException When an extension supplies an invalid provider list.
	 */
	private function boot_modules() {
		$registry        = new \DesignTich\SimpleCheckoutFieldsEditor\Core\ModuleRegistry();
		$checkout_fields = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository();
		$module_settings = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\ModuleSettings();

		$this->register_module_providers(
			$registry,
			array(
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Providers\BuiltInModuleProvider(
					$this->built_in_modules( $checkout_fields )
				),
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Providers\OptionalModuleProvider(
					$module_settings,
					$this->optional_module_groups( $checkout_fields )
				),
			)
		);
		$registry->boot();
	}

	/**
	 * Register built-in and extension module providers.
	 *
	 * @param ModuleRegistry $registry  Module registry.
	 * @param array          $providers Initial providers.
	 * @phpstan-param list<\DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\ModuleProvider> $providers
	 * @throws \UnexpectedValueException When an extension supplies an invalid provider list.
	 */
	private function register_module_providers( ModuleRegistry $registry, array $providers ): void {

		/**
		 * Filter the providers that supply plugin modules.
		 *
		 * Add-on plugins register their provider here after their classes are loaded.
		 *
		 * @since 1.0.3
		 *
		 * @param list<\DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\ModuleProvider> $providers Module providers.
		 */
		$providers = apply_filters( 'scfe_module_providers', $providers );

		if ( ! is_array( $providers ) ) {
			throw new \UnexpectedValueException( 'The scfe_module_providers filter must return an array.' );
		}

		foreach ( $providers as $provider ) {
			if ( ! $provider instanceof \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\ModuleProvider ) {
				throw new \UnexpectedValueException( 'The scfe_module_providers filter must contain ModuleProvider instances.' );
			}

			$registry->register_provider( $provider );
		}
	}

	/**
	 * Compose modules that define the base plugin runtime.
	 *
	 * @param \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository $checkout_fields Checkout field settings.
	 * @return list<\DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module>
	 */
	private function built_in_modules( $checkout_fields ): array {
		$modules = array(
			$this->database_module(),
			$this->privacy_module(),
			$this->fields_admin_module( $checkout_fields ),
			$this->core_assets_module(),
			$this->checkout_fields_module( $checkout_fields ),
			$this->custom_order_fields_module( $checkout_fields ),
			$this->checkout_fields_admin_module( $checkout_fields ),
			$this->settings_module(),
			$this->order_bump_records_module(),
			$this->payment_rescue_module(),
			$this->cod_guard_module(),
		);

		// Pro releases before 1.4.3 answer unsubscribe links themselves; one handler is enough.
		if ( ! class_exists( 'DesignTich\\SimpleCheckoutFieldsEditorPro\\Modules\\RecoveryAutomation\\Unsubscribe\\UnsubscribeModule' ) ) {
			$modules[] = $this->unsubscribe_module();
		}

		return $modules;
	}

	/**
	 * Compose the unsubscribe link answer and its privacy handling.
	 *
	 * Links in emails already sent must keep working whichever modules are on.
	 *
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function unsubscribe_module() {
		$key   = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\SuppressionKey();
		$table = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\SuppressionTable();

		return new \DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\UnsubscribeModule(
			$table,
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\UnsubscribePage(
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\UnsubscribeRequest( new \DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\UnsubscribeLink( $key ), $table )
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\UnsubscribePrivacy( $key, $table )
		);
	}

	/**
	 * Compose failed payment reminders.
	 *
	 * Built in rather than optional, because its stop, link and privacy hooks
	 * must keep stored rescues correct whatever the merchant switches off;
	 * starting and sending check the switches themselves.
	 *
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function payment_rescue_module() {
		$tables       = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames();
		$key          = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\SuppressionKey();
		$privacy      = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings();
		$rescues      = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueRepository( $tables );
		$settings     = $this->rescue_settings();
		$items        = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueItems();
		$unsubscribes = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\UnsubscribeList(
			$key,
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\SuppressionTable(),
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Unsubscribe\UnsubscribeLink( $key )
		);
		$eligibility  = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueEligibility(
			$unsubscribes,
			$items,
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\RecordingPolicy( $privacy )
		);
		$link         = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueLink( $rescues, new \DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\ResumeToken(), $items );
		$notes        = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueNotes();
		$outcome      = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueOutcome( $rescues, $notes, $key );
		$mailer       = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueMailer(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueEmail(
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Email\BrandedEmailTemplate( new \DesignTich\SimpleCheckoutFieldsEditor\Core\Email\EmailBrand() )
			),
			$link,
			$unsubscribes
		);

		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\PaymentRescueModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueStarter( $rescues, $eligibility, $settings, $key ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueWorker( $rescues, $eligibility, $mailer, $link, $outcome, $notes, $settings ),
			$link,
			$outcome,
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueOrderScreen( $rescues, $outcome ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescuePrivacy( $rescues, $key, $privacy ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueStatsController( $rescues, $settings ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueNotice( $settings )
		);
	}

	/**
	 * Compose cash on delivery confirmation.
	 *
	 * Built in for the same reason as payment reminders: links already sent,
	 * outcomes and privacy must keep working while the switch is off.
	 *
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function cod_guard_module() {
		$tables   = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames();
		$orders   = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodRepository( $tables );
		$settings = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodSettings();
		$identity = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodIdentity();
		$tokens   = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\ResumeToken();
		$link     = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodLink( $orders, $tokens, new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodLinkLimit() );
		$mailer   = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodMailer(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodEmail(
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Email\BrandedEmailTemplate( new \DesignTich\SimpleCheckoutFieldsEditor\Core\Email\EmailBrand() )
			)
		);

		$worker = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodWorker( $orders, $settings, $mailer, $link, $tokens );
		$resend = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodResend( $orders, $worker );

		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodGuardModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodStarter( $orders, $settings, $identity ),
			$worker,
			$link,
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodOutcome( $orders, $settings ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\ReturnedStatus( $settings ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodOrderScreen( $orders, $resend ),
			$resend,
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodReviewList( $orders, $settings ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodController( $settings, $orders ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CodGuard\CodPrivacy( $orders, $identity, new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings(), $settings )
		);
	}

	/**
	 * The merchant's payment reminder settings.
	 */
	private function rescue_settings(): \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueSettings {
		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\PaymentRescue\RescueSettings( new \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\ModuleSettings() );
	}

	/**
	 * Compose independently packageable module groups without constructing them.
	 *
	 * @param \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository $checkout_fields Checkout field settings.
	 * @return list<\DesignTich\SimpleCheckoutFieldsEditor\Core\Providers\OptionalModuleGroup>
	 * @throws \UnexpectedValueException When an extension supplies invalid groups.
	 */
	private function optional_module_groups( $checkout_fields ): array {
		$groups = array(
			$this->optional_capability_group( 'recovery.tracking', 'recovery', fn() => $this->cart_tracking_module() ),
			$this->optional_capability_group( 'recovery.dashboard', 'recovery', fn() => $this->recovery_dashboard_module() ),
			$this->optional_capability_group( 'recovery.settings', 'recovery', fn() => $this->recovery_settings_module() ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Providers\OptionalModuleGroup(
				'revenue.analytics',
				'recovery',
				array( fn() => $this->revenue_analytics_module( $checkout_fields ), fn() => $this->checkout_friction_module( $checkout_fields ) )
			),
			$this->optional_capability_group( 'conditions.fields', 'conditions', fn() => $this->field_conditions_module( $checkout_fields ) ),
			$this->optional_module_group( 'phone', fn() => $this->phone_module( $checkout_fields ) ),
			$this->optional_module_group( 'multilingual', fn() => $this->multilingual_module() ),
			$this->optional_module_group( 'bumps', fn() => $this->order_bump_module() ),
		);

		/**
		 * Filter optional module groups before their lazy factories are evaluated.
		 *
		 * Add-ons use this to retain deterministic registration order while owning
		 * their module source and composition.
		 *
		 * @since 1.0.0
		 *
		 * @param list<\DesignTich\SimpleCheckoutFieldsEditor\Core\Providers\OptionalModuleGroup> $groups          Optional groups.
		 * @param \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository $checkout_fields Checkout field settings.
		 */
		$groups = apply_filters( 'scfe_optional_module_groups', $groups, $checkout_fields );

		if ( ! is_array( $groups ) ) {
			throw new \UnexpectedValueException( 'The scfe_optional_module_groups filter must return an array.' );
		}

		foreach ( $groups as $group ) {
			if ( ! $group instanceof \DesignTich\SimpleCheckoutFieldsEditor\Core\Providers\OptionalModuleGroup ) {
				throw new \UnexpectedValueException( 'The scfe_optional_module_groups filter must contain OptionalModuleGroup instances.' );
			}
		}

		return array_values( $groups );
	}

	/**
	 * Compose one capability behind an existing merchant setting.
	 *
	 * @param string   $capability Build capability identifier.
	 * @param string   $setting    Existing merchant setting identifier.
	 * @param callable $factory    Lazy module factory.
	 * @phpstan-param callable(): \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module $factory
	 */
	private function optional_capability_group( string $capability, string $setting, callable $factory ): \DesignTich\SimpleCheckoutFieldsEditor\Core\Providers\OptionalModuleGroup {
		return new \DesignTich\SimpleCheckoutFieldsEditor\Core\Providers\OptionalModuleGroup(
			$capability,
			$setting,
			array( $factory )
		);
	}

	/**
	 * Compose a module group whose build and merchant identifiers are identical.
	 *
	 * @param string   $identifier Module identifier.
	 * @param callable $factory    Lazy module factory.
	 * @phpstan-param callable(): \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module $factory
	 */
	private function optional_module_group( string $identifier, callable $factory ): \DesignTich\SimpleCheckoutFieldsEditor\Core\Providers\OptionalModuleGroup {
		return new \DesignTich\SimpleCheckoutFieldsEditor\Core\Providers\OptionalModuleGroup(
			$identifier,
			$identifier,
			array( $factory )
		);
	}

	/**
	 * Compose the settings screen.
	 *
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function settings_module() {
		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Settings\SettingsModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Settings\SettingsPage(),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Settings\ModulesController(
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\ModuleSettings(),
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\ModuleShutdown()
			)
		);
	}

	/**
	 * Compose custom table installation and upgrades.
	 *
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function database_module() {
		return new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\DatabaseModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\Migrator(
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\Schema(
					new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames()
				),
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames()
			)
		);
	}

	/**
	 * Compose retention, export, and erasure of stored checkout activity.
	 *
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function privacy_module() {
		$tables   = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames();
		$carts    = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\CartRepository(
			$tables,
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\CartColumns(),
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings()
		);
		$messages = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\MessageRepository( $tables );

		return new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacyModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\RetentionSweep( $carts, $messages ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PersonalDataExporter( $carts ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PersonalDataEraser( $carts, $messages )
		);
	}

	/**
	 * Compose the public checkout-activity capture endpoint.
	 *
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function cart_tracking_module() {
		$tables  = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames();
		$privacy = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings();
		$consent = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\ConsentPolicy( $privacy );
		$blocks  = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks();

		$carts  = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\CartRepository(
			$tables,
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\CartColumns(),
			$privacy
		);
		$tokens = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\ResumeToken();

		$capture = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\CartCapture(
			$carts,
			$consent,
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\CapturedCheckout(),
			$tokens
		);

		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CartTracking\CartTrackingModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CartTracking\CaptureController(
				$capture,
				$consent,
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CartTracking\CaptureRateLimiter(),
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\ConsentWithdrawal(
					$carts,
					new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\MessageRepository( $tables )
				)
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CartTracking\ConsentField( $consent, $privacy, $blocks ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CartTracking\TrackingAssets(
				$consent,
				$privacy,
				$blocks,
				$this->plugin_url(),
				$this->version()
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CartTracking\CheckoutCompletion( $carts ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CartTracking\AbandonmentSchedule(),
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\AbandonmentMarker(
				$carts,
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\RecoverySettings()
			)
		);
	}

	/**
	 * Compose the recovery dashboard screen and its endpoint.
	 *
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function recovery_dashboard_module() {
		$tables = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames();

		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RecoveryDashboard\RecoveryDashboardModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RecoveryDashboard\DashboardPage(),
			$this->dashboard_assets(),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RecoveryDashboard\StatsController(
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\RecoveryStats( $tables ),
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings()
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RecoveryDashboard\PastTestsController(),
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Admin\AdminMenu()
		);
	}

	/**
	 * Compose the recovery settings endpoint and validate its add-on fields.
	 *
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 * @throws \UnexpectedValueException When an add-on supplies an invalid extension.
	 */
	private function recovery_settings_module() {
		/**
		 * Filter the optional fields attached to the recovery settings endpoint.
		 *
		 * @since 1.0.3
		 *
		 * @param \DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\RecoverySettingsExtension|null $extension Settings extension.
		 */
		$extension = apply_filters( 'scfe_recovery_settings_extension', null );

		if ( null !== $extension && ! $extension instanceof \DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\RecoverySettingsExtension ) {
			throw new \UnexpectedValueException( 'The scfe_recovery_settings_extension filter must return a RecoverySettingsExtension or null.' );
		}

		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RecoveryDashboard\RecoverySettingsModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RecoveryDashboard\SettingsController(
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings(),
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\RecoverySettings(),
				$extension,
				$this->recovery_settings_sections()
			)
		);
	}

	/**
	 * Feature sections saved on the Checkout Recovery tab.
	 *
	 * @return list<\DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\RecoverySettingsExtension>
	 * @throws \UnexpectedValueException When an add-on supplies an invalid section.
	 */
	private function recovery_settings_sections(): array {
		/**
		 * Filter the feature sections saved with the recovery settings.
		 *
		 * Each section reads, describes and saves its own keys. Unlike the
		 * single `scfe_recovery_settings_extension`, any number may be added.
		 *
		 * @since 1.4.3
		 *
		 * @param list<\DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\RecoverySettingsExtension> $sections Sections.
		 */
		$sections = apply_filters( 'scfe_recovery_settings_sections', array( $this->rescue_settings() ) );

		if ( ! is_array( $sections ) ) {
			throw new \UnexpectedValueException( 'The scfe_recovery_settings_sections filter must return an array.' );
		}

		foreach ( $sections as $section ) {
			if ( ! $section instanceof \DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\RecoverySettingsExtension ) {
				throw new \UnexpectedValueException( 'The scfe_recovery_settings_sections filter must contain RecoverySettingsExtension instances.' );
			}
		}

		return array_values( $sections );
	}

	/**
	 * Compose checkout friction capture for the analytics attempts.
	 *
	 * @param \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository $checkout_fields Checkout field settings.
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function checkout_friction_module( $checkout_fields ) {
		$tables   = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames();
		$policy   = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\RecordingPolicy(
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings()
		);
		$recorder = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\CheckoutEventRecorder(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\CheckoutEventRepository( $tables ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\AttemptRepository( $tables ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\AttemptSession(),
			$policy
		);
		$subjects = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\CheckoutEventSubjects(
			$checkout_fields,
			$this->blocks_custom_fields( $checkout_fields )
		);

		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\CheckoutFrictionModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\ClassicFrictionCapture( $recorder, $subjects ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\BlockFrictionCapture( $recorder ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\CheckoutEventsController(
				$recorder,
				$subjects,
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CartTracking\CaptureRateLimiter( 'events' )
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\FrictionAssets(
				$policy,
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks(),
				$this->plugin_url(),
				$this->version()
			)
		);
	}

	/**
	 * Compose privacy-minimized checkout revenue analytics.
	 *
	 * @param \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository $checkout_fields Checkout field settings, for friction field names.
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function revenue_analytics_module( $checkout_fields ) {
		$tables   = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames();
		$attempts = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\AttemptRepository( $tables );
		$events   = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\CheckoutEventRepository( $tables );
		$session  = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\AttemptSession();
		$tracker  = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\AttemptTracker(
			$attempts,
			$events,
			$session,
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\PlacedOrderFacts(),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\RecordingPolicy(
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings()
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\AttemptOrigin(
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks()
			)
		);
		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\RevenueAnalyticsModule(
			$tracker,
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\AbandonmentClassifier(
				$attempts,
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Recovery\RecoverySettings()
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\RevenueController(
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\RevenueQuery( $tables ),
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings(),
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\FrictionReport(
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\FrictionQuery( $tables ),
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\FrictionLabels( $checkout_fields )
				),
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpFigures(
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpFiguresQuery( $tables ),
					new \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\ModuleSettings()
				)
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\RevenuePage(),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\RevenueAssets(
				$this->plugin_dir(),
				$this->plugin_url(),
				$this->version()
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\RevenueRetention(
				$attempts,
				$events,
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings()
			)
		);
	}

	/**
	 * Compose the loader for the built React bundle.
	 *
	 * One bundle serves every React screen, so one loader lists them all.
	 *
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Modules\RecoveryDashboard\DashboardAssets
	 */
	private function dashboard_assets() {
		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RecoveryDashboard\DashboardAssets(
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks(),
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\ModuleSettings(),
			$this->plugin_dir(),
			$this->plugin_url(),
			$this->version(),
			array(
				\DesignTich\SimpleCheckoutFieldsEditor\Modules\RecoveryDashboard\DashboardPage::SLUG,
				\DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldsAdmin\FieldsPage::SLUG,
				\DesignTich\SimpleCheckoutFieldsEditor\Modules\Settings\SettingsPage::SLUG,
			)
		);
	}

	/**
	 * Compose the replacement field editor.
	 *
	 * @param \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository $checkout_fields Checkout field settings.
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function fields_admin_module( $checkout_fields ) {
		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldsAdmin\FieldsAdminModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldsAdmin\FieldsPage(),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldsAdmin\FieldsController(
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Admin\AdminCheckoutFields(
					$checkout_fields,
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Admin\DefaultCheckoutFields()
				),
				$checkout_fields,
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFieldsAdmin\FieldSettingsSanitizer(),
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldsAdmin\FieldsPayload(
					new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\BlockFieldWidths(
						new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks()
					)
				)
			),
			$this->dashboard_assets(),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldsAdmin\AdvancedController(
				$checkout_fields,
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFieldsAdmin\FieldSettingsSanitizer()
			)
		);
	}

	/**
	 * Compose the Order Bump screen, its endpoint and the offer on both
	 * checkouts.
	 *
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function order_bump_module() {
		$settings = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpSettings();
		$products = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpProduct();
		$blocks   = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks();
		$cart     = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpCart();
		$bumps    = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpList( $settings );
		$offers   = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpOffers( $bumps, $products, $cart );
		$price    = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpPrice();
		$content  = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpContent( $products, $price );
		$styles   = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpStyles( $offers, $this->plugin_url(), $this->version() );
		$archive  = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpArchive();
		$records  = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpRecords( new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames() );
		$spoken   = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpAnnouncement();
		$places   = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpPlaces();

		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\OrderBumpModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpPage(),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RecoveryDashboard\DashboardAssets(
				$blocks,
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\ModuleSettings(),
				$this->plugin_dir(),
				$this->plugin_url(),
				$this->version(),
				array( \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpPage::SLUG )
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpController( $settings, new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpFormat( $products ), $bumps, $archive, $records ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpArchiveController( $archive, $records, $bumps ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\ClassicBumpPlacement(
				$places,
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\ClassicBumpField(
					$offers,
					$content,
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\ClassicBumpScript( $spoken, $this->plugin_url(), $this->version() )
				)
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\ClassicBumpChoice(
				$offers,
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\SerializedCheckoutDataParser()
			),
			$styles,
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BlocksBump(
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BlocksBumpCart( $offers, $content ),
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BlocksBumpIntegration( $offers, $spoken, $this->plugin_url(), $this->version() ),
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BlocksBumpPlacement( $offers, $styles, $places )
			),
			$this->order_bump_tracking( $bumps, $cart ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpLines( $bumps, $price )
		);
	}

	/**
	 * Compose the order bump's order line marker, stored revenue and events.
	 *
	 * @param \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpList $bumps The store's bumps.
	 * @param \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpCart $cart  Bumps as cart lines.
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpTracking
	 */
	private function order_bump_tracking( $bumps, $cart ) {
		$tables   = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames();
		$attempts = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\AttemptRepository( $tables );
		$line     = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpOrderLine( $bumps, $cart );

		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpTracking(
			$line,
			$this->order_bump_recorder( $line ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpEvents(
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\CheckoutEventRecorder(
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\CheckoutEventRepository( $tables ),
					$attempts,
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\AttemptSession(),
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\RecordingPolicy(
						new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings()
					)
				)
			)
		);
	}

	/**
	 * Compose what stores an order's bump revenue.
	 *
	 * @param \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpOrderLine $line The bump on an order's lines.
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpOrderRecorder
	 */
	private function order_bump_recorder( $line ) {
		$tables = new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames();

		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpOrderRecorder(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpOrderAmounts( $line ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpOrderRepository( $tables ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\RevenueAnalytics\AttemptRepository( $tables )
		);
	}

	/**
	 * Compose the upkeep of stored bump revenue, which runs whether or not
	 * the order bump is switched on.
	 *
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function order_bump_records_module() {
		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpRecordsModule(
			$this->order_bump_recorder(
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpOrderLine(
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpList(
						new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpSettings()
					),
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpCart()
				)
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpRetention(
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\OrderBump\BumpOrderRepository( new \DesignTich\SimpleCheckoutFieldsEditor\Core\Database\TableNames() ),
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Privacy\PrivacySettings()
			)
		);
	}

	/**
	 * Compose assets shared by more than one feature module.
	 *
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function core_assets_module() {
		return new \DesignTich\SimpleCheckoutFieldsEditor\Core\Assets\CoreAssetsModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Assets\CheckoutBridgeAssets(
				$this->plugin_url(),
				$this->version()
			)
		);
	}

	/**
	 * Compose base custom order-field persistence and display.
	 *
	 * @param \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository $checkout_fields Checkout field settings.
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function custom_order_fields_module( $checkout_fields ) {
		$definitions = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CustomOrderFields\CustomFieldDefinitions(
			$checkout_fields,
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\FieldOptionsParser()
		);

		$labels     = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CustomOrderFields\OrderFieldLabels();
		$field_rows = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CustomOrderFields\OrderFieldRows(
			$definitions,
			$this->blocks_custom_fields( $checkout_fields ),
			$labels
		);

		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CustomOrderFields\CustomOrderFieldsModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CustomOrderFields\ClassicOrderPersistence(
				$definitions,
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CustomOrderFields\SubmittedFieldValues(
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CustomOrderFields\FieldValueSanitizer()
				)
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CustomOrderFields\OrderFieldsRenderer( $field_rows ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CustomOrderFields\OrderFieldLabelRecorder( $field_rows, $labels )
		);
	}

	/**
	 * Compose base classic checkout fields.
	 *
	 * @param \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository $checkout_fields Checkout field settings.
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function checkout_fields_module( $checkout_fields ) {
		$shipping_settings = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\ShippingAddressSettings();
		$phone             = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\PhoneRequirement(
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks()
		);

		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\CheckoutFieldsModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\ClassicCheckoutAdapter(
				$checkout_fields,
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\CheckoutFieldsTransformer(
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\CustomFieldBuilder(
						new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\FieldOptionsParser()
					),
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\FieldDecorator(
						new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\ConditionAttributes()
					),
					$shipping_settings
				),
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\DefaultAddressFieldsTransformer(),
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\DisabledFields( $checkout_fields ),
				$phone
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\ClassicFieldFormatValidation(
				$checkout_fields,
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\CustomFieldFormats()
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\BlocksLocaleAdapter(
				$checkout_fields,
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks(),
				$shipping_settings
			),
			$this->blocks_custom_fields( $checkout_fields ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\CheckoutFieldsAssets(
				$checkout_fields,
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\FieldWidthStyles( $checkout_fields ),
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\BlocksFieldWidthStyles( $checkout_fields, $shipping_settings ),
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks(),
				$this->plugin_url(),
				$this->version()
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\StoreApiRequiredFields(
				$checkout_fields,
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks(),
				$phone
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\BlockWidthMigration(
				$checkout_fields,
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks()
			)
		);
	}

	/**
	 * Compose the block checkout custom field registrar.
	 *
	 * Shared, because the order screen needs the same id mapping the registrar
	 * uses. Two copies would be two chances for them to disagree about what a
	 * field is called.
	 *
	 * @param \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository $checkout_fields Checkout field settings.
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\BlocksCustomFields
	 */
	private function blocks_custom_fields( $checkout_fields ) {
		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\BlocksCustomFields(
			$checkout_fields,
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\FieldOptionsParser(),
			new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks(),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFields\CustomFieldFormats()
		);
	}

	/**
	 * Compose the checkout-fields administration module.
	 *
	 * @param \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository $checkout_fields Checkout field settings.
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function checkout_fields_admin_module( $checkout_fields ) {
		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFieldsAdmin\CheckoutFieldsAdminModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFieldsAdmin\SaveSettingsAction(
				$checkout_fields,
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFieldsAdmin\SettingsPayloadDecoder(),
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\CheckoutFieldsAdmin\FieldSettingsSanitizer()
			)
		);
	}

	/**
	 * Compose the Phone module and its private collaborators.
	 *
	 * @param \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository $checkout_fields Checkout field settings.
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function phone_module( $checkout_fields ) {
		$settings = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Phone\PhoneFieldSettings( $checkout_fields );

		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Phone\PhoneModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Phone\PhoneAssets(
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Phone\CountryResolver(),
				$settings,
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks(),
				$this->plugin_url(),
				$this->version()
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Phone\ClassicCheckoutValidator(
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Phone\InternationalPhoneValidator(),
				$settings
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Phone\BlocksCheckoutValidator(
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Phone\InternationalPhoneValidator(),
				$settings,
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks()
			)
		);
	}

	/**
	 * Compose server-authoritative field conditions.
	 *
	 * @param \DesignTich\SimpleCheckoutFieldsEditor\Core\Settings\CheckoutFieldsRepository $checkout_fields Checkout field settings.
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function field_conditions_module( $checkout_fields ) {
		$parser                 = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldConditions\FieldConditionParser();
		$browser_configurations = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldConditions\BrowserDependencyConfigurations(
			$checkout_fields,
			$parser
		);

		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldConditions\FieldConditionsModule(
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldConditions\ClassicValidationAdapter(
				$checkout_fields,
				new \DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldConditions\FieldVisibilityResolver(
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldConditions\FieldConditionConfigurations(
						$parser
					),
					new \DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldConditions\FieldRuleEvaluator()
				),
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\SerializedCheckoutDataParser(),
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\StoreApiCheckoutValues(),
				new \DesignTich\SimpleCheckoutFieldsEditor\Core\Checkout\CheckoutBlocks()
			),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldConditions\FieldDependencyAssets( $browser_configurations, $this->plugin_url(), $this->version() ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\FieldConditions\FieldDependencyAttributes( $browser_configurations )
		);
	}

	/**
	 * Compose WPML and Polylang integration.
	 *
	 * @return \DesignTich\SimpleCheckoutFieldsEditor\Core\Contracts\Module
	 */
	private function multilingual_module() {
		$providers        = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Multilingual\MultilingualProviders();
		$base_strings     = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Multilingual\TranslatableStringService( $providers, 'Checkout Lift' );
		$checkout_strings = new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Multilingual\CheckoutFieldStringRegistry(
			$base_strings,
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Multilingual\OptionsStringParser()
		);

		return new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Multilingual\MultilingualModule(
			$providers,
			$checkout_strings,
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Multilingual\CheckoutFieldsTranslator( $providers, $base_strings ),
			new \DesignTich\SimpleCheckoutFieldsEditor\Modules\Multilingual\MultilingualAdminNotice( $providers )
		);
	}

	/**
	 * Include required files.
	 */
	private function includes() {
		/**
		 * Hook to include additional feature files (for external extensions).
		 *
		 * @since 1.0.0
		 */
		do_action( 'scfe_include_features' );
	}

	/**
	 * Check if the separately installed Pro add-on is active.
	 *
	 * @return bool
	 */
	public function is_pro_active() {
		return (bool) apply_filters( 'scfe_is_pro', false );
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		/**
		 * Hook to initialize additional features (for external extensions).
		 *
		 * @since 1.0.0
		 */
		do_action( 'scfe_init_features' );
	}

	/**
	 * Return plugin directory path.
	 */
	private function plugin_dir(): string {
		return (string) \constant( 'SCFE_PLUGIN_DIR' );
	}

	/**
	 * Return plugin URL.
	 */
	private function plugin_url(): string {
		return (string) \constant( 'SCFE_PLUGIN_URL' );
	}

	/**
	 * Return plugin version.
	 */
	private function version(): string {
		return (string) \constant( 'SCFE_VERSION' );
	}
}
