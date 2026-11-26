<?php

namespace AdPresso\Admin\Screens;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Ads menu item and redirects it to the List Table page.
 */
class Ads extends Screen {

	/**
	 * Get screen unique ID.
	 */
	public function get_id(): string {
		return 'ads';
	}

	/**
	 * Tab menu ordering.
	 */
	public function get_order(): int {
		return 10;
	}

	public function register_screen(): void {
		global $submenu;

		// Slug of the main menu
		$parent_slug = 'adpresso';

		// Slug of the existing list view page
		$base_slug = 'adpresso-list-tables';

		// Make sure the parent exists
		if ( isset( $submenu[ $parent_slug ] ) ) {
			$submenu[ $parent_slug ][] = [
				__( 'Ads', 'adpresso' ),
				adpresso_get_capability( 'edit_ad' ),
				'admin.php?page=' . $base_slug . '&tab=ads',
			];
		}
	}
}
