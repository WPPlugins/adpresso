<?php

namespace AdPresso\Admin\Ajax;

use AdPresso\DebugTokenManager;
use AdPresso\Infrastructure\Params;
use AdPresso\Infrastructure\Settings;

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

		if ( ! current_user_can( adpresso_get_capability( 'create_debug_token' ) ) ) {
			wp_send_json_error( 'Unauthorized', 403 );
		}

		$note = Params::post()->getString( 'note' );
		$token = DebugTokenManager::create_token( $note );

		if ( $token ) {
			// Save the setting to '3', when creating a new token.
			Settings::update_setting( 'debug_mode', '3' );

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

		if ( ! current_user_can( adpresso_get_capability( 'create_debug_token' ) ) ) {
			wp_send_json_error( 'Unauthorized', 403 );
		}

		DebugTokenManager::revoke_token();

		wp_send_json_success();
	}
}
