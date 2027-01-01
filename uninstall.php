<?php
/**
 * Uninstall handler for Kepaso Analytics.
 *
 * Preserves analytics tables unless the administrator explicitly enables
 * "Delete all Kepaso database tables permanently on plugin uninstall" in Settings.
 *
 * @package Kepaso_Analytics
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$kepaso_settings = get_option( 'kepaso_settings', array() );

if ( is_array( $kepaso_settings ) && ! empty( $kepaso_settings['purge_on_uninstall'] ) ) {
	global $wpdb;

	$kepaso_tables = array(
		$wpdb->prefix . 'kepaso_placements',
		$wpdb->prefix . 'kepaso_creatives',
		$wpdb->prefix . 'kepaso_events',
		$wpdb->prefix . 'kepaso_daily_archive',
	);

	foreach ( $kepaso_tables as $kepaso_table ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( "DROP TABLE IF EXISTS `{$kepaso_table}`" );
	}

	delete_option( 'kepaso_settings' );
	delete_option( 'kepaso_db_version' );
	delete_option( 'kepaso_daily_salt' );
	wp_clear_scheduled_hook( 'kepaso_daily_rollup' );
}
