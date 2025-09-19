<?php

namespace AdPresso\Install;

/**
 * TODO: Finalize the installer class.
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
	}

	/**
	 * @return void
	 */
	protected function create_notification_table(): void {
		global $wpdb;

		$table_name      = esc_sql( $wpdb->prefix . 'adpresso_notifications' );
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( "
			CREATE TABLE $table_name (
				id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				type VARCHAR(20) NOT NULL DEFAULT 'info',
				slug VARCHAR(191) NOT NULL,
				message TEXT NOT NULL,
				link TEXT NULL,
				dismissible TINYINT(1) DEFAULT 1,
				dismissed_until DATETIME DEFAULT NULL,
				user_id BIGINT(20) UNSIGNED NULL,
				context VARCHAR(20) DEFAULT 'global',
				status VARCHAR(20) DEFAULT 'active',
				created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
				updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
				PRIMARY KEY (id),
				UNIQUE KEY slug (slug)
			) $charset_collate;
		" );
	}
}
