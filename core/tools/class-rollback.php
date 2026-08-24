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
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY imported_at DESC LIMIT 20', $log_table ) );
	}

	/**
	 * Hook for admin_post to handle the rollback action.
	 */
	#[NoReturn]
	public static function handle_rollback_action(): void {
		$session_key = Params::get()->getString( 'session_key' );
		$nonce       = Params::get()->getString( '_wpnonce' );

		if ( ! $session_key || ! wp_verify_nonce( $nonce, 'adpresso_rollback_' . $session_key ) ) {
			wp_die( 'Security check failed.' );
		}

		// FIX: Rollback ist jetzt importer-unabhängig. Wir löschen einfach alle Posts der Session.
		$success = self::execute_rollback( $session_key );

		if ( $success ) {
			self::mark_import_as_rolled_back( $session_key );
			wp_safe_redirect( admin_url( 'admin.php?page=adpresso-tools&tab=history&message=rollback_success' ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=adpresso-tools&tab=history&message=rollback_failed' ) );
		}
		exit;
	}

	/**
	 * Deletes all posts associated with a specific import session key.
	 *
	 * @param string $session_key
	 * @return bool
	 */
	private static function execute_rollback( string $session_key ): bool {
		global $wpdb;
		$meta_key = \AdPresso\Constants::META_PREFIX . 'import_session_key';

		$post_ids_to_delete = $wpdb->get_col( $wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
			$meta_key, $session_key
		) );

		if ( empty( $post_ids_to_delete ) ) {
			return true;
		}

		$deleted_count = 0;
		foreach ( $post_ids_to_delete as $post_id ) {
			if ( wp_delete_post( (int) $post_id, true ) ) {
				$deleted_count++;
			}
		}

		return $deleted_count === count( $post_ids_to_delete );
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
