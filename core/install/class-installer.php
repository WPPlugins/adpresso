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
		add_action( 'plugins_loaded', [ $this, 'check_for_updates' ] );
	}

	/**
	 * @return void
	 */
	public function install(): void {
		$this->create_notification_table();
		$this->create_import_log_table();
		$this->create_cfp_log_table();
		TrackingAdmin::activate();

		update_option( 'adpresso_db_version', ADPRESSO_VERSION );
	}

	/**
	 * Prüft, ob die Version in den Dateien neuer ist als die in der Datenbank.
	 * Falls ja: Update-Routine (install) starten.
	 */
	public function check_for_updates(): void {
		$installed_version = get_option( 'adpresso_db_version', '0.0.0' );

		if ( version_compare( $installed_version, ADPRESSO_VERSION, '<' ) ) {
			$this->install();
		}
	}

	/**
	 * Creates the table for the CFP logs.
	 *
	 * @return void
	 */
	public function create_cfp_log_table(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'adpresso_cfp_logs';
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( "
			CREATE TABLE $table_name (
				id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				render_id VARCHAR(100) NOT NULL,
				placement_id BIGINT(20) UNSIGNED NOT NULL,
				ad_id BIGINT(20) UNSIGNED NOT NULL,
				event_type VARCHAR(50) NOT NULL,
				category VARCHAR(50) NOT NULL,
				score INT(11) NOT NULL DEFAULT 0,
				created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

				PRIMARY KEY (id),
				KEY render_id (render_id),
				KEY placement_ad (placement_id, ad_id),
				KEY event_type (event_type),
				KEY created_at (created_at)
			) $charset_collate;
		" );
	}

	/**
	 * Creates the table for the import protocol.
	 *
	 * @return void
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
