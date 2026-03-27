<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AdPresso\Infrastructure\Settings;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$keep_data = Settings::get_setting( 'keep_data', false );
if ( $keep_data ) {
	return;
}
delete_option( 'adpresso_settings_general' );

global $wpdb;
$table = esc_sql( $wpdb->prefix . 'adpresso_notifications' );
/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange WordPress.DB.PreparedSQL.InterpolatedNotPrepared Caching is not relevant when deleting. We need to drop the table reliably. */
$wpdb->query( "DROP TABLE IF EXISTS `$table`" );


