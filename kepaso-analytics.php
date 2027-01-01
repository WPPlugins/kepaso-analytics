<?php
/**
 * Plugin Name:       Kepaso Analytics
 * Plugin URI:        https://gobezdev.com/
 * Description:       Cookieless, AdBlock-safe banner viewability verification, interactive World Map reach, and Telegram click tracking for WordPress.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Gobez Dev
 * Author URI:        https://profiles.wordpress.org/gobezdev/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kepaso-analytics
 *
 * @package Kepaso_Analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KEPASO_VERSION', '1.0.0' );
define( 'KEPASO_DB_VERSION', '1.0.0' );
define( 'KEPASO_PLUGIN_FILE', __FILE__ );
define( 'KEPASO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'KEPASO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once KEPASO_PLUGIN_DIR . 'includes/class-kepaso-privacy.php';
require_once KEPASO_PLUGIN_DIR . 'includes/class-kepaso-db.php';
require_once KEPASO_PLUGIN_DIR . 'includes/class-kepaso-rest.php';
require_once KEPASO_PLUGIN_DIR . 'includes/class-kepaso-reports.php';
require_once KEPASO_PLUGIN_DIR . 'includes/class-kepaso-admin.php';

/**
 * Retrieve plugin settings merged with defaults.
 *
 * @return array<string, int>
 */
function kepaso_get_settings() {
	$defaults = array(
		'raw_retention_days'   => 90,
		'bot_filter_enabled'   => 1,
		'dup_click_window_sec' => 2,
		'purge_on_uninstall'   => 0,
	);

	$saved = get_option( 'kepaso_settings', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	return wp_parse_args( $saved, $defaults );
}

/**
 * Activation hook: create database tables and schedule daily maintenance.
 */
function kepaso_activate() {
	Kepaso_DB::create_tables();
	if ( ! wp_next_scheduled( 'kepaso_daily_rollup' ) ) {
		wp_schedule_event( strtotime( 'tomorrow 00:15:00 UTC' ), 'daily', 'kepaso_daily_rollup' );
	}
}
register_activation_hook( __FILE__, 'kepaso_activate' );

/**
 * Deactivation hook: clear scheduled cron events while preserving data.
 */
function kepaso_deactivate() {
	wp_clear_scheduled_hook( 'kepaso_daily_rollup' );
}
register_deactivation_hook( __FILE__, 'kepaso_deactivate' );

/**
 * Add quick links on the WordPress Plugins list table.
 *
 * @param array<int, string> $links Existing plugin action links.
 * @return array<int, string>
 */
function kepaso_plugin_action_links( $links ) {
	$dashboard_url = admin_url( 'admin.php?page=kepaso-analytics' );
	$settings_url  = admin_url( 'admin.php?page=kepaso-settings' );

	array_unshift(
		$links,
		'<a href="' . esc_url( $dashboard_url ) . '">' . esc_html__( 'Dashboard', 'kepaso-analytics' ) . '</a>',
		'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'kepaso-analytics' ) . '</a>'
	);

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'kepaso_plugin_action_links' );

/**
 * Bootstrap plugin modules.
 */
function kepaso_init() {
	if ( get_option( 'kepaso_db_version' ) !== KEPASO_DB_VERSION ) {
		Kepaso_DB::create_tables();
	}

	Kepaso_REST::init();
	Kepaso_Reports::init();

	if ( is_admin() ) {
		Kepaso_Admin::init();
	}

	add_action( 'kepaso_daily_rollup', array( 'Kepaso_DB', 'run_daily_maintenance' ) );
}
add_action( 'plugins_loaded', 'kepaso_init' );
