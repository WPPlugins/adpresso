<?php

namespace AdPresso\Admin\Screens;

use AdPresso\Constants;
use AdPresso\Core\Assets;
use AdPresso\Plugin;
use WP_Screen;

defined( 'ABSPATH' ) || exit;

/**
 * Ads Screen & subpages.
 */
class Ads extends Screen {

	protected ?string $associated_post_type = Constants::POST_TYPE_AD;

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
		add_submenu_page(
			Constants::ADPRESSO_SLUG,
			__( 'Ads', 'adpresso' ),
			__( 'Ads', 'adpresso' ),
			'edit_posts',
			'edit.php?post_type=adpresso_ad'
		);
	}

	public function enqueue_assets( ?WP_Screen $current_screen = null ): void {
		if ( ! $current_screen ) {
			return;
		}

		/* @var Assets $assets_manager */
		$assets_manager = Plugin::get()->globals[Assets::class] ?? null;
		if ( ! $assets_manager ) {
			return;
		}

		if ( $current_screen->base === 'post' ) {
			wp_enqueue_media();
			$assets_manager->enqueue_script( 'ads-edit' );
			// $assets_manager->enqueue_style('ads-edit');
		} elseif ( $current_screen->base === 'edit' ) {
			$assets_manager->enqueue_script( 'ads-list' );
			// $assets_manager->enqueue_style('ads-list');
		}
	}
}
