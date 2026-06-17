<?php

namespace AdPresso\Admin\Ajax;

use AdPresso\DebugTokenManager;

defined( 'ABSPATH' ) || exit;

/**
 * Handles AJAX requests for debug token management.
 */
class DebugTokenAjaxHandler {

	/**
	 * Registers the AJAX hooks.
	 *
	 * @return void
	 */
	public static function hooks(): void {
		add_action( 'wp_ajax_adpresso_create_debug_token', [ self::class, 'handle_create_token' ] );
		add_action( 'wp_ajax_adpresso_revoke_debug_token', [ self::class, 'handle_revoke_token' ] );
	}

	/**
	 * Handles the creation of a new debug token.
	 *
	 * @return void
	 */
	public static function handle_create_token(): void {
		check_ajax_referer( 'adpresso_debug_token' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized', 403 );
		}

		$note = isset( $_POST['note'] ) ? sanitize_text_field( $_POST['note'] ) : '';
		$token = DebugTokenManager::create_token( $note );

		if ( $token ) {
			wp_send_json_success( [
				'token' => $token,
			] );
		} else {
			wp_send_json_error( 'Failed to create token.' );
		}
	}

	/**
	 * Handles the revocation of the active debug token.
	 *
	 * @return void
	 */
	public static function handle_revoke_token(): void {
		check_ajax_referer( 'adpresso_debug_token' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized', 403 );
		}

		DebugTokenManager::revoke_token();

		wp_send_json_success();
	}
}
