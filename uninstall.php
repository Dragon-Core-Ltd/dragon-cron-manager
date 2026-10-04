<?php
/**
 * Uninstall Dragon Cron Manager
 *
 * Removes all plugin data when uninstalled through WordPress admin.
 *
 * @package DragonCronManager
 */

// Exit if not called by WordPress uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Respect the site owner's data: nothing is removed unless they explicitly
// opted in (the "Delete all data on uninstall" setting). Without the opt-in,
// tables and options survive so a reinstall picks up exactly where it left off.
// Only a clear yes counts: the words false, no and off are truthy strings.
$dragoncronmanager_opt_in = get_option( 'dragoncronmanager_delete_data_on_uninstall' );
if ( is_string( $dragoncronmanager_opt_in ) ) {
	$dragoncronmanager_opt_in = strtolower( trim( $dragoncronmanager_opt_in ) );
}
if ( ! in_array( $dragoncronmanager_opt_in, array( true, 1, '1', 'true', 'yes', 'on' ), true ) ) {
	return;
}

global $wpdb;

// Drop the log table.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Uninstall file only runs during uninstall.
$dragoncronmanager_table_name = $wpdb->prefix . 'dcm_log';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Safe table name from $wpdb->prefix.
$wpdb->query( "DROP TABLE IF EXISTS {$dragoncronmanager_table_name}" );

// Delete all plugin options under the current prefix, and the four options the
// pre-1.0.1 releases wrote, by name (an install may never have run the
// migration). Other plugins can use a dcm_ prefix too, so there is no wildcard.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'dragoncronmanager\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
delete_option( 'dcm_db_version' );
delete_option( 'dcm_log_enabled' );
delete_option( 'dcm_log_retention_days' );
delete_option( 'dcm_trashed_crons' );

// Clear scheduled cron events (current and pre-1.0.1 hook names).
wp_clear_scheduled_hook( 'dragoncronmanager_cleanup_logs' );
wp_clear_scheduled_hook( 'dragoncronmanager_cleanup_trash' );
wp_clear_scheduled_hook( 'dcm_cleanup_logs' );
wp_clear_scheduled_hook( 'dcm_cleanup_trash' );

// Delete any transients under the current prefix (no release set a dcm_ one).
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%\_transient\_dragoncronmanager\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%\_transient\_timeout\_dragoncronmanager\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
