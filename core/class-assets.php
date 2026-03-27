<?php

namespace AdPresso\Core;

use AdPresso\Admin\Admin_Menu;
use AdPresso\Admin\Ajax\GlobalSearchHandler;
use AdPresso\Constants;
use AdPresso\Fields\AdFieldsHandler;
use AdPresso\Fields\PlacementFieldsHandler;
use AdPresso\Plugin;
use AdPresso\Runtime;

defined( 'ABSPATH' ) || exit;

/**
 * Final Assets Class for AdPresso.
 *
 * Manages the registration and conditional enqueuing of all scripts and styles
 * for the core plugin and provides hooks for extensions.
 * This class replaces the previous Assets_Registry and Assets structure.
 */
final class Assets {

	/**
	 * Singleton instance.
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Holds information about all registered assets for potential disguising.
	 * Format: [ 'handle' => ['path' => '/abs/path/to/file.js', 'type' => 'script'], ... ]
	 * @var array
	 */
	private array $disguisable_assets = [];

	/**
	 * Get the singleton instance.
	 */
	public static function get(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register all necessary hooks.
	 */
	public function hooks(): void {
		$this->register_all_assets();
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend_assets' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
	}

	/**
	 * Registers all scripts and styles used in the plugin.
	 * This method acts as the central "catalogue" for all assets.
	 * Add-ons can hook into 'adpresso_register_assets' to add their own.
	 */
	public function register_all_assets(): void {
		$this->register_core_assets();

		/**
		 * Action hook for add-ons to register their own scripts and styles.
		 *
		 * @param Assets $this The instance of the Assets class.
		 */
		do_action( 'adpresso_register_assets', $this );
	}

	/**
	 * Handles the conditional enqueuing of frontend scripts and styles.
	 */
	public function enqueue_frontend_assets(): void {
		// Ensure the pipeline has run to determine if JS placements are needed.
		Runtime::maybe_execute_processor();

		// Enqueue the main frontend style.
		$this->enqueue_script( 'main-frontend' );
		$this->enqueue_style( 'main-frontend' );
		$this->enqueue_script( 'core-events' );
		$this->enqueue_script( 'core-utils' );

		// Conditionally enqueue the main JS application if needed.
		if ( Runtime::has_js_placements() ) {
			$this->enqueue_script( 'rendering-pipeline' );
			$this->enqueue_script( 'condition-evaluator' );
			$this->enqueue_script( 'placement-controller' );
		}

		if ( current_user_can( adpresso_get_capability() ) ) {
			$this->enqueue_script( 'adminbar' );
		}
		$this->enqueue_script( 'notifications' );
	}

	/**
	 * Handles the conditional enqueuing of admin scripts and styles.
	 *
	 * @param string $hook_suffix The hook suffix of the current admin page.
	 */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		global $post;
		// Enqueue global styles needed on all AdPresso admin pages.
		if ( str_contains( $hook_suffix, 'adpresso' ) || $hook_suffix === 'post.php' || $hook_suffix === 'post-new.php' ) {
			$this->enqueue_script( 'core-events' );
			$this->enqueue_script( 'choices' );
			$this->enqueue_script( 'select2' );
			$this->enqueue_script( 'accordion-fields' );
			$this->enqueue_script( 'highlight-settings' );
			$this->enqueue_script( 'conditional-fields' );
			$this->enqueue_style( 'alignment' );
			$this->enqueue_style( 'choices' );
			wp_enqueue_style( 'wp-components' );
			$this->enqueue_script( 'ad-metabox' );
			$this->enqueue_script( 'placement-metabox' );
			if ( ! empty( $post->post_type ) && in_array( $post->post_type, [ Constants::POST_TYPE_AD, Constants::POST_TYPE_PLACEMENT, Constants::POST_TYPE_GROUP ] ) ) {
				$this->enqueue_style( 'cpt-edit' );
			}
			$this->enqueue_style( 'backend' );
		}

		// Enqueue global scripts and localize data.
		$this->enqueue_global_admin_scripts();
		$this->localize_admin_scripts();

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
			if ( method_exists( $screen, 'is_relevant_for' ) && $screen->is_relevant_for( $wp_screen ) ) {
				if ( method_exists( $screen, 'enqueue_assets' ) ) {
					// Pass this Assets instance to the screen for enqueuing.
					$screen->enqueue_assets( $wp_screen, $this );
				}
				break;
			}
		}
	}

	/**
	 * Returns a filterable list of all frontend assets that can be disguised.
	 * This is the central entry point for the Asset Disguise module.
	 *
	 * @return array
	 */
	public function get_disguisable_assets(): array {
		/**
		 * Filters the list of frontend assets that are candidates for disguising.
		 */
		return apply_filters( 'adpresso_disguisable_assets', $this->disguisable_assets );
	}

	/**
	 * Registers all core scripts and styles of the AdPresso base plugin.
	 */
	private function register_core_assets(): void {
		// --- Frontend Scripts ---
		$this->register_script( 'rendering-pipeline', 'frontend/assets/js/rendering-pipeline.js', [ 'adpresso-core-events', 'adpresso-core-utils', 'adpresso-condition-evaluator', 'adpresso-placement-controller' ], true );
		$this->register_script( 'main-frontend', 'frontend/assets/js/frontend.js', [], true );
		$this->register_script( 'core-events', 'frontend/assets/js/core-events.js', [ 'adpresso-main-frontend' ], true );
		$this->register_script( 'core-utils', 'frontend/assets/js/utils.js', [ 'adpresso-core-events' ], true );
		$this->register_script( 'condition-evaluator', 'frontend/assets/js/condition-evaluator.js', [ 'adpresso-main-frontend', 'adpresso-core-events' ], true );
		$this->register_script( 'placement-controller', 'frontend/assets/js/placement-controller.js', [ 'adpresso-core-events', 'adpresso-condition-evaluator' ], true );
		$this->register_script( 'adminbar', 'frontend/assets/js/adminbar.js', [ 'adpresso-core-events' ], true );
		$this->register_script( 'advertisement', 'frontend/assets/js/advertisement.js', [], true, [ 'in_footer' => false ] );
		$this->register_script( 'adblocker-check', 'frontend/assets/js/adblocker-check.js', [], true, [ 'in_footer' => false ] );

		// --- Frontend Styles ---
		$this->register_style( 'main-frontend', 'frontend/assets/css/build/frontend-styles.css', [], true );

		// --- Admin Scripts (React Apps & others) ---
		$this->register_asset_from_manifest( 'admin/assets/app/build/' );
		$this->register_asset_from_manifest( 'admin/assets/header/build/', false, [ 'wp-api-fetch' ] );
		$this->register_asset_from_manifest( 'admin/assets/block/build/' );
		$this->register_asset_from_manifest( 'admin/assets/condition-builder/build/' );
		$this->register_asset_from_manifest( 'admin/assets/modal/build/', false, [ 'wp-api-fetch', 'code-editor' ] );
		$this->register_script( 'admin-main', 'admin/assets/src/backend.js', [ 'jquery', 'wp-i18n' ] );
		$this->register_script( 'choices', 'admin/assets/src/choices.min.js' );
		$this->register_script( 'group-ads', 'admin/assets/src/group-ads.js', [ 'adpresso-choices' ] );
		$this->register_script( 'conditional-fields', 'admin/assets/src/conditional-fields.js' );
		$this->register_script( 'accordion-fields', 'admin/assets/src/accordeon-fields.js' );
		$this->register_script( 'highlight-settings', 'admin/assets/src/highlight-settings.js' );
		$this->register_script( 'ads-edit', 'admin/assets/src/ads-edit.js', [ 'wp-editor', 'media-editor' ] ); // media-editor for image ad type and HTML 5 ad type
		$this->register_script( 'placement-metabox', 'admin/assets/src/placement-metabox.js' );
		$this->register_script( 'ad-metabox', 'admin/assets/src/ad-metabox.js' );

		// --- Admin Styles ---
		$this->register_style( 'backend', 'admin/assets/styles/build/admin-styles.css' );
		$this->register_style( 'cpt-edit', 'admin/assets/src/cpt-edit.css' );
		$this->register_style( 'choices', 'admin/assets/src/choices.min.css' );
		$this->register_style( 'choices-base', 'admin/assets/src/choices-base.min.css' );
	}

	/**
	 * Enqueues scripts that should be available on all admin pages.
	 */
	private function enqueue_global_admin_scripts(): void {
		wp_enqueue_script( 'adpresso-admin-main' );
		// ... enqueue other globally needed admin scripts ...
	}

	/**
	 * Localizes data for admin scripts.
	 */
	private function localize_admin_scripts(): void {

		$data = [
			'ajaxUrl'                  => admin_url( 'admin-ajax.php' ),
			// TODO: Remove when old UI is getting dumped.
			'loadAdFieldsNonce'        => wp_create_nonce( AdFieldsHandler::NONCE_ACTION ),
			'loadPlacementFieldsNonce' => wp_create_nonce( PlacementFieldsHandler::NONCE_ACTION ),
		];

		$data = apply_filters( 'adpresso_localize_admin_scripts', $data );

		wp_localize_script(
			'adpresso-admin-main',
			'adpressoAdminAjax',
			$data
		);
	}

	/**
	 * Helper to register a script.
	 *
	 * @param string $handle        Handle for the script (without prefix).
	 * @param string $relative_path Path to the script relative to the plugin root.
	 * @param array  $deps          Dependencies.
	 * @param bool   $is_frontend   Is this an asset for the public frontend?
	 */
	public function register_script( string $handle, string $relative_path, array $deps = [], bool $is_frontend = false, $args = true ): void {
		$prefixed_handle = 'adpresso-' . $handle;

		/**
		 * Filters the dependencies for a registered script.
		 *
		 * @param array  $deps   The original array with dependencies.
		 * @param string $handle The not-already prefixed handle of the script, e.g. 'main-frontend'.
		 */
		$filtered_deps = apply_filters( 'adpresso_script_dependencies', $deps, $handle );

		wp_register_script(
			$prefixed_handle,
			plugin_dir_url( ADPRESSO_FILE ) . $relative_path,
			$filtered_deps,
			ADPRESSO_VERSION,
			is_array( $args ) ? $args : true
		);

		if ( $is_frontend ) {
			$this->disguisable_assets[ $prefixed_handle ] = [
				'path' => plugin_dir_path( ADPRESSO_FILE ) . $relative_path,
				'type' => 'script',
			];
		}
	}

	/**
	 * Helper to register a style.
	 */
	public function register_style( string $handle, string $relative_path, array $deps = [], bool $is_frontend = false ): void {
		$prefixed_handle = 'adpresso-' . $handle;
		wp_register_style(
			$prefixed_handle,
			plugin_dir_url( ADPRESSO_FILE ) . $relative_path,
			$deps,
			ADPRESSO_VERSION
		);

		if ( $is_frontend ) {
			$this->disguisable_assets[ $prefixed_handle ] = [
				'path' => plugin_dir_path( ADPRESSO_FILE ) . $relative_path,
				'type' => 'style',
			];
		}
	}

	/**
	 * Helper to register a script/style from a WordPress asset manifest file (index.asset.php).
	 *
	 * @param string $build_path_relative The path to the build directory, relative to the plugin root.
	 * @param bool   $is_frontend         Is this an asset for the public frontend?
	 */
	public function register_asset_from_manifest( string $build_path_relative, bool $is_frontend = false, $additional_script_dependencies = [], $additional_style_dependencies = [], $custom_handle = '' ): void {
		$manifest_path = plugin_dir_path( ADPRESSO_FILE ) . $build_path_relative . 'index.asset.php';
		if ( ! file_exists( $manifest_path ) ) {
			return;
		}

		$asset = require $manifest_path;
		if ( $custom_handle !== '' ) {
			$handle = 'adpresso-' . $custom_handle;
		} else {
			$handle = 'adpresso-' . basename( dirname( rtrim( $build_path_relative, '/' ) ) );
		}

		wp_register_script(
			$handle,
			plugin_dir_url( ADPRESSO_FILE ) . $build_path_relative . 'index.js',
			array_merge( $asset['dependencies'], $additional_script_dependencies ),
			$asset['version'],
			true
		);

		if ( $is_frontend ) {
			$this->disguisable_assets[ $handle ] = [
				'path' => plugin_dir_path( ADPRESSO_FILE ) . $build_path_relative . 'index.js',
				'type' => 'script',
			];
		}

		$style_path = plugin_dir_path( ADPRESSO_FILE ) . $build_path_relative . 'index.css';
		if ( file_exists( $style_path ) ) {
			wp_register_style(
				$handle,
				plugin_dir_url( ADPRESSO_FILE ) . $build_path_relative . 'index.css',
				$additional_style_dependencies,
				$asset['version']
			);
			if ( $is_frontend ) {
				$this->disguisable_assets[ $handle . '-style' ] = [
					'path' => $style_path,
					'type' => 'style',
				];
			}
		}
	}

	/**
	 * Public helper to enqueue a script that has already been registered.
	 * This ensures the plugin prefix is correctly applied.
	 *
	 * @param string $handle The non-prefixed handle of the script.
	 *
	 * @return void
	 */
	public function enqueue_script( string $handle ): void {
		wp_enqueue_script( $this->prefix_it( $handle ) );
	}

	/**
	 * Public helper to enqueue a style that has already been registered.
	 * This ensures the plugin prefix is correctly applied.
	 *
	 * @param string $handle The non-prefixed handle of the style.
	 *
	 * @return void
	 */
	public function enqueue_style( string $handle ): void {
		wp_enqueue_style( $this->prefix_it( $handle ) );
	}

	/**
	 * Helper to prefix a handle string.
	 *
	 * @param string $handle The short handle.
	 *
	 * @return string The fully prefixed handle (e.g., 'adpresso-admin-main').
	 */
	private function prefix_it( string $handle ): string {
		return 'adpresso-' . $handle;
	}
}
