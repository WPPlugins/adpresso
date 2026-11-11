<?php
/**
 * REST route of the AdSense delivery counters.
 *
 * @package AdPresso
 */

namespace AdPresso\Modules\Adsense;

use AdPresso\Modules\ModuleManager;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Route adpresso/v1/adsense/delivery: the frontend reports once per page view whether the AdSense code loaded and showed an ad.
 */
class AdSenseDeliveryController {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected string $namespace = 'adpresso/v1';

	/**
	 * Registers the WP hooks.
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/adsense/delivery',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handle_request' ],
				// Public beacon like the tracking endpoint; the same-host check lives in handle_request().
				'permission_callback' => '__return_true',
				'args'                => [
					'loaded'    => [ 'type' => 'boolean' ],
					'delivered' => [ 'type' => 'boolean' ],
				],
			]
		);
	}

	/**
	 * Counts the page view.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_request( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! ModuleManager::is_active( 'adsense' ) ) {
			return new WP_Error( 'rest_module_inactive', 'The AdSense module is off.', [ 'status' => 403 ] );
		}

		// Same-HOST check, not a full same-origin check (scheme/port aren't compared).
		$origin              = $request->get_header( 'origin' );
		$referer             = $request->get_header( 'referer' );
		$request_origin_host = $origin ? wp_parse_url( $origin, PHP_URL_HOST ) : ( $referer ? wp_parse_url( $referer, PHP_URL_HOST ) : '' );

		if ( wp_parse_url( home_url(), PHP_URL_HOST ) !== $request_origin_host ) {
			return new WP_Error( 'rest_forbidden_origin', 'Invalid request origin.', [ 'status' => 403 ] );
		}

		$loaded    = rest_sanitize_boolean( $request->get_param( 'loaded' ) );
		$delivered = $loaded && rest_sanitize_boolean( $request->get_param( 'delivered' ) );

		AdSenseDelivery::record(
			[
				'requested' => true,
				'loaded'    => $loaded,
				'delivered' => $delivered,
				'blocked'   => ! $loaded,
			]
		);

		return new WP_REST_Response( null, 204 );
	}
}
