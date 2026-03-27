<?php

namespace AdPresso\Tools;

use AdPresso\Infrastructure\Params;
use JetBrains\PhpStorm\NoReturn;

/**
 * Handles the Rollback of AdPresso's import process.'
 */
class ImportRollback {


	/**
	 * Get the import log history.
	 *
	 * @return array
	 */
	public static function get_import_history(): array {
		global $wpdb;
		$log_table = $wpdb->prefix . 'adpresso_import_log';
		return $wpdb->get_results( "SELECT * FROM {$log_table} ORDER BY imported_at DESC LIMIT 20" );
	}

	/**
	 * Hook for admin_post to handle the rollback action.
	 */
	#[NoReturn]
	public static function handle_rollback_action(): void {
		$session_key = Params::get()->getString( 'session_key' );
		$nonce = Params::get()->getString( '_wpnonce' );

		if ( ! $session_key || ! wp_verify_nonce( $nonce, 'adpresso_rollback_' . $session_key ) ) {
			wp_die( 'Security check failed.' );
		}

		// Hole den Importer, der für diesen Import verwendet wurde
		$importer_id = self::get_importer_id_by_session( $session_key );
		$importer = self::importer_registry->get_importer( $importer_id );

		if ( ! $importer ) {
			wp_die( 'Importer not found for this session.' );
		}

		$success = $importer->rollback( $session_key );

		if ( $success ) {
			// Update the state in the log table.
			self::mark_import_as_rolled_back( $session_key );
			wp_safe_redirect( admin_url( 'admin.php?page=adpresso-tools&tab=import&message=rollback_success' ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=adpresso-tools&tab=import&message=rollback_failed' ) );
		}
		exit;
	}

	/**
	 * Get the importer from the log entry.
	 *
	 * @param string $session_key
	 *
	 * @return string|null
	 */
	private static function get_importer_id_by_session( string $session_key ): ?string {
		global $wpdb;
		$log_table = $wpdb->prefix . 'adpresso_import_log';
		return $wpdb->get_var( $wpdb->prepare( "SELECT importer_id FROM {$log_table} WHERE session_key = %s", $session_key ) );
	}

	/**
	 * Mark an import as rolled back.
	 *
	 * @param string $session_key
	 *
	 * @return void
	 */
	private static function mark_import_as_rolled_back( string $session_key ): void {
		global $wpdb;
		$log_table = $wpdb->prefix . 'adpresso_import_log';
		$wpdb->update( $log_table, [ 'status' => 'rolled_back' ], [ 'session_key' => $session_key ] );
	}
}
