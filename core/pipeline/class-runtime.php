<?php

namespace AdPresso;

use AdPresso\Admin\Ajax\UserRoleConditionAjaxHandler;
use AdPresso\Entities\Group;
use AdPresso\Entities\Placement;
use AdPresso\Infrastructure\Settings;
use AdPresso\Infrastructure\Util;
use AdPresso\Pipeline\AdPipelineProcessor;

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

	/**
	 * @var bool True if there are placements that require JS output.
	 * This is determined after the processor has run.
	 */
	private static bool $has_js_placements = false;

	/**
	 * Initialises the hooks for central processing and localisation.
	 * Should be called once the plugin starts.
	 * Early wp hook for central processing (after query and user have been determined)
	 */
	public static function hooks(): void {
		add_action( 'wp', [ self::class, 'maybe_execute_processor' ], 5 );
		add_action( 'wp_footer', [ self::class, 'localize_frontend_data' ], 18 );
		add_filter( 'adpresso_requires_frontend_logic', [ self::class, 'force_js_for_role_restriction' ], 10, 3 );
		add_filter( 'adpresso_global_gates_active', [ self::class, 'role_restriction_adds_global_gate' ] );
		add_filter( 'adpresso_global_gate_blocks_visitor', [ self::class, 'role_restriction_blocks_visitor' ] );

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
	 * Resets every piece of per-request pipeline state.
	 *
	 * @return void
	 */
	public static function reset_request_state(): void {
		self::$processed_data     = null;
		self::$processor_executed = false;
		self::$has_js_placements  = false;
		self::$label_css_added    = false;
		self::$global_checks      = null;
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
			} elseif ( ( $activate_ads['404'] ?? '0' ) !== '1' && Plugin::get()->context['is_404'] ?? false ) {
				$disabled       = true;
				$disable_reason = __( 'Ads disabled on 404 pages via settings.', 'adpresso' );
			} elseif ( ( $activate_ads['rss'] ?? '0' ) !== '1' && is_feed() ) {
				$disabled       = true;
				$disable_reason = __( 'Ads disabled in RSS feeds via settings.', 'adpresso' );
			} elseif ( ( $activate_ads['rest'] ?? '1' ) !== '1' && Util::is_rest_request() ) {
				$disabled       = true;
				$disable_reason = __( 'Ads disabled for REST API requests via settings.', 'adpresso' );
			} elseif ( $is_cpt && ( ( $activate_ads['custom_post_types'] ?? '1' ) !== '1' || self::is_current_post_type_disabled( $activate_ads ) ) ) {
				$disabled       = true;
				$disable_reason = __( 'Ads disabled for the current post type via settings.', 'adpresso' );
			} elseif ( ( $activate_ads['home'] ?? '1' ) !== '1' && Plugin::get()->context['is_front_page'] ?? false ) {
				$disabled       = true;
				$disable_reason = __( 'Ads disabled on the front page', 'adpresso' );
			} elseif ( ( $activate_ads['search'] ?? '1' ) !== '1' && Plugin::get()->context['is_search'] ?? false ) {
				$disabled       = true;
				$disable_reason = __( 'Ads disabled on search pages', 'adpresso' );
			} elseif ( ( $activate_ads['archive'] ?? '1' ) !== '1' && Plugin::get()->context['is_archive'] ?? false ) {
				$disabled       = true;
				$disable_reason = __( 'Ads disabled on archive pages', 'adpresso' );
			} elseif ( ( $activate_ads['posts'] ?? '1' ) !== '1' && Plugin::get()->context['is_post'] ?? false ) {
				$disabled       = true;
				$disable_reason = __( 'Ads disabled on posts', 'adpresso' );
			} elseif ( ( $activate_ads['pages'] ?? '1' ) !== '1' && Plugin::get()->context['is_page'] ?? false ) {
				$disabled       = true;
				$disable_reason = __( 'Ads disabled on pages', 'adpresso' );
////		} elseif ( self::is_ip_disabled( $settings['disable_for_ips_list'] ?? '' ) ) {
////			$disabled  = true;
////			$disable_reason = __( 'Ads disabled for the current IP address via settings.', 'adpresso' );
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
			$processor            = new AdPipelineProcessor();
			self::$processed_data = $processor->process_context();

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
	 * Whether ads are globally disabled for the current request (settings-group
	 * checks in check_global_settings(), including the per-page/post toggle).
	 * Shortcode/block/manual-placement rendering doesn't go through
	 * AdPipelineProcessor, so it must consult this explicitly instead of relying
	 * on an empty get_processed_data() the way placement-type rendering does.
	 */
	public static function is_globally_disabled(): bool {
		if ( ! self::$processor_executed ) {
			if ( ! did_action( 'wp' ) ) {
				return false;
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

		$general_fallback      = Util::get_global_fallback_entity();
		$general_fallback_data = $general_fallback ? [
			'config' => $general_fallback->frontend_config_data,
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

		if ( Util::pro_class_available( Pro\Pipeline\Ad_Rendered_Tracker::class ) ) {
			$localize_data['serverRenderedAds'] = Pro\Pipeline\Ad_Rendered_Tracker::get()->get_rendered_ad_ids();
		}

		// Collect config data for all JS placements
		if ( self::$has_js_placements ) {
			$frontend_configs = [];
			foreach ( self::$processed_data ?? [] as $placement_id => $data ) {
				if ( isset( $data['output_mode'] ) && $data['output_mode'] === 'js' && ! empty( $data['config'] ) ) {
					$frontend_configs[ $placement_id ] = $data['config'];
				}
			}
			if ( ! empty( $frontend_configs ) ) {
				$localize_data['placementConfig'] = $frontend_configs;
			}
		}

		/**
		 * Filters the data that is passed to the front-end JavaScript.
		 * Enables modules to add their own configuration.
		 *
		 * @param array $localize_data The data to be localized for JavaScript.
		 */
		$localize_data = apply_filters( 'adpresso_data_for_js', array_replace( $localize_data, RuntimeDebugger::get_js_data() ) );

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
