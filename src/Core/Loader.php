<?php
declare(strict_types=1);

namespace Syncly\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main loader class for Syncly
 *
 * Handles initialization, activation, deactivation, and component management.
 *
 * @package    Syncly
 * @subpackage Syncly/Core
 */
class Loader {
	/**
	 * Instance of this class
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Container for storing plugin components
	 *
	 * @var array<string, object>
	 */
	private array $container = array();

	/**
	 * Plugin components that need initialization
	 *
	 * @var array<string, class-string>
	 */
	private array $components = array();

	/**
	 * Tracks which components have had their init() hook executed.
	 *
	 * @var array<string, bool>
	 */
	private array $initialized = array();

	/**
	 * Get class instance | singleton pattern
	 *
	 * @return self
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor to prevent direct creation
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Define plugin components
	 *
	 * @return void
	 */
	private function define_components(): void {
		$components = array(
			// Core components
			'core.database'                        => \Syncly\Core\Database::class,
			'core.settings'                        => \Syncly\Core\SettingsManager::class,
			'core.settings.metadata'               => \Syncly\Core\Settings\MetadataService::class,
			'core.settings.health_check'           => \Syncly\Core\Settings\SystemHealthCheck::class,
			'core.settings.custom_objects'         => \Syncly\Admin\CustomObjects\CustomObjectAjaxHandler::class,
			'core.settings.maintenance'            => \Syncly\Core\Settings\MaintenanceHandler::class,
			'core.assets'                          => \Syncly\Core\AssetsManager::class,
			'core.menu'                            => \Syncly\Core\MenuManager::class,
			'core.notices'                         => \Syncly\Core\AdminNotices::class,
			'core.autologin'                       => \Syncly\Auth\AutoLoginManager::class,
			'core.shortcodes'                      => \Syncly\Frontend\ShortcodeManager::class,
			'core.contact_id_handler'              => \Syncly\Frontend\ContactIdHandler::class,
			'core.notifications'                   => \Syncly\Admin\NotificationManager::class,
			'core.contact_id_ajax'                 => \Syncly\Admin\ContactIdAjaxHandler::class,
			'core.form_settings'                   => \Syncly\Integrations\Forms\FormSettings::class,
			'core.tag_rules'                       => \Syncly\Core\TagRules\TagRulesProvider::class,

			// Admin UI components
			'admin.ui'                             => \Syncly\Admin\AdminUI::class,

			// API components
			'api.oauth'                            => \Syncly\API\OAuth\OAuthHandler::class,
			'api.webhooks'                         => \Syncly\API\Webhooks\WebhookHandler::class,
			'api.rest'                             => \Syncly\API\RestAPIController::class,

			// Sync components
			'sync.queue'                           => \Syncly\Sync\QueueManager::class,
			'sync.user_meta'                       => \Syncly\Sync\UserMetaSync::class,
			'sync.ghl_to_wp'                       => \Syncly\Sync\GHLToWordPressSync::class,

			// Integration components
			'integrations.users'                   => \Syncly\Integrations\Users\UserHooks::class,
			'integrations.role_tags'               => \Syncly\Integrations\Users\RoleTagsManager::class,

			'integrations.buddyboss'               => \Syncly\Integrations\BuddyBoss\GroupsSync::class,
			'integrations.buddyboss.group_metabox' => \Syncly\Integrations\BuddyBoss\GroupMetaBox::class,

			'integrations.elementor'               => \Syncly\Integrations\Elementor\ElementorIntegration::class,
			'integrations.gutenberg'               => \Syncly\Integrations\Gutenberg\BlocksManager::class,

			'integrations.forms.cf7'               => \Syncly\Integrations\Forms\CF7Handler::class,
			'integrations.forms.gravityforms'      => \Syncly\Integrations\Forms\GFHandler::class,
			'integrations.forms.wpforms'           => \Syncly\Integrations\Forms\WPFormsHandler::class,

			// Membership components
			'membership.metaboxes'                 => \Syncly\Membership\Admin\MetaBoxes::class,
			'membership.restrictions'              => \Syncly\Membership\Restrictions::class,
		);

		if ( function_exists( 'apply_filters' ) ) {
			$this->components = apply_filters( 'syncly_loader_components', $components );
		} else {
			$this->components = $components;
		}
	}

	/**
	 * Initialize hooks for the plugin
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		// Plugin activation/deactivation
		// These hooks must use the real plugin bootstrap file. WordPress only fires
		// activation/deactivation actions for the file used to activate the plugin.
		register_activation_hook( SYNCLY_PATH . 'syncly.php', array( self::class, 'activate' ) );
		register_deactivation_hook( SYNCLY_PATH . 'syncly.php', array( self::class, 'deactivate' ) );

		// Initialize components on 'init' priority 0.
		// Must run on 'init' (not 'plugins_loaded') so that:
		// 1. Textdomain auto-loading doesn't trigger before 'after_setup_theme' (WP 6.7+)
		// 2. All plugin files are loaded, guaranteeing Pro filter is registered
		add_action( 'init', array( $this, 'init_components' ), 0 );

		// Register custom cron schedules
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedules' ) );

		// Register cleanup action (Action Scheduler hook)
		add_action( 'syncly_cleanup_database', array( \Syncly\Core\Database::get_instance(), 'cleanup' ) );
		add_action( 'syncly_cleanup_database', array( \Syncly\Utilities\FileLogger::get_instance(), 'cleanup_old_logs' ) );

		// Setup wizard redirect on activation
		add_action( 'admin_init', array( self::class, 'maybe_redirect_to_wizard' ) );
	}

	/**
	 * Add custom cron schedules
	 *
	 * @param array $schedules Existing cron schedules.
	 * @return array Modified schedules.
	 */
	public function add_cron_schedules( array $schedules ): array {
		$schedules['syncly_5min'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => 'Every 5 Minutes',
		);

		$schedules['syncly_15min'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => 'Every 15 Minutes',
		);
		return $schedules;
	}

	/**
	 * Initialize plugin components
	 *
	 * @return void
	 */
	public function init_components(): void {
		// Build the components list now (on 'init') so all plugin filters are registered.
		$this->define_components();

		foreach ( $this->components as $key => $class ) {
			$this->resolve_component( $key, $class, true );
		}

		\Syncly\Utilities\FileLogger::get_instance()->purge_credential_logs();

		// Fire action after all components are loaded
		do_action( 'syncly_loaded' );
	}

	/**
	 * Plugin activation handler
	 * Multisite-aware: Creates tables for each site
	 *
	 * @return void
	 */
	public static function activate(): void {
		// Check minimum requirements
		if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
			deactivate_plugins( SYNCLY_BASENAME );
			wp_die(
				esc_html(
					sprintf(
						/* translators: %s: Plugin name */
						__( '%s requires PHP 7.4 or higher.', 'syncly' ),
						SYNCLY_PLUGIN_NAME
					)
				),
				esc_html__( 'Plugin Activation Error', 'syncly' ),
				array( 'back_link' => true )
			);
		}

		// Create/update database tables
		if ( is_multisite() ) {
			// Create tables for all existing sites
			$sites = get_sites(
				array(
					'number' => 999,
				)
			);

			foreach ( $sites as $site ) {
				switch_to_blog( $site->blog_id );
				\Syncly\Core\Database::get_instance()->init();
				restore_current_blog();
			}
		} else {
			\Syncly\Core\Database::get_instance()->init();
		}

		// Schedule cleanup job
		\Syncly\Core\Database::get_instance()->schedule_cleanup();

		// Flush rewrite rules
		flush_rewrite_rules();

		// Record activation date for review notice timing
		if ( ! get_option( 'syncly_activation_date' ) ) {
			update_option( 'syncly_activation_date', gmdate( 'Y-m-d' ) );
		}

		// Production code :
		if ( ! get_option( 'syncly_setup_wizard_completed', false ) ) {
			set_transient( 'syncly_activation_redirect', true, 60 );
		}

		// Fire activation hook
		do_action( 'syncly_activated' );
	}

	/**
	 * Plugin deactivation handler
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		// Unschedule all Action Scheduler actions
		\Syncly\Sync\QueueManager::unschedule_actions();
		if ( function_exists( 'as_unschedule_all_actions' ) && class_exists( 'ActionScheduler' ) && \ActionScheduler::is_initialized() ) {
			as_unschedule_all_actions( 'syncly_send_reporting_events', array(), 'syncly' );
		} else {
			wp_clear_scheduled_hook( 'syncly_send_reporting_events' );
		}
		\Syncly\API\Client\Client::unschedule_background_refresh();

		// Unschedule cleanup (Action Scheduler)
		if ( function_exists( 'as_unschedule_all_actions' ) && class_exists( 'ActionScheduler' ) && \ActionScheduler::is_initialized() ) {
			as_unschedule_all_actions( 'syncly_cleanup_database', array(), 'syncly' );
		} else {
			wp_clear_scheduled_hook( 'syncly_cleanup_database' );
		}

		// Flush rewrite rules
		flush_rewrite_rules();

		// Fire deactivation hook
		do_action( 'syncly_deactivated' );
	}

	/**
	 * Get a component from container
	 *
	 * @param string $key The component key.
	 * @return object|null The component instance or null if not found.
	 */
	public function get_component( string $key ): ?object {
		if ( ! isset( $this->components[ $key ] ) ) {
			return null;
		}

		return $this->resolve_component( $key, $this->components[ $key ], true );
	}

	/**
	 * Instantiate a component and optionally run its init() method.
	 *
	 * @param string       $key        Component key.
	 * @param class-string $class_name Fully qualified class name.
	 * @param bool         $run_init   Whether to call init() immediately.
	 * @return object|null The component instance.
	 */
	private function resolve_component( string $key, string $class_name, bool $run_init = false ): ?object {
		if ( ! isset( $this->container[ $key ] ) ) {
			$this->container[ $key ] = method_exists( $class_name, 'get_instance' )
				? $class_name::get_instance()
				: new $class_name();
		}

		$instance = $this->container[ $key ];

		if ( $run_init && ! ( $this->initialized[ $key ] ?? false ) && method_exists( $instance, 'init' ) ) {
			$instance->init();
			$this->initialized[ $key ] = true;
		}

		return $instance;
	}

	/**
	 * Prevent cloning
	 */
	private function __clone() {}

	/**
	 * Prevent unserializing
	 *
	 * @throws \Exception When attempting to unserialize.
	 */
	public function __wakeup() {
		throw new \Exception( 'Cannot unserialize singleton' );
	}

	/**
	 * Run the plugin (for compatibility)
	 *
	 * @return void
	 */
	public function run(): void {
		// Components are initialized via init_components hook
		// This method is kept for compatibility/future use
	}

	/**
	 * Redirect to setup wizard on plugin activation
	 *
	 * Checks for activation transient and redirects to setup wizard if present.
	 * Includes safety checks to prevent redirects during bulk activation, AJAX, etc.
	 *
	 * @return void
	 */
	public static function maybe_redirect_to_wizard(): void {
		// Check if we should redirect
		if ( ! get_transient( 'syncly_activation_redirect' ) ) {
			return;
		}

		// Delete the transient so we don't redirect again
		delete_transient( 'syncly_activation_redirect' );

		// Don't redirect if activating multiple plugins
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}

		// Don't redirect on AJAX requests
		if ( wp_doing_ajax() ) {
			return;
		}

		// Don't redirect if not in admin
		if ( ! is_admin() ) {
			return;
		}

		// Don't redirect if user can't manage options
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$wizard_completed = get_option( 'syncly_setup_wizard_completed', false );
		if ( $wizard_completed ) {
			return;
		}

		// Redirect to setup wizard
		wp_safe_redirect( admin_url( 'admin.php?page=syncly-setup-wizard' ) );
		exit;
	}
}
