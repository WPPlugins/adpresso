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
				__( 'Ads', 'adpresso' ),
				'manage_options',
				'admin.php?page=' . $base_slug . '&tab=ads',
			];
		}
//		add_submenu_page(
//			Constants::ADPRESSO_SLUG,
//			__( 'Ads', 'adpresso' ),
//			__( 'Ads', 'adpresso' ),
//			'manage_options',
//			'adpresso-list-tables-ads',
//			'__return_null'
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
			wp_enqueue_media();
			$assets_manager->enqueue_script( 'ads-edit' );
			// $assets_manager->enqueue_style('ads-edit');
		} elseif ( $current_screen->base === 'edit' ) {
			$assets_manager->enqueue_script( 'ads-list' );
			// $assets_manager->enqueue_style('ads-list');
		}
	}
}
