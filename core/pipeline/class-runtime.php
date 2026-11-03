<?php

namespace AdPresso;

use AdPresso\Admin\Ajax\UserRoleConditionAjaxHandler;
use AdPresso\Ads\Types\Html;
use AdPresso\Core\Assets;
use AdPresso\Entities\Group;
use AdPresso\Entities\Placement;
use AdPresso\Infrastructure\Settings;
use AdPresso\Infrastructure\Util;
use AdPresso\Pipeline\AdPipelineProcessor;
use AdPresso\Pipeline\SnapshotCache;

defined( 'ABSPATH' ) || exit;

/**
 * Manages the status and centralised execution of the ad pipeline per request.
 */
class Runtime {

	/** @var array|null Result of the Pipeline [placement_id => data] */
	private static ?array $processed_data = null;

	/** @var array|null Cached result of check_global_settings(), set once per request. */
	private static ?array $global_checks = null;

	/** @var bool True if the processor has already been executed. */
	public static bool $processor_executed = false;

	/** @var bool True if the label CSS has already been added. */
	public static bool $label_css_added = false;

	/** @var array<string, array<string, string>> Inline assets per placement key, printed with the placement's output. */
	private static array $placement_assets = [];

	/** @var array<string, true> Asset IDs already printed this request. */
	private static array $printed_assets = [];

	/**
	 * @var bool True if there are placements that require JS output.
	 * This is determined after the processor has run.
	 */
	private static bool $has_js_placements = false;

	/** @var array<string,array> Configs from block/shortcode-rendered (virtual) placements resolved this request. */
	private static array $virtual_placement_configs = [];

	/** @var bool True once a virtual/manual placement has signalled it needs the JS render chain. */
	private static bool $virtual_render_chain_required = false;

	/** @var bool True once localize_frontend_data() has run - later registrations would be silently dropped. */
	private static bool $frontend_data_localized = false;

	/** @var array<string, true> Config keys (placement ID or uid) already printed inside a placeholder. */
	private static array $inlined_config_keys = [];

	/**
	 * Initialises the hooks for central processing and localisation.
	 * Should be called once the plugin starts.
	 * Early wp hook for central processing (after query and user have been determined)
	 */
	public static function hooks(): void {
		add_action( 'wp', [ self::class, 'maybe_execute_processor' ], 5 );
		add_action( 'wp_footer', [ self::class, 'localize_frontend_data' ], 19 );
		add_filter( 'adpresso_requires_frontend_logic', [ self::class, 'force_js_for_role_restriction' ], 10, 3 );
		add_filter( 'adpresso_global_gates_active', [ self::class, 'role_restriction_adds_global_gate' ] );
		add_filter( 'adpresso_global_gate_blocks_visitor', [ self::class, 'role_restriction_blocks_visitor' ] );
		// Ajax Load More renders its templates in admin-ajax, where 'wp' never fires.
		add_action( 'wp_ajax_alm_get_posts', [ self::class, 'ensure_fragment_pipeline' ], 1, 0 );
		add_action( 'wp_ajax_nopriv_alm_get_posts', [ self::class, 'ensure_fragment_pipeline' ], 1, 0 );

		// RuntimeDebugger::hooks() already gates itself
		RuntimeDebugger::hooks();
	}

	/**
	 * Return whether there are any JS placements in the current request.
	 *
	 * @return bool
	 */
	public static function has_js_placements(): bool {
		return self::$has_js_placements;
	}

	/**
	 * Whether the JS render chain is needed - real placements OR any virtual (block/shortcode) placement that resolved to JS mode this request.
	 */
	public static function render_chain_required(): bool {
		return self::$has_js_placements || self::$virtual_render_chain_required;
	}

	/**
	 * Registers a block/shortcode-rendered (virtual) placement's frontend config.
	 */
	public static function add_virtual_placement_config( string $key, array $config ): void {
		if ( self::$frontend_data_localized ) {
			RuntimeDebugger::add_server_error_log_entry(
				"AdPresso Runtime: Virtual placement config for '{$key}' registered after localize_frontend_data() already ran - it will not reach the frontend."
			);
		}

		self::$virtual_placement_configs[ $key ] = $config;
		self::$virtual_render_chain_required     = true;

		Assets::enqueue_render_chain();

		do_action( 'adpresso_virtual_placement_resolved' );
	}

	/**
	 * Resets every piece of per-request pipeline state.
	 *
	 * @return void
	 */
	public static function reset_request_state(): void {
		self::$processed_data                = null;
		self::$processor_executed            = false;
		self::$has_js_placements             = false;
		self::$virtual_placement_configs     = [];
		self::$virtual_render_chain_required = false;
		self::$frontend_data_localized       = false;
		self::$inlined_config_keys           = [];
		self::$label_css_added               = false;
		self::$global_checks                 = null;
		self::$placement_assets              = [];
		self::$printed_assets                = [];
		Html::reset_rendered_content();
	}

	/**
	 * Registers an inline asset (<style>/<script>) that belongs to a placement's output. The processor pre-renders
	 * every placement, so assets enqueued at render time would also reach pages that never print the placement.
	 *
	 * @param string $placement_key Placement::get_asset_key().
	 * @param string $asset_id      Printed at most once per request.
	 * @param string $html
	 *
	 * @return void
	 */
	public static function add_placement_asset( string $placement_key, string $asset_id, string $html ): void {
		self::$placement_assets[ $placement_key ][ $asset_id ] = $html;
	}

	/**
	 * Returns (and consumes) the not-yet-printed assets of a placement that is being output.
	 *
	 * @param string $placement_key
	 *
	 * @return string
	 */
	public static function take_placement_assets( string $placement_key ): string {
		$html = '';
		foreach ( self::$placement_assets[ $placement_key ] ?? [] as $asset_id => $asset_html ) {
			if ( isset( self::$printed_assets[ $asset_id ] ) ) {
				continue;
			}
			self::$printed_assets[ $asset_id ] = true;
			$html                             .= $asset_html;
		}
		unset( self::$placement_assets[ $placement_key ] );

		return $html;
	}

	/**
	 * Global settings check for disabling ads.
	 *
	 *
	 * @return array
	 */
	private static function check_global_settings(): array {
		$disabled          = false;
		$disable_reason    = '';
		$activate_ads      = Settings::get_setting( 'activate_ads', [] );
		$current_post_type = Plugin::get()->context['post_type'] ?? '';
		$pt_object         = ! empty( $current_post_type ) ? get_post_type_object( $current_post_type ) : null;
		$is_cpt            = $pt_object && empty( $pt_object->_builtin );

		if ( ! empty( $activate_ads ) ) {
			if ( isset( $activate_ads['all_ads'] ) && $activate_ads['all_ads'] !== '1' ) {
				$disabled       = true;
				$disable_reason = __( 'All frontend ads globally disabled via settings.', 'adpresso' );
			} else {
				$disable_reason = self::get_page_type_disable_reason( $activate_ads, $is_cpt );
				$disabled       = $disable_reason !== '';
			}
		}

		// Independent of the "Activate Ads" settings group above
		if ( ! $disabled && ( Plugin::get()->context['is_singular'] ?? false ) && self::is_current_post_ads_disabled() ) {
			$disabled       = true;
			$disable_reason = __( 'Ads disabled on this specific page/post.', 'adpresso' );
		}

		/**
		 * Filter to globally disable ads.
		 */
		$filtered_result = apply_filters( 'adpresso_is_globally_disabled', [
			'is_globally_disabled'  => $disabled,
			'global_disable_reason' => $disable_reason,
		] );

		// Fallback Reason if the filter doesn't provide a value.
		if ( $filtered_result['is_globally_disabled'] && empty( $filtered_result['global_disable_reason'] ) ) {
			$filtered_result['global_disable_reason'] = __( 'Ads globally disabled by a filter.', 'adpresso' );
		}

		return $filtered_result;
	}

	/**
	 * The "Activate Ads" toggle for the current page type, '' when ads may run. The page type decides alone,
	 * and "Other Pages" / "Feeds & API" are parent switches: off, their children count as off.
	 *
	 * @param array $activate_ads Saved toggles, key => '1'|'0'.
	 * @param bool  $is_cpt       Whether the current page belongs to a custom post type.
	 *
	 * @return string
	 */
	private static function get_page_type_disable_reason( array $activate_ads, bool $is_cpt ): string {
		$context = Plugin::get()->context;
		$on      = static fn( string $key, string $default = '1' ): bool => ( $activate_ads[ $key ] ?? $default ) === '1';
		$other   = $on( 'pages' );
		$feeds   = $on( 'feeds_api' );

		if ( ! empty( $context['is_404'] ) ) {
			return $other && $on( '404', '0' ) ? '' : __( 'Ads disabled on 404 pages via settings.', 'adpresso' );
		}
		if ( is_feed() ) {
			return $feeds && $on( 'rss', '0' ) ? '' : __( 'Ads disabled in RSS feeds via settings.', 'adpresso' );
		}
		if ( Util::is_rest_request() && ! ( $feeds && $on( 'rest' ) ) ) {
			return __( 'Ads disabled for REST API requests via settings.', 'adpresso' );
		}
		if ( $is_cpt && ( ! $on( 'custom_post_types' ) || self::is_current_post_type_disabled( $activate_ads ) ) ) {
			return __( 'Ads disabled for the current post type via settings.', 'adpresso' );
		}
		if ( ! empty( $context['is_front_page'] ) ) {
			return $other && $on( 'home' ) ? '' : __( 'Ads disabled on the front page', 'adpresso' );
		}
		if ( ! empty( $context['is_search'] ) ) {
			return $other && $on( 'search' ) ? '' : __( 'Ads disabled on search pages', 'adpresso' );
		}
		// The blog page (posts page, not the front page) is a post list like the archives.
		if ( ! empty( $context['is_archive'] ) || ! empty( $context['is_home'] ) ) {
			return $other && $on( 'archive' ) ? '' : __( 'Ads disabled on archive pages', 'adpresso' );
		}
		if ( ! empty( $context['is_attachment'] ) ) {
			return $other && $on( 'media' ) ? '' : __( 'Ads disabled on media pages', 'adpresso' );
		}
		if ( ! empty( $context['is_post'] ) && ! $on( 'posts' ) ) {
			return __( 'Ads disabled on posts', 'adpresso' );
		}
		if ( ! empty( $context['is_page'] ) && ! $on( 'static' ) ) {
			return __( 'Ads disabled on pages', 'adpresso' );
		}

		return '';
	}

	/**
	 * Whether the "Show ads for specific user roles" setting is currently configured.
	 *
	 * @return bool
	 */
	public static function is_role_restriction_active(): bool {
		global $wp_roles;
		if ( ! isset( $wp_roles ) ) {
			$wp_roles = new \WP_Roles();
		}
		$all_roles = array_keys( $wp_roles->get_names() );

		$enabled_roles = Settings::get_setting( 'enable_for_user_roles', $all_roles );
		if ( ! is_array( $enabled_roles ) ) {
			// Malformed/unexpected value - treat as restricted.
			return true;
		}
		$enabled_roles = Util::get_checked_keys( $enabled_roles );

		sort( $all_roles );
		$normalized_enabled = $enabled_roles;
		sort( $normalized_enabled );

		return $normalized_enabled !== $all_roles;
	}

	/**
	 * Forces JS rendering whenever the "Show ads for specific user roles" setting could restrict someone
	 *
	 * @param bool      $needs_js
	 * @param Placement $placement
	 * @param mixed     $item
	 *
	 * @return bool
	 */
	public static function force_js_for_role_restriction( bool $needs_js, Placement $placement, mixed $item ): bool {
		if ( $needs_js ) {
			return true;
		}
		if ( ! self::is_role_restriction_active() ) {
			return false;
		}

		RuntimeDebugger::note_js_forcing_reason( 'enable_for_user_roles', __( 'Show ads for specific user roles is restricted - forcing JS rendering so the cached page stays visitor-agnostic.', 'adpresso' ) );

		return true;
	}

	/**
	 * Feeds into the 'adpresso_global_gates_active' filter (visitor-independent), which
	 * tells the frontend whether it's worth making the single, page-wide AJAX check.
	 *
	 * @param bool $active
	 *
	 * @return bool
	 */
	public static function role_restriction_adds_global_gate( bool $active ): bool {
		return $active || self::is_role_restriction_active();
	}

	/**
	 * Feeds into the 'adpresso_global_gate_blocks_visitor' filter
	 *
	 * @param bool $blocked
	 *
	 * @return bool
	 */
	public static function role_restriction_blocks_visitor( bool $blocked ): bool {
		if ( $blocked || ! is_user_logged_in() ) {
			return $blocked;
		}

		global $wp_roles;
		if ( ! isset( $wp_roles ) ) {
			$wp_roles = new \WP_Roles();
		}
		$all_roles = array_keys( $wp_roles->get_names() );

		$enabled_roles = Settings::get_setting( 'enable_for_user_roles', $all_roles );
		if ( ! is_array( $enabled_roles ) ) {
			return false;
		}
		$enabled_roles = Util::get_checked_keys( $enabled_roles );

		$current_user_roles = wp_get_current_user()->roles;

		return empty( array_intersect( $current_user_roles, $enabled_roles ) );
	}

	/**
	 * Checks if the current post-type is disabled based on the provided context and type settings.
	 * If the current type is set (means setting was already saved) but disabled, deactivate ads for this post-type.
	 *
	 * @param array $types
	 *
	 * @return bool
	 */
	private static function is_current_post_type_disabled( array $types ): bool {
		$post_type = Plugin::get()->context['post_type'] ?? '';

		if ( empty( $post_type ) ) {
			return false;
		}

		return array_key_exists( $post_type, $types ) && $types[ $post_type ] !== '1';
	}

	/**
	 * Whether ads have been disabled for the current singular post/page via its own "Disable ads on this page" checkbox.
	 *
	 * @return bool
	 */
	private static function is_current_post_ads_disabled(): bool {
		$post_id = Plugin::get()->context['queried_object_id'] ?? 0;

		if ( empty( $post_id ) ) {
			return false;
		}

		return get_post_meta( $post_id, Constants::META_PREFIX . 'disable_ads', true ) === '1';
	}

	/**
	 * Executes the AdPipelineProcessor, if not already done.
	 *
	 * Is triggered by the “wp” hook.
	 */
	public static function maybe_execute_processor(): void {
		if ( self::$processor_executed ) {
			return;
		}

		self::$processed_data    = [];
		self::$has_js_placements = false;
		$global_checks           = self::check_global_settings();
		self::$global_checks     = $global_checks;

		if ( $global_checks['is_globally_disabled'] ) {
			if ( RuntimeDebugger::is_active( 1 ) ) {
				$placements = adpresso_get_placement_repository()->get_all( [ 'publish' ] );
				foreach ( $placements as $placement ) {
					$snapshot = RuntimeDebugger::build_snapshot( $placement );

					$snapshot['execution']['status']      = 'skipped';
					$snapshot['execution']['skip_reason'] = $global_checks['global_disable_reason'];
					$snapshot['execution']['hook_fired']  = false;

					RuntimeDebugger::add_log_entry( $placement->get_id(), $snapshot );
				}
			}
		} else {
			$placement_ids = SnapshotCache::get();
			if ( $placement_ids === null && SnapshotCache::is_available() ) {
				$placement_ids = SnapshotCache::build_and_store();
			}

			$processor            = new AdPipelineProcessor();
			self::$processed_data = $processor->process_context( $placement_ids );

			// Check whether JS placements are present after processing.
			foreach ( self::$processed_data ?? [] as $data ) {
				if ( isset( $data['output_mode'] ) && $data['output_mode'] === 'js' ) {
					self::$has_js_placements = true;
					break;
				}
			}

			// add body class, wenn there are JS placements
			if ( self::$has_js_placements ) {
				add_filter( 'body_class', [ self::class, 'add_runtime_body_classes' ] );
			}
		}

		self::$processor_executed = true;
	}

	/**
	 * Returns the processed placement data.
	 * Ensures that the processor has run beforehand.
	 */
	public static function get_processed_data(): array {
		if ( ! self::$processor_executed ) {
			// Refuse to run (and don't mark as done) before the 'wp' hook has fired.
			if ( ! did_action( 'wp' ) ) {
				return self::$processed_data ?? [];
			}
			self::maybe_execute_processor(); // Emergency-Call
		}

		return self::$processed_data ?? [];
	}

	/**
	 * Same as get_processed_data(), plus virtual (block/shortcode) placement configs.
	 */
	public static function get_processed_data_including_virtual(): array {
		$data = self::get_processed_data();

		foreach ( self::$virtual_placement_configs as $key => $config ) {
			$data[ $key ] = [ 'output_mode' => 'js', 'config' => $config ];
		}

		return $data;
	}

	/**
	 * The JS config a placement's placeholder carries: the processor's, else the one registered for a manual/virtual placement.
	 *
	 * @param Placement $placement
	 *
	 * @return array|null
	 */
	public static function get_js_config( Placement $placement ): ?array {
		$data = self::$processed_data[ $placement->get_id() ] ?? null;
		if ( $data && ( $data['output_mode'] ?? '' ) === 'js' && ! empty( $data['config'] ) ) {
			return $data['config'];
		}

		foreach ( self::get_config_keys( $placement ) as $key ) {
			if ( isset( self::$virtual_placement_configs[ $key ] ) ) {
				return self::$virtual_placement_configs[ $key ];
			}
		}

		return null;
	}

	/**
	 * Notes that the placement's config is printed inside its placeholder, so adpressoData can leave it out.
	 *
	 * @param Placement $placement
	 *
	 * @return void
	 */
	public static function mark_config_inlined( Placement $placement ): void {
		foreach ( self::get_config_keys( $placement ) as $key ) {
			self::$inlined_config_keys[ $key ] = true;
		}
	}

	/**
	 * Keys a placement's config is stored under: its ID (physical, also virtual uniqid) and its uid.
	 *
	 * @param Placement $placement
	 *
	 * @return string[]
	 */
	private static function get_config_keys( Placement $placement ): array {
		return array_values( array_filter(
			array_unique( [ (string) $placement->get_id(), $placement->get_uid() ] ),
			static fn( string $key ) => $key !== '' && $key !== '0'
		) );
	}

	/**
	 * Whether a config goes into adpressoData even though its placeholder carries it: Custom Position and
	 * Post List placements are injected by custom-position.js, which reads them from there.
	 *
	 * @param string $key
	 * @param array  $config
	 *
	 * @return bool
	 */
	private static function ships_globally( string $key, array $config ): bool {
		if ( ! isset( self::$inlined_config_keys[ $key ] ) ) {
			return true;
		}

		return ! empty( $config['injection_rules']['is_custom_position'] )
			|| in_array( $config['placement_type'] ?? '', [ 'post_lists', 'custom_position' ], true );
	}

	/**
	 * Runs the pipeline for a request that renders part of a page without a page view of its own
	 * (admin-ajax streams, where 'wp' never fires), with that request's context.
	 *
	 * @return void
	 */
	public static function ensure_fragment_pipeline(): void {
		if ( self::$processor_executed ) {
			return;
		}

		Plugin::get()->gather_context();
		self::maybe_execute_processor();
	}

	/**
	 * Whether this page may receive content after load (infinite scroll, AJAX streams) that brings its own
	 * placements, so the client scripts must be there even if the page itself renders none in the browser.
	 *
	 * @return bool
	 */
	public static function dynamic_content_support(): bool {
		/**
		 * Loads AdPresso's client scripts on every page, for ads in content loaded after page load.
		 *
		 * @param bool $supported Default false; integrations (BuddyPress, Jetpack Infinite Scroll) turn it on.
		 */
		return (bool) apply_filters( 'adpresso_dynamic_content_support', false );
	}

	/**
	 * Whether ads are globally disabled for the current request.
	 */
	public static function is_globally_disabled(): bool {
		if ( ! self::$processor_executed ) {
			if ( ! did_action( 'wp' ) ) {
				// REST and AJAX never fire 'wp': check the settings without running the processor.
				if ( ! Util::is_rest_request() && ! wp_doing_ajax() ) {
					return false;
				}
				self::$global_checks ??= self::check_global_settings();

				return self::$global_checks['is_globally_disabled'];
			}
			self::maybe_execute_processor(); // Emergency-Call
		}

		return self::$global_checks['is_globally_disabled'] ?? false;
	}

	/**
	 * The human-readable reason behind is_globally_disabled(), for debug logging.
	 */
	public static function get_global_disable_reason(): string {
		return self::$global_checks['global_disable_reason'] ?? '';
	}

	/**
	 * Collects all JS configurations and passes them to wp_localise_script.
	 * Is triggered by the “wp_footer” hook.
	 */
	public static function localize_frontend_data(): void {
		// Guarantee that the processor has run before localizing data.
		self::maybe_execute_processor();
		self::$frontend_data_localized = true;

		$general_fallback      = Util::get_global_fallback_entity();
		$general_fallback_data = $general_fallback ? [
			'config' => Util::get_fallback_frontend_config( $general_fallback, null, true ),
			'type'   => ( $general_fallback instanceof Group ) ? 'group' : 'ad',
		] : null;
		$localize_data = [
			'frontendPrefix' => Settings::get_setting( 'frontend_prefix', Constants::DEFAULT_FRONTEND_PREFIX ),
			'ajaxURL'        => admin_url( 'admin-ajax.php' ),
			'conditionNonce' => wp_create_nonce( UserRoleConditionAjaxHandler::NONCE_ACTION ),
			/**
			 * Filter to let global gates (e.g. "Show ads for specific user roles", the Pro "Disable ads for bots" setting) announce that they're active
			 */
			'globalGatesActive' => apply_filters( 'adpresso_global_gates_active', false ),
			'globalFallbacks' => apply_filters('adpresso_global_fallbacks', [
				'general' => $general_fallback_data,
			])
		];

		if ( Util::is_pro_active() ) {
			$localize_data['serverRenderedAds'] = Pro\Pipeline\Ad_Rendered_Tracker::get()->get_server_rendered_ad_ids();
		}

		// Collect config data for all JS placements - real ones plus virtual (block/shortcode)
		$frontend_configs = [];
		foreach ( self::$processed_data ?? [] as $placement_id => $data ) {
			if ( isset( $data['output_mode'] ) && $data['output_mode'] === 'js' && ! empty( $data['config'] ) && self::ships_globally( (string) $placement_id, $data['config'] ) ) {
				$frontend_configs[ $placement_id ] = $data['config'];
			}
		}
		foreach ( self::$virtual_placement_configs as $key => $config ) {
			if ( ! self::ships_globally( (string) $key, $config ) ) {
				continue;
			}
			if ( ! isset( $config['id'] ) ) {
				$config['id'] = $key;
			}
			$frontend_configs[ $key ] = $config;
		}
		if ( ! empty( $frontend_configs ) ) {
			$localize_data['placementConfig'] = $frontend_configs;
		}

		/**
		 * Filters the data that is passed to the front-end JavaScript.
		 * Enables modules to add their own configuration.
		 *
		 * @param array $localize_data The data to be localized for JavaScript.
		 */
		$localize_data = apply_filters( 'adpresso_data_for_js', array_replace( $localize_data, RuntimeDebugger::get_js_data() ) );

		// Only now, as the configs are actually shipped: shortcodes/blocks/PHP of JS-path HTML ads.
		$localize_data = Html::render_pending_content( $localize_data );

		if ( ! empty( $localize_data ) && ! empty( $localize_data['placementConfig'] ) ) {
			$localize_data['placementConfig'] = array_reduce(
				$localize_data['placementConfig'],
				static function( array $carry, $item ) {
					if ( ! is_array( $item ) ) {
						return $carry;
					}
					if ( isset( $item['id'] ) && $item['id'] !== 0 ) {
						$carry[ $item['id'] ] = $item;
					} elseif ( isset( $item['uid'] ) ) {
						$carry[ $item['uid'] ] = $item;
					} else {
						$carry[] = $item;
					}

					return $carry;
				},
				[]
			);
		}

		$target_handle = 'adpresso-main-frontend';
		if ( wp_script_is( $target_handle, 'registered' ) || wp_script_is( $target_handle, 'enqueued' ) ) {
			wp_localize_script( $target_handle, 'adpressoData', $localize_data );
		} else {
			RuntimeDebugger::add_server_error_log_entry( "AdPresso Runtime: Could not localize data - target script ('{$target_handle}' not enqueued." );
		}
	}

	/**
	 * Adds a body class if there are placements that require JS output.
	 */
	public static function add_runtime_body_classes( array $classes ): array {
		if ( self::$has_js_placements ) {
			$classes[] = 'adpresso-has-js-placements';
		}

		return array_unique( $classes );
	}
}
