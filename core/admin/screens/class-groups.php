<?php

namespace AdPresso\Admin\Screens;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Groups menu item and redirects it to the List Table page.
 */
class Groups extends Screen {

	public function get_id(): string {
		return 'groups';
	}

	public function get_order(): int {
		return 12;
	}

	public function register_screen(): void {
		global $submenu;

		// Slug of the main menu and the existing list view page
		$parent_slug = 'adpresso';
		$base_slug   = 'adpresso-list-tables';

		// Make sure the parent exists
		if ( isset( $submenu[ $parent_slug ] ) ) {
			$submenu[ $parent_slug ][] = [
				__( 'Groups', 'adpresso' ),
				adpresso_get_capability( 'edit_group' ),
				'admin.php?page=' . $base_slug . '&tab=groups',
			];
		}
	}
}
