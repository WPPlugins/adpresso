<?php

namespace AdPresso;

use WP_Admin_Bar;

/**
 * Manages all debugging aspects of the plugin runtime.
 *  Collects data and makes it available in the admin bar and for frontend JS.
 */
class RuntimeDebugger {

	/** @var array Log for debug information [placement_id => debug_array] */
	private static array $debug_log = [];

	/** @var int[] IDs of placements where the output hook has been triggered.
	 * This is used to track which placements have actually rendered content on the frontend.
	 */
	private static array $output_triggered_placements = [];

	/** @var bool Caches the debug status to prevent multiple checks. */
	private static bool $is_active = false;

	/**
	 * Adds the necessary hooks to WordPress to enable debugging.
	 */
	public static function hooks(): void {
		/**
		 * TODO: add different debug modes
		 * 1. Admin Bar
		 * 2. Frontend console.log
		 * 3. error_log for PHP for detailed server-side debugging
		 */

		self::$is_active = self::check_if_should_be_active();

		if ( ! self::$is_active ) {
			return;
		}

		add_action( 'wp', [ self::class, 'reset_logs' ], 4 );
		add_action( 'admin_bar_menu', [ self::class, 'setup_admin_bar_debug_nodes' ], 99 );
		add_filter( 'body_class', [ self::class, 'add_debug_body_class' ] );
		add_action( 'wp_enqueue_scripts', [ self::class, 'enqueue_assets' ] );
	}

	/**
	 * Resets the request-specific logs.
	 */
	public static function reset_logs(): void {
		self::$debug_log                   = [];
		self::$output_triggered_placements = [];
	}

	/**
	 * Returns whether the debugger is active for the current request.
	 */
	public static function is_active(): bool {
		return self::$is_active;
	}

	/**
	 * Checks whether the debug mode should be active.
	 *
	 */
	private static function check_if_should_be_active(): bool {
		return true;
		// TODO: Define conditions for activating the debugger.
		// return (defined('ADPRESSO_DEBUG') && ADPRESSO_DEBUG === true);
		// return get_option('adpresso_debug_mode_enabled', false) && current_user_can('manage_options');
		// return current_user_can('manage_options') && isset($_GET['adpresso_debug']);
	}

	/**
	 * Adds a new log entry for a placement.
	 */
	public static function add_log_entry( int $placement_id, array $data ): void {
		if ( ! self::$is_active ) {
			return;
		}
		if ( ! isset( self::$debug_log[ $placement_id ] ) ) {
			self::$debug_log[ $placement_id ] = [
				'id'             => $placement_id,
				'name'           => '...',
				'type'           => '...',
				'hook_fired'     => false,
				'backend_checks' => [],
				'output_mode'    => 'unknown',
				'item'           => null,
				'public_id'      => null,
			];
		}
		self::$debug_log[ $placement_id ] = array_merge( self::$debug_log[ $placement_id ], $data );
	}

	/**
	 * Updates an existing log entry for a placement.
	 */
	public static function update_log_entry( int $placement_id, array $data_to_merge ): void {
		if ( ! self::$is_active ) {
			return;
		}
		if ( ! isset( self::$debug_log[ $placement_id ] ) ) {
			self::add_log_entry( $placement_id, $data_to_merge );
		} else {
			self::$debug_log[ $placement_id ] = array_replace_recursive( self::$debug_log[ $placement_id ], $data_to_merge );
		}
	}

	/**
	 * Add a server error log entry.
	 *
	 * @param $message
	 *
	 * @return void
	 */
	public static function add_server_error_log_entry( $message ): void {
		if ( ! self::$is_active ) {
			return;
		}
		/* phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log Error logging is intended for debugging.*/
		error_log( 'AdPresso DEBUG: ' . $message );
	}

	/**
	 * Marks that a placement's output hook has been triggered.
	 */
	public static function mark_output_triggered( int $placement_id ): void {
		if ( ! self::$is_active ) {
			return;
		}
		if ( ! in_array( $placement_id, self::$output_triggered_placements, true ) ) {
			self::$output_triggered_placements[] = $placement_id;
			self::update_log_entry( $placement_id, [ 'hook_fired' => true ] );
		}
	}

	/**
	 * Gather all debug data for frontend JS.
	 */
	public static function get_js_data(): array {
		if ( ! self::$is_active ) {
			return [];
		}
		return [
			'adpressoDebugActive'         => true,
			'adpressoDebugData'           => self::$debug_log,
			'adpressoFiredHookPlacements' => self::$output_triggered_placements,
		];
	}

	/**
	 * Enqueue the necessary scripts and styles for debugging.
	 */
	public static function enqueue_assets(): void {
		if ( ! self::$is_active || is_admin() ) {
			return;
		}
		$debug_script_handle = 'adpresso-adminbar';
		wp_enqueue_script( $debug_script_handle );
		wp_enqueue_style( $debug_script_handle );
	}

	/**
	 * Adds the debug specific body class.
	 */
	public static function add_debug_body_class( array $classes ): array {
		if ( self::$is_active ) {
			$classes[] = 'adpresso-debug-active';
		}
		return $classes;
	}

	/**
	 * Creates the basic structure for the debug menu in the admin bar.
	 */
	public static function setup_admin_bar_debug_nodes( WP_Admin_Bar $wp_admin_bar ): void {
		if ( ! self::$is_active ) {
			return;
		}

		// top level node
		$wp_admin_bar->add_node( [
			'id'    => 'adpresso-debug',
			'title' => '<span class="ab-icon dashicons-dashboard" style="vertical-align: middle; margin-right: 5px;"></span> AdPresso Placements',
			'href'  => '#',
		] );

		$wp_admin_bar->add_node( [
			'id'     => 'adpresso-debug-highlight-toggle',
			'parent' => 'adpresso-debug',
			'title'  => '<span class="dashicons dashicons-visibility" style="margin-top:2px;"></span> ' . __( 'Highlight Ads', 'adpresso' ),
			'href'   => '#',
			'meta'   => [ 'class' => 'adpresso-debug-highlight-button' ],
		] );

		$wp_admin_bar->add_node( [
			'id'     => 'adpresso-debug-toggle-placements',
			'parent' => 'adpresso-debug',
			'title'  => '<span class="dashicons dashicons-hidden" style="margin-top:2px;"></span> ' . __( 'Hide non-visible placements', 'adpresso' ),
			'href'   => '#',
			'meta'   => [ 'class' => 'adpresso-debug-toggle-placements-button' ],
		] );
		$wp_admin_bar->add_node( [ 'id' => 'adpresso-debug-separator', 'parent' => 'adpresso-debug', 'title' => '-', 'meta' => [ 'class' => 'adpresso-debug-separator' ] ] );

		$placements = adpresso_get_placement_repository()->get_all( [ 'publish' ] );

		if ( empty( $placements ) ) {
			$wp_admin_bar->add_node( [
				'id'     => 'adpresso-debug-no-placements',
				'parent' => 'adpresso-debug',
				'title'  => __( 'No placements published.', 'adpresso' ),
			] );
			return;
		}

		foreach ( $placements as $placement ) {
			$placement_id   = $placement->get_id();
			$node_id        = 'adpresso-debug-pl-' . $placement_id;
			$placement_type = get_post_meta( $placement_id, '_placement_type', true ) ?: __( 'N/A', 'adpresso' );
			$edit_url       = get_edit_post_link( $placement_id );

			$wp_admin_bar->add_node( [
				'id'     => $node_id,
				'parent' => 'adpresso-debug',
				'title'  => sprintf( '<span class="adpresso-debug-col adpresso-debug-col-1 adpresso-debug-title">#%d: %s</span>', $placement_id, esc_html( $placement->get_title() ) ),
				'meta'   => [
					'class'             => 'adpresso-debug-item debug-status-unknown',
					'data-placement-id' => $placement_id,
					'data-edit-url'     => esc_url( $edit_url ),
				],
			] );
		}
	}
}
