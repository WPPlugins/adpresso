<?php

namespace AdPresso\Core;

use AdPresso\Admin\Admin_Menu;
use AdPresso\Admin\Ajax\GlobalSearchHandler;
use AdPresso\Constants;
use AdPresso\Fields\AdFieldsHandler;
use AdPresso\Fields\PlacementFieldsHandler;
use AdPresso\Infrastructure\Assets_Registry;
use AdPresso\Plugin;

/**
 * Assets class for managing scripts and styles in AdPresso.
 * TODO: Check that everything is in the new Asset-class and then remove this method.
 */
class Assets2 extends Assets_Registry {

	/**
	 * @return void
	 */
	public function hooks(): void {
		$this->register_scripts();
		$this->register_styles();
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_styles' ], 10, 1 );
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ], 9, 0 );
		add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_screen_scripts' ], 10, 0 );
		add_action( 'wp_enqueue_scripts', [ $this, 'frontend_enqueue_scripts' ], 10, 0 );
		add_action( 'wp_enqueue_scripts', [ $this, 'frontend_enqueue_styles' ], 10, 0 );
	}

	/**
	 * @return string
	 */
	public function get_base_url(): string {
		return plugin_dir_url( ADPRESSO_FILE ) . '/';
	}

	/**
	 * @return string
	 */
	public function get_prefix(): string {
		return 'adpresso';
	}

	/**
	 * @return string
	 */
	public function get_version(): string {
		return ADPRESSO_VERSION;
	}

	/**
	 * Enqueues scripts for the admin screens based on the current screen.
	 *
	 * @return void
	 */
	public function admin_enqueue_screen_scripts(): void {
		/** @var Admin_Menu $admin_menu */
		$admin_menu = Plugin::get()->globals[ Admin_Menu::class ] ?? false;
		if ( ! $admin_menu ) {
			return;
		}
		$screens   = $admin_menu->get_screens();
		$wp_screen = get_current_screen();
		if ( ! $wp_screen ) {
			return;
		}

		foreach ( $screens as $screen ) {
			if ( $screen->is_relevant_for( $wp_screen ) ) {
				$screen->enqueue_assets( $wp_screen );
				do_action( 'adpresso-screen-' . $screen->get_id(), $screen, $wp_screen );
				break;
			}
		}
	}

	/**
	 * Enqueues scripts for the frontend.
	 *
	 * @return void
	 */
	public function frontend_enqueue_scripts(): void {
		// TODO: Only enqueue scripts if needed.
		wp_enqueue_script( 'adpresso-adblocker-check' );
		wp_enqueue_script( 'adpresso-advertisement' );
		wp_enqueue_script( 'adpresso-core-events' );
		wp_enqueue_script( 'adpresso-condition-evaluator' );
		wp_enqueue_script( 'adpresso-core-utils' );
		wp_enqueue_script( 'adpresso-placement-controller' );
		wp_enqueue_script( 'adpresso-main-frontend' );
		wp_enqueue_script( 'adpresso-notifications' );
	}

	/**
	 * Enqueues styles for the frontend.
	 *
	 * @return void
	 */
	public function frontend_enqueue_styles(): void {
		wp_enqueue_style( 'adpresso-frontend' );
	}

	/**
	 * Enqueues styles for the admin screens.
	 *
	 * @param $hook
	 *
	 * @return void
	 */
	public function admin_enqueue_styles( $hook ): void {
		global $post;
		// Only enqueue on edit screens for custom post types.
		if ( $hook === 'post.php' || $hook === 'post-new.php' ) {
			if ( in_array( $post->post_type, [ Constants::POST_TYPE_AD, Constants::POST_TYPE_PLACEMENT, Constants::POST_TYPE_GROUP ] ) ) {
				wp_enqueue_style( 'adpresso-cpt-edit' );
			}
		}

		wp_enqueue_style( 'adpresso-choices' );
		wp_enqueue_style( 'adpresso-select2' );
		wp_enqueue_style( 'adpresso-backend' );
		wp_enqueue_style( 'adpresso-accordion' );
		wp_enqueue_style( 'adpresso-modal' );
		wp_enqueue_style( 'adpresso-highlight-settings' );
	}

	/**
	 * Enqueues scripts for all admin screens.
	 *
	 * @return void
	 */
	public function admin_enqueue_scripts(): void {
		global $post;

		wp_enqueue_media( [ 'post' => $post ] );
		wp_enqueue_script( 'adpresso-backend' );
		wp_localize_script( 'adpresso-backend', 'adpressoApiSettings2', [
			'nonce_ads_txt' => wp_create_nonce( 'adpresso_ads_txt_nonce' ),
		] );
		wp_enqueue_script( 'adpresso-modal' );
		wp_localize_script( 'adpresso-modal', 'adpressoApiSettings', [
			'ajax_url'    => admin_url( 'admin-ajax.php' ),
			'nonce_rest'  => wp_create_nonce( 'adpresso_rest' ),
			'nonce'       => wp_create_nonce( 'adpresso_nonce' ),
			'nonce_html5' => wp_create_nonce( 'adpresso_html5_upload' ),
		] );
		wp_enqueue_script( 'adpresso-select2' );
		wp_enqueue_script( 'adpresso-choices' );
		wp_enqueue_script( 'adpresso-conditional-fields' );
		wp_enqueue_script( 'adpresso-accordion-fields' );
		wp_enqueue_script( 'adpresso-placement-metabox' );
		wp_localize_script( 'adpresso-placement-metabox', 'adpressoAdminAjax', [
			'ajaxUrl'                  => admin_url( 'admin-ajax.php' ),
			'loadPlacementFieldsNonce' => wp_create_nonce( PlacementFieldsHandler::NONCE_ACTION ),
		] );
		wp_enqueue_script( 'adpresso-ad-metabox' );
		wp_localize_script( 'adpresso-ad-metabox', 'adpressoAdminAjax', [
			'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
			'loadAdFieldsNonce' => wp_create_nonce( AdFieldsHandler::NONCE_ACTION ),
		] );
		wp_enqueue_script( 'adpresso-highlight-settings' );
		wp_enqueue_script( 'adpresso-global-search' );
		wp_localize_script(
			'adpresso-global-search',
			'adpressoAdminAjax',
			[
				'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
				'globalSearchNonce' => wp_create_nonce( GlobalSearchHandler::NONCE_ACTION ),
			]
		);
	}

	/**
	 * Registers all scripts used in the plugin.
	 *
	 * @return void
	 */
	public function register_scripts(): void {
		$this->register_script(
			'above-title',
			'frontend/assets/js/above-title.js',
			[],
			null,
			[ 'in_footer' => true ]
		);

		$this->register_script(
			'adminbar',
			'frontend/assets/js/adminbar.js',
			[ 'adpresso-core-events' ],
			null,
			[ 'in_footer' => true ]
		);

		$this->register_script(
			'notifications',
			'frontend/assets/js/notifications.js',
			[],
			null,
			[ 'in_footer' => true ]
		);

		$this->register_script(
			'advertisement',
			'frontend/assets/js/advertisement.js',
			[],
			null,
			[ 'in_footer' => false ]
		);

		$this->register_script(
			'core-events',
			'frontend/assets/js/core-events.js',
			[],
			null,
			[ 'in_footer' => true ]
		);

		// --- 2. Core Utilities (contains Renderer, selectAdsFromGroup) ---
		$this->register_script(
			'core-utils',
			'frontend/assets/js/utils.js',
			[ 'adpresso-core-events' ], // Depends on the Event Bus
			null,
			true
		);

		$this->register_script(
			'condition-evaluator',
			'frontend/assets/js/condition-evaluator.js',
			[ 'adpresso-core-events' ], // Depends on the Event Bus
			null,
			true
		);

		$this->register_script(
			'placement-controller',
			'frontend/assets/js/placement-controller.js',
			[ 'adpresso-core-events', 'adpresso-condition-evaluator' ],
			null,
			true
		);

		$this->register_script(
			'main-frontend',
			'frontend/assets/js/frontend.js',
			[ 'adpresso-core-events', 'adpresso-condition-evaluator', 'adpresso-core-utils', 'adpresso-placement-controller' ],
			null,
			[ 'in_footer' => true ]
		);

		$this->register_script(
			'frontend',
			'frontend/assets/js/adpresso-frontend.js',
			[],
			null,
			[ 'in_footer' => false ]
		);

		$this->register_script(
			'adblocker-check',
			'frontend/assets/js/adblocker-check.js',
			[],
			null,
			[ 'in_footer' => false ]
		);

		$this->register_script(
			'move-helper',
			'frontend/assets/js/helpers/move.js',
			[],
			null,
			[ 'in_footer' => true ]
		);

		// HTML ad type
		wp_enqueue_editor();
		wp_enqueue_script( 'wp-blocks' );
		wp_enqueue_script( 'wp-dom-ready' );
		wp_enqueue_script( 'wp-edit-post' );
//		wp_enqueue_script( 'wp-edit-widgets' );

		// Gutenberg UI Styles
		wp_enqueue_style( 'wp-edit-blocks' );
		wp_enqueue_style( 'wp-block-editor' );
		wp_enqueue_style( 'wp-components' );
		wp_enqueue_style( 'wp-editor' );

		$this->register_script(
			'gutenberg-editor',
			'admin/assets/gutenberg-editor/build/index.js',
			[ 'wp-element', 'wp-block-editor', 'wp-blocks', 'wp-data', 'wp-components', 'wp-i18n', 'wp-api-fetch' ],
			'1.0.0',
			true
		);

		$this->register_script(
			'app',
			'admin/assets/app/build/index.js',
			[]
		);

		$this->register_script(
			'backend',
			'admin/assets/src/backend.js',
		);
		$this->register_script(
			'conditions-admin',
			'admin/assets/src/conditions.js',
		);
		$this->register_script(
			'ads-edit',
			'admin/assets/src/ads-edit.js',
			[ 'adpresso-gutenberg-editor', 'wp-editor', 'media-editor' ] // media-editor for image ad type and HTML 5 ad type
		);
		$this->register_script(
			'placements',
			'admin/assets/src/placements.js',
			[ 'adpresso-modal' ]
		);
		$this->register_script(
			'modal',
			'admin/assets/src/modal.js',
			'1.0',
			true
		);

		$this->register_script(
			'group-ads',
			'admin/assets/src/group-ads.js',
			[ $this->prefix_it( 'choices' ) ]
		);
		$this->register_script(
			'choices',
			'admin/assets/src/choices.min.js',
		);

		$this->register_script(
			'conditional-fields',
			'admin/assets/src/conditional-fields.js',
		);

		$this->register_script(
			'accordion-fields',
			'admin/assets/src/accordeon-fields.js',
		);

		$this->register_script(
			'placement-metabox',
			'admin/assets/src/placement-metabox.js',
		);

		$this->register_script(
			'ad-metabox',
			'admin/assets/src/ad-metabox.js',
		);

		$this->register_script(
			'highlight-settings',
			'admin/assets/src/highlight-settings.js',
		);
	}

	/**
	 * Registers all styles used in the plugin.
	 *
	 * @return void
	 */
	public function register_styles(): void {
		$this->register_style(
			'frontend',
			'frontend/assets/css/default.css'
		);
		$this->register_style(
			'adminbar',
			'frontend/assets/css/adminbar.css'
		);
		$this->register_style(
			'backend',
			'admin/assets/src/backend.css',
		);

		$this->register_style(
			'accordion',
			'admin/assets/src/accordeon.css',
		);

		$this->register_style(
			'choices-base',
			'admin/assets/src/choices-base.min.css',
		);

		$this->register_style(
			'choices',
			'admin/assets/src/choices.min.css',
		);

		$this->register_style(
			'modal',
			'admin/assets/src/modal.css',
		);

		$this->register_style(
			'alignment',
			'admin/assets/src/alignment.css',
		);

		$this->register_style(
			'highlight-settings',
			'admin/assets/src/highlight-settings.css',
		);

		$this->register_style(
			'cpt-edit',
			'admin/assets/src/cpt-edit.css',
		);
	}
}
