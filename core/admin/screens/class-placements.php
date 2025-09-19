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
		return 10;
	}

	public function register_screen(): void {
		add_submenu_page(
			Constants::ADPRESSO_SLUG,
			__( 'Placements', 'adpresso' ),
			__( 'Placements', 'adpresso' ),
			'edit_posts',
			'edit.php?post_type=adpresso_placement'
		);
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
