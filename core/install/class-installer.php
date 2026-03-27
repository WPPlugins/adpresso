<?php

namespace AdPresso\Install;

use AdPresso\Modules\Tracking\TrackingAdmin;

/**
 * Installer class.
 */
class Installer {

	/**
	 * @return void
	 */
	public function hooks(): void {
		register_activation_hook( ADPRESSO_FILE, [ $this, 'install' ] );
	}

	/**
	 * @return void
	 */
	public function install(): void {
		$this->create_notification_table();
		$this->create_import_log_table();
		TrackingAdmin::activate();
	}

	/**
	 * Erstellt die Tabelle für das Import-Protokoll.
	 */
	public function create_import_log_table(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'adpresso_import_log';
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( "
       CREATE TABLE $table_name (
          id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
          session_key VARCHAR(100) NOT NULL,
          importer_id VARCHAR(100) NOT NULL,
          user_id BIGINT(20) UNSIGNED NOT NULL,
          summary_message TEXT NOT NULL,
          status VARCHAR(20) NOT NULL DEFAULT 'active', -- 'active' or 'rolled_back'
          imported_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

          PRIMARY KEY (id),
          KEY session_key (session_key),
          KEY user_id (user_id)
       ) $charset_collate;
    " );
	}

	/**
	 * Creates the notification SQL table.
	 *
	 * @return void
	 */
	protected function create_notification_table(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'adpresso_notifications';
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE $table_name (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        type VARCHAR(20) NOT NULL DEFAULT 'info',
        slug VARCHAR(191) NOT NULL,
        message TEXT NOT NULL,
        link TEXT NULL,
        location VARCHAR(20) NOT NULL DEFAULT 'dashboard',
        dismissible TINYINT(1) DEFAULT 1,
        dismissed_until DATETIME DEFAULT NULL,
        user_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
        context VARCHAR(50) DEFAULT 'global',
        status VARCHAR(20) DEFAULT 'active',
        created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
        updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00' ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY slug_user_id (slug, user_id),
        KEY location_status (location, status),
        KEY user_id (user_id)
    ) $charset_collate;";

		dbDelta( $sql );
	}
}
