<?php

namespace AdPresso\Modules\Tracking;

use AdPresso\Constants;
use AdPresso\Core\Assets;
use AdPresso\Frontend\FrontendHooks;
use AdPresso\Infrastructure\Settings;
use AdPresso\Infrastructure\Util;
use AdPresso\Modules\ModuleManager;
use AdPresso\Plugin;
use AdPresso\Runtime;
use WP_Screen;

defined( 'ABSPATH' ) || exit;

/**
 * Tracking Admin class.
 */
class TrackingAdmin {

	/** Unprefixed handle of the Pro statistics bundle. */
	private const PRO_STATS_SCRIPT = 'analytics-app-pro';

	private static ?self $instance        = null;
	private string       $stats_page_hook = '';

	/**
	 * Singleton pattern instantiation.
	 *
	 * @return self
	 */
	public static function get(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}

		return self::$instance;
	}

	/**
	 * Registers all necessary backend hooks for the tracking module.
	 *
	 * @return void
	 */
	public function hooks(): void {
//		add_filter( 'adpresso/ads/fields/base', function( $fields ) {
//			$fields[] = [
//				'id'            => 'link_cloaking',
//				'type'          => 'checkbox',
//				'label'         => __( 'Link Masking', 'adpresso' ),
//				'description'   => __( 'Whether to cloak the ad link using a custom URL.', 'adpresso' ),
//				'premium'       => true,
//				'sanitize_type' => 'uint',
//				'default'       => false,
//				'box'           => Ad_URL_Box::class,
//			];
//
//			return $fields;
//		} );

		// Initialize the REST controller
		$controller = new TrackingController();
		$controller->hooks();

		// Through the Assets catalogue, so the Asset Masking module can mask them like every other frontend script.
		add_action( 'adpresso_register_assets', [ $this, 'register_frontend_scripts' ] );
		// wp_footer:5 - after the_content (shortcode/block ads have rendered) and before Runtime::localize_frontend_data() at wp_footer:18.
		add_action( 'wp_footer', [ $this, 'enqueue_frontend_scripts' ], 5 );
		add_filter( 'adpresso_script_dependencies', [ $this, 'add_tracking_dependency' ], 10, 2 );
		add_action( 'admin_menu', [ $this, 'register_menu_page' ], PHP_INT_MAX - 1 );
		add_action( 'adpresso_load_rest_controllers', [ $this, 'register_rest_controllers' ] );
		add_action( 'current_screen', [ $this, 'redirect_to_default_view' ] );
	}

	/**
	 * Will be called at the plugin activation to create the database tables.
	 *
	 * @return void
	 */
	public static function activate(): void {
		global $wpdb;
		require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

		$charset_collate = $wpdb->get_charset_collate();

		// Table for aggregated stats.
		$stats_table = $wpdb->prefix . 'adpresso_stats';
		$sql_stats   = "CREATE TABLE {$stats_table} (
            stat_date DATE NOT NULL,
            ad_id BIGINT(20) UNSIGNED NOT NULL,
            group_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            placement_id BIGINT(20) UNSIGNED NOT NULL,
            impressions BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            clicks BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            impressions_av BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            campaign_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY  (stat_date, placement_id, group_id, ad_id, campaign_id)
        ) {$charset_collate};";
		dbDelta( $sql_stats );

		// Table for detailed click log (Pro)
		$clicks_log_table = $wpdb->prefix . 'adpresso_clicks_log';
		$sql_clicks_log   = "CREATE TABLE {$clicks_log_table} (
            log_id BIGINT(20) NOT NULL AUTO_INCREMENT,
            timestamp_utc DATETIME NOT NULL,
            ad_id BIGINT(20) UNSIGNED NOT NULL,
            group_id BIGINT(20) UNSIGNED NOT NULL,
            placement_id BIGINT(20) UNSIGNED NOT NULL,
            ip_hash VARCHAR(64) NOT NULL,
            user_agent TEXT,
            target_url TEXT,
            referrer_url TEXT,
            is_fraudulent TINYINT(1) NOT NULL DEFAULT 0,
            source VARCHAR(20) NOT NULL DEFAULT 'js',
            PRIMARY KEY  (log_id),
            INDEX idx_ad_id (ad_id),
            INDEX idx_timestamp (timestamp_utc)
        ) {$charset_collate};";
		dbDelta( $sql_clicks_log );
	}

	/**
	 * Register and initializes the tracking REST controllers.
	 *
	 * @return void
	 */
	public function register_rest_controllers(): void {
		$rest_controller = new AnalyticsController();
		$rest_controller->hooks();
	}

	/**
	 * Checks if a redirect to the default view should happen.
	 *
	 * @param WP_Screen $screen
	 *
	 * @return void
	 */
	public function redirect_to_default_view( WP_Screen $screen ): void {
		if ( ! $this->stats_page_hook || $screen->id !== $this->stats_page_hook ) {
			return;
		}

		// Check if the user called the page with parameters, e.g. bookmarks.
		// Only checked for presence/absence below, values are never processed - wp_unslash() is enough here.
		$query_params = wp_unslash( $_GET );
		unset( $query_params['page'], $query_params['message'], $query_params['updated'] );

		if ( ! empty( $query_params ) ) {
			// The user called a specific URL. Do nothing.
			return;
		}

		// The user called the "naked" page. Check for saved views.
		$user_id      = get_current_user_id();
		$saved_params = get_user_meta( $user_id, 'adpresso_stats_default_view', true );

		if ( ! empty( $saved_params ) && is_array( $saved_params ) ) {
			// We found a saved view. Redirect.
			$base_url     = admin_url( 'admin.php?page=adpresso-statistics' );
			$redirect_url = add_query_arg( $saved_params, $base_url );

			wp_safe_redirect( $redirect_url );
			exit;
		}
	}

	/**
	 * Add the tracking scripts as dependencies to the main frontend script.
	 * Makes sure that the tracking system was initialized before events will be fired.
	 *
	 * Misleading: only applies without the bundles (FrontendAssetBundles registers 'renderer', not 'rendering-pipeline'),
	 * and makes the core render chain depend on this module. To be replaced by event replay in the event bus (2.0).
	 *
	 * @param array  $deps   The current array of dependencies.
	 * @param string $handle The handle of the script that is getting registered.
	 *
	 * @return array The modified dependency array.
	 */
	public function add_tracking_dependency( array $deps, string $handle ): array {
		if ( $handle === 'rendering-pipeline' ) {
			$deps[] = 'adpresso-tracking';
			$deps[] = 'adpresso-tracking-impressions';
		}

		return $deps;
	}

	/**
	 * Registers the tracking scripts. Enqueue is deferred and conditional.
	 *
	 * @param Assets|null $assets Asset catalogue (hooked on adpresso_register_assets), default the singleton.
	 *
	 * @return void
	 */
	public function register_frontend_scripts( ?Assets $assets = null ): void {
		$assets = $assets ?? Assets::get();
		$assets->register_script( 'tracking', 'modules/tracking/assets/js/tracking.js', [ 'adpresso-core-events', 'adpresso-core-utils' ], true );
		$assets->register_script( 'tracking-impressions', 'modules/tracking/assets/js/impression-tracker.js', [ 'adpresso-tracking', 'adpresso-core-events' ], true );

		if ( Util::is_pro_active() ) {
			$assets->register_script( 'tracking-pro', 'pro/core/tracking/assets/js/impression-tracker-pro.js', [ 'adpresso-tracking' ], true );
			$assets->register_script( 'tracking-fallbacks', 'pro/core/tracking/assets/js/fallback-tracker.js', [ 'adpresso-tracking' ], true );
			$assets->register_script( 'tracking-external', 'pro/core/tracking/assets/js/external-tracking.js', [ 'adpresso-tracking' ], true );
		}
	}

	/**
	 * Whether an AdPresso ad is on the current page (published SSR/JS, or a block/shortcode virtual one). Tracking has nothing to do otherwise.
	 */
	private function page_has_an_ad(): bool {
		return ! empty( Runtime::get_processed_data() )
			|| FrontendHooks::has_rendered_output()
			|| wp_script_is( 'adpresso-placement-controller', 'enqueued' );
	}

	/**
	 * Enqueue frontend scripts for tracking - only on pages that show an AdPresso ad.
	 *
	 * @return void
	 */
	public function enqueue_frontend_scripts(): void {

		if ( ! $this->page_has_an_ad() ) {
			return;
		}

		$is_premium               = Util::is_pro_active();
		$activate_tracking        = Settings::get_setting( 'activate_tracking', [] );
		$local_tracking           = TrackingStorage::is_local_tracking_enabled( $activate_tracking );
		$active_view              = $is_premium && TrackingStorage::is_active_view_enabled( $activate_tracking );
		$external_tracking_config = [];

		if ( $is_premium ) {
			$external_settings = Settings::get_setting( 'activate_external', [] );

			if ( ! empty( $external_settings['external'] ) ) {

				// Matomo uses the site's own tracker (_paq); URL and site ID only when AdPresso should load it.
				if ( ! empty( $external_settings['matomo'] ) ) {
					$external_tracking_config['matomo'] = [
						'url'     => esc_url_raw( (string) Settings::get_setting( 'matomo_url', '' ) ),
						'site_id' => absint( Settings::get_setting( 'matomo_site_id', 0 ) ),
					];
				}

				// Mapping: Provider-Key => Settings-Key in the database.
				$providers = [
					'google_analytics' => 'analytics_ids',
				];

				foreach ( $providers as $provider_key => $setting_key ) {
					if ( ! empty( $external_settings[ $provider_key ] ) ) {
						$ids_string = Settings::get_setting( $setting_key, '' );

						if ( ! empty( $ids_string ) ) {
							$clean_array = array_filter( array_map( 'trim', explode( ',', $ids_string ) ) );

							if ( ! empty( $clean_array ) ) {
								$external_tracking_config[ $provider_key ] = [
									'ids' => array_values( $clean_array ),
								];

								if ( $provider_key === 'google_analytics' ) {
									$external_tracking_config['google_analytics']['events'] = [
										'impression'    => apply_filters( 'adpresso_tracking_google_analytics_event_impression', 'adpresso_impression' ),
										'impression_av' => apply_filters( 'adpresso_tracking_google_analytics_event_impression_av', 'adpresso_impression_av' ),
										'click'         => apply_filters( 'adpresso_tracking_google_analytics_event_click', 'adpresso_click' ),
									];
								}
							}
						}
					}
				}
			}

		}

		// Enqueued even with "Local" off: external providers (and other listeners) need its events.
		wp_enqueue_script( 'adpresso-tracking' );
		wp_enqueue_script( 'adpresso-tracking-impressions' );

		if ( $active_view ) {
			wp_enqueue_script( 'adpresso-tracking-pro' );
		}

		if ( $is_premium ) {
			// Fallback counters of the statistics: which fallback stood in, per placement and reason.
			wp_enqueue_script( 'adpresso-tracking-fallbacks' );
		}

		$privacy_active = ModuleManager::is_active( 'privacy' );

		if ( ! empty( $external_tracking_config ) ) {
			// With the Privacy module on, external providers wait for consent: load the manager also on pages with only SSR ads.
			$external = wp_scripts()->query( 'adpresso-tracking-external' );
			if ( $external && $privacy_active && wp_script_is( 'adpresso-privacy', 'registered' ) && ! in_array( 'adpresso-privacy', $external->deps, true ) ) {
				$external->deps[] = 'adpresso-privacy';
			}

			wp_enqueue_script( 'adpresso-tracking-external' );
		}

		$tracking_config = [
			'rest_url'          => esc_url_raw( rest_url( 'adpresso/v1/track' ) ),
			'prefix'            => Settings::get_setting( 'frontend_prefix', Constants::DEFAULT_FRONTEND_PREFIX ),
			'is_pro'            => $is_premium,
			// false: events still reach external providers, but are not sent to AdPresso's own statistics.
			'local'             => $local_tracking,
			'batch_time'        => 3000,
			// HTML5 ad frames below this path count only once loaded (whenAdLoaded()).
			'html5_path'        => '/' . Constants::HTML5_DIR . '/',
			'external_tracking' => $external_tracking_config,
			// Read by external-tracking.js: a missing privacy manager then means "no consent", not "module off".
			'privacy_active'    => $privacy_active,
			'active_view'       => [
				'enabled'   => $active_view,
				'threshold' => 0.5,
				'time'      => 1000,
			],
		];

		$fast_tracking_enabled = Util::is_fast_tracking_enabled();
		if ( $fast_tracking_enabled ) {
			$tracking_config['fast_track_url'] = ADPRESSO_BASE_URL . 'fast-track.php';
		}

		wp_localize_script( 'adpresso-tracking', 'adpressoTrackingConfig', $tracking_config );

		// Both kept in sync on every normal frontend page load, and read back via plain get_option().
		update_option( 'adpresso_fast_tracking_enabled', $fast_tracking_enabled ? '1' : '0', false );
		update_option( 'adpresso_track_premium', $is_premium ? '1' : '0', false );
	}

	/**
	 * Registers the statistics page in the AdPresso admin menu.
	 *
	 * @return void
	 */
	public function register_menu_page(): void {
		$this->stats_page_hook = add_submenu_page(
			Constants::ADPRESSO_SLUG,
			__( 'AdPresso Statistics', 'adpresso' ),
			__( 'Statistics', 'adpresso' ),
			adpresso_get_capability( 'view_analytics' ),
			'adpresso-statistics',
			[ $this, 'render_stats_page' ],
			20
		);
	}

	/**
	 * Renders the stats page and includes the React app for this site.
	 *
	 * @return void
	 */
	public function render_stats_page(): void {
		/** @var Assets $assets */
		$assets = Plugin::get()->globals[ Assets::class ];
		$script_handle = 'analytics-app';
		$assets->register_asset_from_manifest( 'modules/tracking/assets/build/', false, $this->get_stats_app_dependencies( $assets ), [], $script_handle );
		$script_handle = 'adpresso-'.$script_handle;

		wp_enqueue_script( $script_handle );
		wp_set_script_translations(
			$script_handle,
			'adpresso'
		);
		wp_enqueue_style( $script_handle );

		$user_id      = get_current_user_id();
		$default_view = get_user_meta( $user_id, 'adpresso_stats_default_view', true );

		$localise_array = [
			'restUrl'     => esc_url_raw( rest_url() ),
			'apiNonce'    => wp_create_nonce( 'wp_rest' ),
			'defaultView' => is_array( $default_view ) ? $default_view : null,
			'logoUrl'     => ADPRESSO_BASE_URL . 'admin/assets/img/adpresso-logo.svg',
			'dateFormat'  => get_option( 'date_format' ),
			'rowLimit'    => AnalyticsController::ENTITY_ROW_LIMIT,
			'timeFormat'  => get_option( 'time_format' ),
			// Stats days are site days: client-side range math must use this, never the browser's zone.
			'timezone'    => wp_timezone_string(),
			'isPro'       => Util::is_pro_active(),
			'pricingUrl'  => adpresso_fs()->get_upgrade_url(),
			'upgradeUrl'  => admin_url( 'admin.php?page=adpresso-pricing' ),
			'settingsUrl' => Util::get_settings_url( 'tracking' ),
		];

		wp_localize_script( $script_handle, 'adpressoAnalyticsData', $localise_array );

		// Create the HTML root element for the React script to hook in.
		echo '<div class="wrap" id="adpresso-analytics-app-root"></div>';
	}

	/**
	 * Script dependencies of the statistics app. With Pro active, this registers the Pro statistics
	 * bundle (compare mode) as one of them, so its wp.hooks filters exist before the app reads them.
	 *
	 * @param Assets $assets The assets service.
	 *
	 * @return string[]
	 */
	public function get_stats_app_dependencies( Assets $assets ): array {
		$dependencies = [ 'wp-element', 'wp-i18n', 'wp-api-fetch', 'wp-hooks' ];
		if ( ! Util::is_pro_active() ) {
			return $dependencies;
		}

		$pro_handle = 'adpresso-' . self::PRO_STATS_SCRIPT;
		$assets->register_asset_from_manifest( 'pro/admin/assets/tracking/build/', false, [ 'wp-hooks', 'wp-api-fetch' ], [], self::PRO_STATS_SCRIPT );
		if ( ! wp_script_is( $pro_handle, 'registered' ) ) {
			return $dependencies;
		}

		wp_set_script_translations( $pro_handle, 'adpresso' );
		if ( wp_style_is( $pro_handle, 'registered' ) ) {
			wp_enqueue_style( $pro_handle );
		}
		$dependencies[] = $pro_handle;

		return $dependencies;
	}
}
