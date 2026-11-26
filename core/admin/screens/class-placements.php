<?php

namespace AdPresso\Admin\Screens;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Placements menu item and redirects it to the List Table page.
 */
class Placements extends Screen {

	public function get_id(): string {
		return 'placements';
	}

	public function get_order(): int {
		return 14;
	}

	public function register_screen(): void {
		global $submenu;

		// Slug of the main menu and the existing list view page
		$parent_slug = 'adpresso';
		$base_slug   = 'adpresso-list-tables';

		if ( isset( $submenu[ $parent_slug ] ) ) {
			$submenu[ $parent_slug ][] = [
				__( 'Placements', 'adpresso' ),
				adpresso_get_capability( 'edit_placement' ),
				'admin.php?page=' . $base_slug . '&tab=placements',
			];
		}
	}
}
