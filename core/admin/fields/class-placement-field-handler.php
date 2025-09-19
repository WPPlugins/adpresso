<?php

namespace AdPresso\Fields;

use AdPresso\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * AJAX Handler for dynamically loading placement-type specific fields.
 * Extends the AbstractAjaxFieldsHandler to reuse common AJAX handling logic.
 */
class PlacementFieldsHandler extends AbstractAjaxFieldsHandler {

	public const NONCE_ACTION = 'adpresso_load_placement_type_fields';

	/**
	 * Defines the specific suffix for the AJAX action.
	 * Full action will be 'wp_ajax_adpresso_get_placement_type_fields'.
	 */
	protected function get_ajax_action_suffix(): string {
		return 'get_placement_type_fields';
	}

	/**
	 * Defines the nonce action for security verification.
	 * This should match the nonce action used when generating the nonce field in JS/PHP.
	 */
	protected function get_nonce_action(): string {
		return self::NONCE_ACTION;
	}

	/**
	 * Defines the WordPress capability required to execute this action.
	 * Users without this capability will be denied access.
	 */
	protected function get_required_capability(): string {
		return 'edit_posts';
	}

	/**
	 * Fetches and renders the HTML for the placement-type specific fields.
	 * This is the core logic of this handler.
	 *
	 * @param array $request_params Sanitized parameters received from the AJAX request.
	 * Expected: ['placement_type' => string, 'post_id' => int, '_ajax_nonce' => string]
	 * @return array The HTML string of the rendered fields, or an empty string if none.
	 */
	protected function prepare_fields_html( array $request_params ): array {
		$placement_type_id = $this->sanitize_param( 'placement_type', $request_params, 'key' );

		if ( empty( $placement_type_id ) ) {
			return [];
		}

		$field_registry = PlacementFieldRegistry::get();
		return $field_registry->get_fields_for_type( $placement_type_id );
	}
}
