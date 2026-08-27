<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Retrieves the required WordPress capability for a specific AdPresso action.
 * This function serves as the central, filterable entry point for all permission checks.
 * The Pro plugin can hook into this function to implement granular permissions.
 *
 * @param string $action The action to be checked (e.g., ‘edit_placement’, ‘view_analytics’).
 *
 * @return string The WordPress capability (e.g., ‘manage_options’ or ‘adpresso_edit_placement’).
 */
function adpresso_get_capability( string $action = 'manage_settings' ): string {

	switch ( $action ) {
		// Actions that an editor is typically allowed to perform
		case 'edit_ad':
		case 'edit_group':
		case 'edit_placement':
		case 'delete_ad':
		case 'delete_group':
		case 'delete_placement':
		case 'duplicate_ad':
		case 'duplicate_group':
		case 'duplicate_placement':
			$default_cap = 'edit_posts'; // Default-Fallback for CPTs
			break;

		// Actions that only an administrator is allowed to perform
		case 'view_analytics':
		case 'manage_settings':
		case 'run_import':
		case 'create_debug_token':
		default:
			$default_cap = 'manage_options';
			break;
	}

	/**
	 * Filters the required capability for an AdPresso action.
	 *
	 * @param string $default_cap The standard capability (e.g., ‘manage_options’).
	 * @param string $action      The action being checked (e.g., ‘edit_placement’).
	 */

	return apply_filters( 'adpresso_get_capability', $default_cap, $action );
}
