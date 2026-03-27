<?php
if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Holt die erforderliche WordPress-Capability für eine bestimmte AdPresso-Aktion.
 *
 * Diese Funktion ist der zentrale, filterbare Anlaufpunkt für alle Berechtigungsprüfungen.
 * Das Pro-Plugin kann sich hier einhaken, um granulare Rechte zu implementieren.
 *
 * @param string $action Die Aktion, die geprüft werden soll (z.B. 'edit_placement', 'view_analytics').
 * @return string Die WordPress-Capability (z.B. 'manage_options' oder 'adpresso_edit_placement').
 */
function adpresso_get_capability( string $action = 'manage_settings' ): string {

	// Definiere hier die Standard-Berechtigungen für das Free-Plugin
	switch ( $action ) {
		// Aktionen, die typischerweise ein Redakteur darf
		case 'edit_ad':
		case 'edit_group':
		case 'edit_placement':
		case 'delete_ad':
		case 'delete_group':
		case 'delete_placement':
			$default_cap = 'edit_posts'; // Standard-Fallback für CPTs
			break;

		// Aktionen, die nur ein Administrator darf
		case 'view_analytics':
		case 'manage_settings':
		case 'run_import':
		case 'create_debug_token':
		default:
			$default_cap = 'manage_options';
			break;
	}

	/**
	 * Filtert die erforderliche Capability für eine AdPresso-Aktion.
	 *
	 * @param string $default_cap Die Standard-Capability (z.B. 'manage_options').
	 * @param string $action      Die Aktion, die geprüft wird (z.B. 'edit_placement').
	 */

	return apply_filters( 'adpresso_get_capability', $default_cap, $action );
}
