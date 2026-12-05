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
$dragoncronmanager_table_name = $wpdb->prefix . 'dcm_log';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Dropping the plugin's own table on an opted-in uninstall.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $dragoncronmanager_table_name ) );

// Delete all plugin options under the current prefix, and the four options the
// pre-1.0.1 releases wrote, by name (an install may never have run the
// migration). Other plugins can use a dcm_ prefix too, so there is no wildcard.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup by option-name prefix.
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'dragoncronmanager_' ) . '%' ) );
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
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup by option-name pattern.
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, '%' . $wpdb->esc_like( '_transient_dragoncronmanager_' ) . '%' ) );
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, '%' . $wpdb->esc_like( '_transient_timeout_dragoncronmanager_' ) . '%' ) );
// phpcs:enable
