<?php

namespace AdPresso\Install;

use AdPresso\Infrastructure\Util;
use AdPresso\Modules\AdblockerAssetMasking\AssetMaskingAdmin;
use AdPresso\Modules\ModuleManager;
use AdPresso\Modules\Tracking\TrackingAdmin;
use AdPresso\Pro\Installation\CapabilityManager;
use AdPresso\Pro\Modules\TrafficGuard\TrafficGuardService;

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

		// Traffic Guard is Pro-only; don't create its tables on Free-only installs.
		// pro-gate: pre-boot
		if ( Util::pro_class_available( TrafficGuardService::class ) ) {
			$this->create_traffic_guard_tables();
		}

		TrackingAdmin::activate();

		// pro-gate: pre-boot
		if ( Util::pro_class_available( CapabilityManager::class ) ) {
			CapabilityManager::add_capabilities();
		}

		update_option( 'adpresso_db_version', ADPRESSO_VERSION );
	}

	/**
	 * Creates all Traffic Guard tables. Called from install() when Pro is already active, and from the after_license_activation hook
	 *
	 * @return void
	 */
	public function create_traffic_guard_tables(): void {
		$this->create_traffic_guard_log_table();
		$this->create_traffic_guard_ban_table();
		$this->create_traffic_guard_click_table();
		$this->create_traffic_guard_impression_table();
		$this->create_traffic_guard_daily_table();
	}

	/**
	 * Checks if the version in the files is newer than the one in the database.
	 * Starts the update routine, if necessary.
	 */
	public function check_for_updates(): void {
		$installed_version = get_option( 'adpresso_db_version', '0.0.0' );

		if ( version_compare( $installed_version, ADPRESSO_VERSION, '<' ) ) {
			$this->install();
			$this->handle_asset_masking_rebuild();
		}
	}

	/**
	 * Rebuilds masked assets if the module is enabled.
	 *
	 * @return void
	 */
	private function handle_asset_masking_rebuild(): void {
		if ( ModuleManager::is_active( 'asset_masking', \AdPresso\Constants::OPTION_PREFIX . 'settings_adblocker' ) ) {
			AssetMaskingAdmin::get_instance()->rebuild_assets();
		}
	}

	/**
	 * Creates the table for the Traffic Guard logs.
	 *
	 * @return void
	 */
	public function create_traffic_guard_log_table(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'adpresso_traffic_guard_logs';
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
				click_id_type VARCHAR(20) NOT NULL DEFAULT '',
				click_id_value VARCHAR(191) NOT NULL DEFAULT '',
				session_context TEXT NULL,
				placement_ref VARCHAR(191) NOT NULL DEFAULT '',
				created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

				PRIMARY KEY (id),
				KEY render_id (render_id),
				KEY placement_ad (placement_id, ad_id),
				KEY event_type (event_type),
				KEY created_at (created_at),
				KEY click_id_type (click_id_type),
				KEY placement_ref (placement_ref)
			) $charset_collate;
		" );
	}

	/**
	 * Creates the table backing BanManager.
	 *
	 * @return void
	 */
	public function create_traffic_guard_ban_table(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'adpresso_traffic_guard_bans';
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( "
			CREATE TABLE $table_name (
				identity_key VARCHAR(64) NOT NULL,
				banned_until DATETIME NOT NULL,
				score INT(11) NOT NULL DEFAULT 0,
				created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

				PRIMARY KEY (identity_key),
				KEY banned_until (banned_until)
			) $charset_collate;
		" );
	}

	/**
	 * Creates the table backing RateLimiter.
	 *
	 * @return void
	 */
	public function create_traffic_guard_click_table(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'adpresso_traffic_guard_clicks';
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( "
			CREATE TABLE $table_name (
				identity_key VARCHAR(64) NOT NULL,
				ad_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				target_key VARCHAR(191) NOT NULL DEFAULT '',
				click_count INT(11) UNSIGNED NOT NULL DEFAULT 0,
				expires_at DATETIME NOT NULL,

				PRIMARY KEY (identity_key, ad_id, target_key),
				KEY expires_at (expires_at)
			) $charset_collate;
		" );
	}

	/**
	 * Creates the table backing ImpressionStore looked up again once a click comes in.
	 *
	 * @return void
	 */
	public function create_traffic_guard_impression_table(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'adpresso_traffic_guard_impressions';
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( "
			CREATE TABLE $table_name (
				impression_id VARCHAR(32) NOT NULL,
				identity_key VARCHAR(64) NOT NULL,
				ad_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				placement_id VARCHAR(191) NOT NULL DEFAULT '',
				clicked TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
				created_at INT(10) UNSIGNED NOT NULL,
				expires_at DATETIME NOT NULL,

				PRIMARY KEY (impression_id),
				KEY expires_at (expires_at)
			) $charset_collate;
		" );
	}

	/**
	 * Creates the renderer-agnostic daily volume table (VolumeRecorder) - the verified-impression / verified-click denominator for the dashboard.
	 *
	 * @return void
	 */
	public function create_traffic_guard_daily_table(): void {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'adpresso_traffic_guard_daily';
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( "
			CREATE TABLE $table_name (
				stat_date DATE NOT NULL,
				source VARCHAR(32) NOT NULL DEFAULT 'unknown',
				verified_impressions BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
				verified_clicks BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,

				PRIMARY KEY (stat_date, source)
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
