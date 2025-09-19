<?php

namespace AdPresso\Fields;

use AdPresso\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * AJAX Handler for dynamically loading ad-type specific fields.
 * Extends the AbstractAjaxFieldsHandler.
 */
class AdFieldsHandler extends AbstractAjaxFieldsHandler {

	public const NONCE_ACTION = 'adpresso_load_ad_type_fields';

	/**
	 * Defines the specific suffix for the AJAX action.
	 * Full action will be 'wp_ajax_adpresso_get_ad_type_fields'.
	 */
	protected function get_ajax_action_suffix(): string {
		return 'get_ad_type_fields';
	}

	/**
	 * Defines the nonce action for security verification.
	 */
	protected function get_nonce_action(): string {
		return self::NONCE_ACTION;
	}

	/**
	 * Defines the WordPress capability required to execute this action.
	 */
	protected function get_required_capability(): string {
		// Capability, to check if the user can edit/create ads.
		return 'edit_posts';
	}

	/**
	 * Fetches and renders the HTML for the ad-type specific fields.
	 *
	 * @param array $request_params Sanitized parameters received from the AJAX request.
	 *                              Expected: ['ad_type' => string, 'post_id' => int, '_ajax_nonce' => string]
	 *
	 * @return array The HTML string of the rendered fields, or an empty string if none.
	 */
	protected function prepare_fields_html( array $request_params ): array {
		$ad_type_id = $this->sanitize_param( 'ad_type', $request_params, 'key' );
		$post_id    = $this->sanitize_param( 'post_id', $request_params, 'int', 0 );

		if ( empty( $ad_type_id ) ) {
			return [];
		}

		$field_registry       = AdFieldRegistry::get();
		return $field_registry->get_fields_for_type( $ad_type_id );
	}
}
