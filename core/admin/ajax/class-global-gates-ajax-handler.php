<?php

namespace AdPresso\Admin\Ajax;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the single, combined AJAX round-trip for all global "gate" settings
 * (e.g. "Show ads for specific user roles", "Disable ads for bots" settings)
 */
class GlobalGatesAjaxHandler {

	public const AJAX_ACTION = 'adpresso_check_global_gates';

	/**
	 * Registers the AJAX action hook.
	 */
	public function hooks(): void {
		add_action( 'wp_ajax_' . self::AJAX_ACTION, [ $this, 'handle_request' ] );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, [ $this, 'handle_request' ] );
	}

	/**
	 * Evaluates every registered global gate for the current visitor.
	 */
	public function handle_request(): void {
		if ( ! check_ajax_referer( UserRoleConditionAjaxHandler::NONCE_ACTION, '_ajax_nonce', false ) ) {
			wp_send_json_error( [ 'message' => 'Nonce verification failed.' ], 403 );
		}

		/**
		 * Filter through which individual global gates block the current visitor.
		 *
		 * @param bool $blocked Whether any gate blocks the current visitor so far.
		 */
		$blocked = apply_filters( 'adpresso_global_gate_blocks_visitor', false );

		wp_send_json_success( [ 'allowed' => ! $blocked ] );
	}
}
