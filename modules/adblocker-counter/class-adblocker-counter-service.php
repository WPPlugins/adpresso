<?php

namespace AdPresso\Modules\AdblockerCounter;

use AdPresso\Core\AdblockDetection;
use AdPresso\Core\Assets;
use AdPresso\Infrastructure\Settings;
use AdPresso\Infrastructure\Util;
use AdPresso\Modules\Tracking\TrackingStorage;
use Jaybizzle\CrawlerDetect\CrawlerDetect;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Adblocker Counter Service works with SessionStorage to count visitors with and without adblockers.
 */
class AdblockerCounterService {

	public const OPTION_BLOCKER     = 'ab_counter_blocker';
	public const OPTION_NON_BLOCKER = 'ab_counter_non_blocker';

	/**
	 * Initializes the Adblocker Counter Service.
	 * @return void
	 */
	public static function init(): void {
		add_action( 'rest_api_init', [ self::class, 'register_routes' ] );
		// Through the Assets catalogue, so the Asset Masking module masks it: a blocked counter misses exactly the visitors it counts.
		add_action( 'adpresso_register_assets', [ self::class, 'register_assets' ] );
		add_action( 'wp_enqueue_scripts', [ self::class, 'enqueue_scripts' ] );
		add_action( 'adpresso/settings/section/adblocker/before', [ self::class, 'show_adblocker_counter_stats' ] );
	}

	/**
	 * Registers the public REST route for the tracker.
	 */
	public static function register_routes(): void {
		register_rest_route( 'adpresso/v1', '/adblock-count', [
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => [ self::class, 'handle_adblock_status' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'is_blocked' => [
					'required' => true,
					'type'     => 'boolean',
				],
			],
		] );
	}

	/**
	 * Registers the counter script with the Assets catalogue.
	 *
	 * @param Assets $assets Asset catalogue.
	 *
	 * @return void
	 */
	public static function register_assets( Assets $assets ): void {
		$assets->register_script( 'adblocker-counter', 'modules/adblocker-counter/assets/js/adblocker-counter.js', [ 'adpresso-adblocker-check' ], true );
	}

	/**
	 * Enqueues the necessary scripts for the adblocker counter.
	 *
	 * @return void
	 */
	public static function enqueue_scripts(): void {
		AdblockDetection::enqueue();
		wp_enqueue_script( 'adpresso-adblocker-counter' );
		wp_localize_script( 'adpresso-adblocker-counter', 'adpresso_adblocker_counter_config', [
			'rest_url' => esc_url_raw( rest_url( 'adpresso/v1/adblock-count' ) ),
		] );
	}

	/**
	 * Handles the REST request to count adblocker status.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_adblock_status( WP_REST_Request $request ): WP_REST_Response {
		$crawler_detect = new CrawlerDetect();
		$user_agent     = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) );
		if ( $crawler_detect->isCrawler() || TrackingStorage::is_cache_bot( $user_agent ) ) {
			return rest_ensure_response( 'Bot skipped.' );
		}

		$is_blocked = $request->get_param( 'is_blocked' );

		$option = $is_blocked ? self::OPTION_BLOCKER : self::OPTION_NON_BLOCKER;
		$count  = (int) Settings::get_direct_option( $option, 0 );
		Settings::update_direct_option( $option, ++$count, 'absint' );

		return rest_ensure_response( 'Counted.' );
	}

	/**
	 * Displays the adblocker counter statistics in the admin area.
	 *
	 * @return void
	 */
	public static function show_adblocker_counter_stats(): void {
		$blocked    = Settings::get_direct_option( self::OPTION_BLOCKER, 0 );
		$unblocked  = Settings::get_direct_option( self::OPTION_NON_BLOCKER, 0 );
		$total      = $blocked + $unblocked;
		$percentage = $total > 0 ? round( ( $blocked / $total ) * 100, 2 ) : 0;
		?>
		<div class="adpresso-adblocker-counter">
			<div class="adpresso-adblocker-counter-metric">
				<div class="adpresso-adblocker-counter-number adpresso-text adpresso-color-primary">
					<?php printf( '%s', esc_html( Util::format_number_short_localized( absint( $unblocked ) ) ) ); ?>
				</div>
				<div class="adpresso-adblocker-counter-label">
					<?php echo wp_kses_post( __( 'Visitors <strong>without</strong> AdBlocker', 'adpresso' ) ); ?>
				</div>
			</div>
			<div class="adpresso-adblocker-counter-metric">
				<div class="adpresso-adblocker-counter-number adpresso-text adpresso-color-destructive">
					<?php printf( '%s', esc_html( Util::format_number_short_localized( absint( $blocked ) ) ) ); ?>
				</div>
				<div class="adpresso-adblocker-counter-label">
					<?php echo wp_kses_post( __( 'Visitors <strong>with</strong> AdBlocker', 'adpresso' ) ); ?>
				</div>
			</div>
			<div class="adpresso-adblocker-counter-metric">
				<div class="adpresso-adblocker-counter-number">
					<?php printf( '%s', esc_html( Util::round_smart_i18n( (float) $percentage ) ) ); ?>%
				</div>
				<div class="adpresso-adblocker-counter-label">
					<?php esc_html_e( 'AdBlocker Usage Rate', 'adpresso' ); ?>
				</div>
			</div>
		</div>
		<?php
	}
}
