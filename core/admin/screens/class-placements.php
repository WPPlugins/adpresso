<?php

namespace AdPresso\Admin\Screens;

use AdPresso\Constants;
use AdPresso\Core\Assets;
use AdPresso\Plugin;
use WP_Screen;

defined( 'ABSPATH' ) || exit;

/**
 * Placements Screen & subpages.
 */
class Placements extends Screen {

	protected ?string $associated_post_type = Constants::POST_TYPE_PLACEMENT;

	public function get_id(): string {
		return 'placements';
	}

	public function get_order(): int {
		return 14;
	}

	public function register_screen(): void {
		global $submenu;

		// Der Slug deines Hauptmenüs (AdPresso)
		$parent_slug = 'adpresso';

		// Der Slug deiner existierenden "List View" Seite (die die Logik enthält)
		$base_slug = 'adpresso-list-tables';

		// Stelle sicher, dass der Parent existiert, bevor wir was hinzufügen
		if ( isset( $submenu[ $parent_slug ] ) ) {

			// --- ADS ---
			// Hinzufügen zum globalen Array.
			// Format: [Titel, Capability, URL]
			$submenu[ $parent_slug ][] = [
				__( 'Placements', 'adpresso' ),
				'manage_options',
				'admin.php?page=' . $base_slug . '&tab=placements',
			];
		}
//		add_submenu_page(
//			Constants::ADPRESSO_SLUG,
//			__( 'Placements', 'adpresso' ),
//			__( 'Placements', 'adpresso' ),
//			'edit_posts',
//			'adpresso-list-tables-placements',
//			function () {
//				wp_safe_redirect( admin_url('admin.php?page=adpresso-list-tables&tab=placements') );
//				exit;
//			}
//		);
	}

	public function enqueue_assets( ?WP_Screen $current_screen = null ): void {
		if ( ! $current_screen ) {
			return;
		}

		/* @var Assets $assets_manager */
		$assets_manager = Plugin::get()->globals[ Assets::class ] ?? null;
		if ( ! $assets_manager ) {
			return;
		}

		if ( $current_screen->base === 'post' ) {
			$assets_manager->enqueue_script( 'placements' );
		} elseif ( $current_screen->base === 'edit' ) {
			$assets_manager->enqueue_script( 'placements' );
		}
	}
}
