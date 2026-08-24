<?php
/**
 * Provide the uninstall routines for AdPresso.
 * Freemius-compatible via the fs_uninstall_plugins hook.
 *
 * @package AdPresso\Installation
 */

namespace AdPresso\Installation;

defined( 'ABSPATH' ) || exit;

/**
 * Uninstall Class.
 * * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
 */
class Uninstall {

	/**
	 * The Freemius plugin ID.
	 *
	 * @var string
	 */
	private string $plugin_id = '20563';

	/**
	 * Initializes the Freemius uninstall hook.
	 *
	 * @return void
	 */
	public function initialize(): void {
		add_action( 'fs_uninstall_plugins', [ $this, 'fs_uninstall_hook' ] );

		if ( function_exists( 'adpresso_fs' ) ) {
			adpresso_fs()->add_action( 'after_uninstall', [ $this, 'after_uninstall' ] );
		}
	}

	/**
	 * Freemius after_uninstall hook.
	 *
	 * @return void
	 */
	public function after_uninstall(): void {
		$this->execute_uninstall();
	}

	/**
	 * Callback of the Freemius uninstall hook.
	 *
	 * @param array|string $ids The IDs of the plugins to uninstall.
	 *
	 * @return void
	 */
	public static function fs_uninstall_hook( array|string $ids ): void {
		$instance = new self();

		if ( is_array( $ids ) && ! in_array( $instance->plugin_id, $ids, true ) ) {
			return;
		}
		if ( is_string( $ids ) && $ids !== $instance->plugin_id ) {
			return;
		}

		$instance->execute_uninstall();
	}

	/**
	 * Native WordPress uninstall hook.
	 *
	 * @return void
	 */
	public static function uninstall_native(): void {
		$instance = new self();
		$instance->execute_uninstall();
	}

	/**
	 * Executes the uninstall logic.
	 * Handles multi-site if necessary.
	 *
	 * @return void
	 */
	public function execute_uninstall(): void {
		if ( ! is_multisite() ) {
			$this->uninstall();
			return;
		}

		$site_ids = get_sites( [ 'fields' => 'ids' ] );

		if ( empty( $site_ids ) ) {
			return;
		}

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );
			$this->uninstall();
			restore_current_blog();
		}
	}

	/**
	 * The uninstall routine.
	 *
	 * @return void
	 */
	private function uninstall(): void {
		// Never delete data a still-active sibling AdPresso installation needs.
		// This check applies regardless of the "keep data" toggle below.
		if ( $this->sibling_plugin_is_active() ) {
			return;
		}

		if ( self::keep_data_is_enabled() ) {
			return;
		}

		$this->delete_tables();
		$this->delete_post_types();
		$this->delete_options();

		wp_cache_flush();
	}

	/**
	 * Reads the "Keep Ad Setup Data" toggle - defaults to true
	 *
	 * @return bool
	 */
	public static function keep_data_is_enabled(): bool {
		$general_settings = get_option( 'adpresso_settings_general', false );

		if ( is_array( $general_settings ) && isset( $general_settings['uninstall_keep_data'] ) ) {
			return (bool) $general_settings['uninstall_keep_data'];
		}

		return true;
	}

	/**
	 * True if the other AdPresso variant (Free or Pro) is still installed and active.
	 *
	 * @return bool
	 */
	private function sibling_plugin_is_active(): bool {
		if ( ! function_exists( 'adpresso_fs' ) ) {
			return false;
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$fs        = adpresso_fs();
		$file_name = basename( ADPRESSO_FILE );

		$free_basename    = $fs->get_slug() . '/' . $file_name;
		$premium_basename = $fs->get_premium_slug() . '/' . $file_name;

		return is_plugin_active( $free_basename ) || is_plugin_active( $premium_basename );
	}

	/**
	 * Removes custom database tables.
	 *
	 * @return void
	 */
	private function delete_tables(): void {
		global $wpdb;

		$table_notifications = $wpdb->prefix . 'adpresso_notifications';
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_notifications ) );

		$table_tg_bans        = $wpdb->prefix . 'adpresso_traffic_guard_bans';
		$table_tg_clicks      = $wpdb->prefix . 'adpresso_traffic_guard_clicks';
		$table_tg_impressions = $wpdb->prefix . 'adpresso_traffic_guard_impressions';
		$table_tg_logs        = $wpdb->prefix . 'adpresso_traffic_guard_logs';
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_tg_bans ) );
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_tg_clicks ) );
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_tg_impressions ) );
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_tg_logs ) );

		wp_clear_scheduled_hook( 'adpresso_traffic_guard_cleanup' );
	}

	/**
	 * Removes the custom post types (Ads, Placements, Groups).
	 *
	 * @return void
	 */
	private function delete_post_types(): void {
		$post_types_to_delete = [ 'adpresso_ad', 'adpresso_placement', 'adpresso_group' ];

		foreach ( $post_types_to_delete as $post_type ) {
			$post_ids = get_posts( [
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			] );

			if ( ! empty( $post_ids ) ) {
				foreach ( $post_ids as $post_id ) {
					wp_delete_post( $post_id, true );
				}
			}
		}
	}

	/**
	 * Removes all options and transients that start with "adpresso_".
	 *
	 * @return void
	 */
	private function delete_options(): void {
		global $wpdb;

		// Removes all options that start with "adpresso_"
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", 'adpresso\_%' ) );

		// Remove transients
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", '_transient_adpresso\_%' ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", '_transient_timeout_adpresso\_%' ) );
	}
}
