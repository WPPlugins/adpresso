<?php

namespace AdPresso\Core;

use AdPresso\Admin\Admin_Menu;
use AdPresso\Infrastructure\Util;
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
		// TODO: REmove again
		if ( true || Runtime::has_js_placements() ) {
			$this->enqueue_script( 'rendering-pipeline' );
			$this->enqueue_script( 'condition-evaluator' );
			$this->enqueue_script( 'scheduling-check' );
			$this->enqueue_script( 'placement-controller' );
			$this->enqueue_script( 'impression-capping' );
		}

		if ( current_user_can( adpresso_get_capability() ) ) {
			$this->enqueue_script( 'adminbar' );
		}
		$this->enqueue_script( 'notifications' );

		if ( adpresso_fs()->can_use_premium_code() ) {
			// TODO: Move to group entity class and only enqueue when refresh is enabled.
			$this->enqueue_script( 'group-refresh' );
			$this->enqueue_script( 'display-once' );
			$this->enqueue_script( 'custom-position' );
			$this->enqueue_script( 'max-impressions-condition' );

			// Only load popup script, when there are popup placements.
			if ( $this->has_popup_placement() ) {
				$this->enqueue_script( 'popup-placement' );
			}

			// Only load background script, when there are popup placements.
			if ( $this->has_js_background_placement() ) {
				$this->enqueue_script( 'background-placement' );
			}
		}
	}

	/**
	 * Whether the pipeline resolved at least one Popup-type placement for the
	 * current page - used to gate the Popup script/style so they're never sent
	 * to a page (or a Free-tier site) that has no use for them.
	 *
	 * @return bool
	 */
	private function has_popup_placement(): bool {
		foreach ( Runtime::get_processed_data() as $data ) {
			if ( ( $data['config']['placement_type'] ?? null ) === 'popup' ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the pipeline resolved at least one JS-mode Background placement -
	 * SSR-mode ones never need background-placement.js, they're fully handled
	 * by Background::inject_background_styles() alone.
	 *
	 * @return bool
	 */
	private function has_js_background_placement(): bool {
		foreach ( Runtime::get_processed_data() as $data ) {
			if ( ( $data['config']['placement_type'] ?? null ) === 'background' && ( $data['output_mode'] ?? null ) === 'js' ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Handles the conditional enqueuing of admin scripts and styles.
	 *
	 * @param string $hook_suffix The hook suffix of the current admin page.
	 */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		// Enqueue global styles needed on all AdPresso admin pages.
		if ( Util::is_adpresso_admin_screen() ) {
			$this->enqueue_script( 'core-events' );
			$this->enqueue_style( 'alignment' );
			wp_enqueue_style( 'wp-components' );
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

		// Enqueue assets for the list table view of the CPTs.
		foreach ( $screens as $screen ) {
			if ( method_exists( $screen, 'is_relevant_for' ) && $screen->is_relevant_for( $wp_screen ) ) {
				if ( method_exists( $screen, 'enqueue_assets' ) ) {
					// Pass this Assets instance to the screen for enqueuing.
					$screen->enqueue_assets( $wp_screen );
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
		$this->register_script( 'global-gates', 'frontend/assets/js/global-gates.js', [ 'adpresso-core-events' ], true );
		$this->register_script( 'placement-controller', 'frontend/assets/js/placement-controller.js', [ 'adpresso-core-events', 'adpresso-condition-evaluator', 'adpresso-global-gates', 'adpresso-scheduling-check' ], true );
		$this->register_script( 'impression-capping', 'frontend/assets/js/impression-capping.js', [ 'adpresso-core-events' ], true );
		$this->register_script( 'scheduling-check', 'frontend/assets/js/scheduling-check.js', [ 'adpresso-core-events' ], true );
		$this->register_script( 'adminbar', 'frontend/assets/js/adminbar.js', [ 'adpresso-core-events' ], true );
		$this->register_script( 'advertisement', 'frontend/assets/js/advertisement.js', [], true, [ 'in_footer' => false ] );
		$this->register_script( 'adblocker-check', 'frontend/assets/js/adblocker-check.js', [], true, [ 'in_footer' => false ] );

		// --- Frontend Styles ---
		$this->register_style( 'main-frontend', 'frontend/assets/css/build/frontend-styles.css', [], true );
		// Popup styles are injected inline to support custom prefixes.

		// --- Admin Scripts (React Apps & others) ---
		$this->register_asset_from_manifest( 'admin/assets/app/build/' );
		$this->register_asset_from_manifest( 'admin/assets/header/build/', false, [ 'wp-api-fetch' ] );
		$this->register_asset_from_manifest( 'admin/assets/block/build/' );
		$this->register_asset_from_manifest( 'admin/assets/condition-builder/build/' );
		$this->register_asset_from_manifest( 'admin/assets/modal/build/', false, [ 'wp-api-fetch', 'code-editor' ] );
		$this->register_script( 'admin-main', 'admin/assets/src/backend.js' );

		// --- Admin Styles ---
		$this->register_style( 'backend', 'admin/assets/styles/build/admin-styles.css' );

		if ( adpresso_fs()->can_use_premium_code() ) {
			$this->register_script(
				'group-refresh',
				'pro/core/groups/assets/js/group-refresh.js',
				[ 'adpresso-main-frontend' ],
				ADPRESSO_VERSION,
				true
			);
			$this->register_script(
				'display-once',
				'pro/core/ads/assets/js/display-once.js',
				[ 'adpresso-main-frontend' ],
				ADPRESSO_VERSION,
				true
			);
			$this->register_script(
				'custom-position',
				'pro/core/placements/assets/js/custom-position.js',
				[ 'adpresso-main-frontend' ],
				ADPRESSO_VERSION,
				true
			);
			$this->register_script(
				'popup-placement',
				'pro/core/placements/assets/js/popup-placement.js',
				[ 'adpresso-rendering-pipeline' ],
				ADPRESSO_VERSION,
				true
			);
			$this->register_script(
				'background-placement',
				'pro/core/placements/assets/js/background-placement.js',
				[ 'adpresso-rendering-pipeline' ],
				ADPRESSO_VERSION,
				true
			);
			$this->register_script(
				'max-impressions-condition',
				'pro/core/conditions/assets/js/max-impressions-condition.js',
				[ 'adpresso-condition-evaluator', 'adpresso-impression-capping' ],
				ADPRESSO_VERSION,
				true
			);
		}
	}

	/**
	 * Enqueues scripts that should be available on all admin pages.
	 */
	private function enqueue_global_admin_scripts(): void {
		wp_enqueue_script( 'adpresso-admin-main' );
	}

	/**
	 * Localizes data for admin scripts.
	 *
	 * @return void
	 */
	private function localize_admin_scripts(): void {

		$data = [
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'dateFormat' => get_option( 'date_format' ),
			'timeFormat' => get_option( 'time_format' ),
			'isPro'      => adpresso_fs()->can_use_premium_code(),
			'pricingUrl' => adpresso_fs()->get_upgrade_url(),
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
