<?php
/**
 * Main Plugin Class
 *
 * @package DragonCronManager
 */

namespace DragonCronManager;

defined( 'ABSPATH' ) || exit;

class Plugin {

	/**
	 * Singleton instance
	 */
	private static ?Plugin $instance = null;

	/**
	 * Component instances
	 */
	private ?Cron $cron               = null;
	private ?Logger $logger           = null;
	private ?Admin $admin             = null;
	private ?Ajax $ajax               = null;
	private ?Tick_Logger $tick_logger = null;

	/**
	 * Get singleton instance
	 */
	public static function get_instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		self::migrate_legacy_prefix();
		self::maybe_upgrade();
		$this->init_components();
		$this->init_hooks();
	}

	/**
	 * Run schema upgrades when the plugin is updated in place.
	 *
	 * create_tables() only runs on activation, so a plugin *update* (which does
	 * not re-activate) would never pick up new columns. The stored db version is
	 * compared on every load - a cheap autoloaded-option read - and dbDelta is
	 * re-run (it is idempotent) only when it differs, so the ALTER runs once per
	 * update and is in place before any admin page or cron tick writes a log row.
	 * After a failed create the next try waits an hour, so a database that
	 * refuses the table is not asked again on every request.
	 */
	private static function maybe_upgrade(): void {
		if ( get_option( 'dragoncronmanager_db_version' ) === DRAGONCRONMANAGER_VERSION ) {
			return;
		}

		if ( get_transient( 'dragoncronmanager_db_retry' ) ) {
			return;
		}

		self::create_tables();
	}

	/**
	 * Move options and scheduled events off the pre-1.0.1 three-letter (dcm_)
	 * prefix.
	 *
	 * The prefix was renamed to the namespace-derived `dragoncronmanager_` to
	 * satisfy the WordPress.org uniqueness rule. Option values are carried across
	 * once and the two cleanup events are re-pointed at the renamed hooks. The
	 * log table keeps its `dcm_log` name (matched by exact name), so log history
	 * is untouched.
	 */
	private static function migrate_legacy_prefix(): void {
		// Run once, not per request: the marker is autoloaded so this check is
		// free, while the get_option() misses below each cost a query forever.
		if ( get_option( 'dragoncronmanager_prefix_migrated' ) ) {
			return;
		}

		// db_version is a schema marker managed by activation, not user data.
		delete_option( 'dcm_db_version' );

		// Includes trashed_crons - the recovery payload for cron events the user
		// moved to Trash (unscheduled from WP-cron; restorable for 30 days).
		$options = array( 'log_enabled', 'log_retention_days', 'trashed_crons' );

		// Copy each legacy value onto the new name, then remove the legacy copy -
		// per option, so the delete only ever runs after a successful copy. (A
		// single shared guard would delete on a deactivate/reactivate cycle, where
		// activation re-stamps the new db_version before the copy could run.)
		foreach ( $options as $name ) {
			$legacy = get_option( 'dcm_' . $name, null );
			if ( null !== $legacy ) {
				update_option( 'dragoncronmanager_' . $name, $legacy );
				delete_option( 'dcm_' . $name );
			}
		}

		foreach ( array( 'dcm_cleanup_logs', 'dcm_cleanup_trash' ) as $legacy_hook ) {
			$timestamp = wp_next_scheduled( $legacy_hook );
			if ( $timestamp ) {
				wp_unschedule_event( $timestamp, $legacy_hook );
			}
		}

		// The renamed trash cleanup is scheduled by ensure_trash_scheduled() on init.

		// Flip the trash payload out of autoload on existing installs - it is
		// only read on the admin screen but was loading on every request.
		$dragoncronmanager_trash = get_option( 'dragoncronmanager_trashed_crons', null );
		if ( null !== $dragoncronmanager_trash ) {
			delete_option( 'dragoncronmanager_trashed_crons' );
			add_option( 'dragoncronmanager_trashed_crons', $dragoncronmanager_trash, '', false );
		}

		update_option( 'dragoncronmanager_prefix_migrated', 1 );
	}

	/**
	 * Initialize plugin components
	 */
	private function init_components(): void {
		$this->cron        = new Cron();
		$this->logger      = new Logger();
		$this->ajax        = new Ajax( $this->cron, $this->logger );
		$this->admin       = new Admin( $this->cron, $this->logger );
		$this->tick_logger = new Tick_Logger( $this->logger );
		$this->tick_logger->init();
	}

	/**
	 * Initialize WordPress hooks
	 */
	private function init_hooks(): void {
		add_action( 'dragoncronmanager_cleanup_trash', array( $this, 'cleanup_expired_trash' ) );
		add_action( 'init', array( __CLASS__, 'ensure_trash_scheduled' ) );
	}

	/**
	 * Schedule the daily trash cleanup if it is missing. Runs on init because
	 * scheduling reads every plugin's translated cron_schedules labels.
	 */
	public static function ensure_trash_scheduled(): void {
		if ( ! wp_next_scheduled( 'dragoncronmanager_cleanup_trash' ) ) {
			wp_schedule_event( time(), 'daily', 'dragoncronmanager_cleanup_trash' );
		}
	}

	/**
	 * Plugin activation
	 */
	public static function activate(): void {
		self::create_tables();
		self::set_default_options();

		// Schedule trash cleanup (runs daily)
		if ( ! wp_next_scheduled( 'dragoncronmanager_cleanup_trash' ) ) {
			wp_schedule_event( time(), 'daily', 'dragoncronmanager_cleanup_trash' );
		}

		flush_rewrite_rules();
	}

	/**
	 * Plugin deactivation
	 */
	public static function deactivate(): void {
		// Clear scheduled cron events
		wp_clear_scheduled_hook( 'dragoncronmanager_cleanup_logs' );
		wp_clear_scheduled_hook( 'dragoncronmanager_cleanup_trash' );
		flush_rewrite_rules();
	}

	/**
	 * Create database tables
	 *
	 * @return bool Whether the log table exists afterwards.
	 */
	private static function create_tables(): bool {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		// Cron execution log table
		$table_log = $wpdb->prefix . 'dcm_log';
		$sql_log   = "CREATE TABLE $table_log (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            hook varchar(255) NOT NULL,
            args longtext,
            start_time datetime NOT NULL,
            end_time datetime DEFAULT NULL,
            duration float DEFAULT NULL,
            status varchar(20) NOT NULL DEFAULT 'running',
            source varchar(20) NOT NULL DEFAULT 'manual',
            error_message text,
            PRIMARY KEY  (id),
            KEY idx_hook (hook),
            KEY idx_start_time (start_time),
            KEY idx_status (status)
        ) $charset_collate;";

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		dbDelta( $sql_log );

		// dbDelta() reports nothing useful on failure, so the table is looked
		// up. Without it the version stays unstamped and maybe_upgrade() tries
		// again an hour later. MySQL with lower_case_table_names=1 lists the
		// name folded to lower case, so the names compare case-insensitively;
		// a case-sensitive server only matches the exact case anyway.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check right after dbDelta().
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_log ) ) );
		if ( ! is_string( $found ) || 0 !== strcasecmp( $found, $table_log ) ) {
			set_transient( 'dragoncronmanager_db_retry', 1, HOUR_IN_SECONDS );
			return false;
		}

		delete_transient( 'dragoncronmanager_db_retry' );
		update_option( 'dragoncronmanager_db_version', DRAGONCRONMANAGER_VERSION );

		return true;
	}

	/**
	 * Set default plugin options
	 */
	private static function set_default_options(): void {
		$defaults = array(
			'dragoncronmanager_log_retention_days' => 7,
			'dragoncronmanager_log_enabled'        => true,
		);

		foreach ( $defaults as $option => $value ) {
			if ( false === get_option( $option ) ) {
				add_option( $option, $value );
			}
		}
	}

	/**
	 * Get Cron instance
	 */
	public function get_cron(): Cron {
		return $this->cron;
	}

	/**
	 * Get Logger instance
	 */
	public function get_logger(): Logger {
		return $this->logger;
	}

	/**
	 * Cleanup expired trashed cron events (called by cron)
	 */
	public function cleanup_expired_trash(): void {
		if ( $this->cron ) {
			$this->cron->cleanup_expired_trash();
		}
	}
}
