<?php

namespace AdPresso;

use AdPresso\Admin\Ajax\UserRoleConditionAjaxHandler;
use AdPresso\Infrastructure\Settings;
use AdPresso\Infrastructure\Util;
use AdPresso\Pipeline\AdPipelineProcessor;

/**
 * Manages the status and centralised execution of the ad pipeline per request.
 */
class Runtime {

	/** @var array|null Result of the Pipeline [placement_id => data] */
	private static ?array $processed_data = null;

	/** @var bool True if the processor has already been executed. */
	public static bool $processor_executed = false;

	/**
	 * @var bool True if there are placements that require JS output.
	 * This is determined after the processor has run.
	 */
	private static bool $has_js_placements = false;

	/**
	 * @var bool True if admin notifications should be disabled.
	 * This is set based on the settings and used to determine whether to run the RuntimeDebugger.
	 */
	private static bool $disable_admin_notifications = false;

	/**
	 * Initialises the hooks for central processing and localisation.
	 * Should be called once at plugin start.
	 * Early wp hook for central processing (after query and user have been determined)
	 */
	public static function hooks(): void {
		add_action( 'wp', [ self::class, 'maybe_execute_processor' ], 5 );
		add_action( 'wp_footer', [ self::class, 'localize_frontend_data' ], 18 );

		// TODO: Need to find a frontend way for the settings.
		self::$disable_admin_notifications = ! empty( get_option( 'adpresso_settings_general')['disable_admin_notifications'] );
//		self::$disable_admin_notifications = ! empty( Settings::get_setting( 'disable_admin_notifications' ) );

		if ( ! self::$disable_admin_notifications ) {
			RuntimeDebugger::hooks();
		}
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
	 * Global settings check for disabling ads.
	 *
	 *
	 * @return array
	 */
	private static function check_global_settings(): array {
		$disabled       = false;
		$disable_reason = '';

		if ( ! empty( Settings::get_setting( 'disable_all' ) ) ) {
			$disabled       = true;
			$disable_reason = __( 'All frontend ads globally disabled via settings.', 'adpresso' );
		} elseif ( ( ! empty( Settings::get_setting( 'disable_404' ) ) && Plugin::get()->context['is_404'] ) ) {
			$disabled       = true;
			$disable_reason = __( 'Ads disabled on 404 pages via settings.', 'adpresso' );
		} elseif ( ( ! empty( Settings::get_setting( 'disable_on_non_singular' ) ) && ! Plugin::get()->context['is_singular'] ) ) {
			$disabled       = true;
			$disable_reason = __( 'Ads disabled on non-singular pages via settings.', 'adpresso' );
		} elseif ( ( ! empty( Settings::get_setting( 'disable_in_secondary_queries' ) ) && ! is_main_query() ) ) {
			$disabled       = true;
			$disable_reason = __( 'Ads disabled in secondary queries via settings.', 'adpresso' );
		} elseif ( ( ! empty( Settings::get_setting( 'disable_rss' ) ) && is_feed() ) ) {
			$disabled       = true;
			$disable_reason = __( 'Ads disabled in RSS feeds via settings.', 'adpresso' );
		} elseif ( ! empty( Settings::get_setting( 'disable_rest' ) ) && Util::is_rest_request() ) {
			$disabled       = true;
			$disable_reason = __( 'Ads disabled for REST API requests via settings.', 'adpresso' );
		} elseif ( self::is_current_post_type_disabled( Settings::get_setting( 'disable_post_type' ) ?? [] ) ) {
			$disabled       = true;
			$disable_reason = __( 'Ads disabled for the current post type via settings.', 'adpresso' );
////		} elseif ( self::is_user_role_disabled( $settings['disable_for_roles_min'] ?? null ) ) {
////			$disabled  = true;
////			$disable_reason = __( 'Ads disabled for the current user role via settings.', 'adpresso' );
////		} elseif ( self::is_ip_disabled( $settings['disable_for_ips_list'] ?? '' ) ) {
////			$disabled  = true;
////			$disable_reason = __( 'Ads disabled for the current IP address via settings.', 'adpresso' );
//		} elseif ( ( ! empty( $settings['disable_for_bots'] ) && self::is_bot_request() ) ) {
//			$disabled  = true;
//			$disable_reason = __( 'Ads disabled for bots via settings.', 'adpresso' );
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
	 * Checks if the current post type is disabled based on the provided context and allowed types.
	 * If the current type is NOT in the whitelist, deactivate ads.
	 *
	 * @param array|string $allowed_types
	 *
	 * @return bool
	 */
	private static function is_current_post_type_disabled( array|string $allowed_types ): bool {
		if ( empty( $allowed_types ) ) {
			return true;
		}
		$post_type = Plugin::get()->context['post_type'];

		return ! in_array( $post_type, $allowed_types, true );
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

		if ( $global_checks['is_globally_disabled'] ) {
			if ( RuntimeDebugger::is_active() ) {
				$placements = adpresso_get_placement_repository()->get_all_basic();
				foreach ( $placements as $placement ) {
					RuntimeDebugger::add_log_entry( $placement['id'], [
						'name'        => $placement['name'],
						'type'        => $placement['type'],
						'output_mode' => 'skipped',
						'skip_reason' => $global_checks['global_disable_reason'],
						'item'        => null,
						'hook_fired'  => false,
						'public_id'   => null,
					] );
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
			self::maybe_execute_processor(); // Emergency-Call
		}

		return self::$processed_data ?? [];
	}

	/**
	 * Collects all JS configurations and passes them to wp_localise_script.
	 * Is triggered by the “wp_footer” hook.
	 */
	public static function localize_frontend_data(): void {
		// Guarantee that the processor has run before localizing data.
		self::maybe_execute_processor();

		$localize_data = [
			'frontendPrefix' => Settings::get_setting( 'frontend_prefix', Constants::DEFAULT_FRONTEND_PREFIX ),
			'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
			//			'conditionNonce' => wp_create_nonce( UserRoleConditionAjaxHandler::NONCE_ACTION ),
		];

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
		$localize_data = apply_filters( 'adpresso_data_for_js', array_merge( $localize_data, RuntimeDebugger::get_js_data() ) );

		if ( empty( $localize_data ) ) {
			return;
		}

		$target_handle = 'adpresso-main-frontend';
		if ( wp_script_is( $target_handle ) ) {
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
