<?php

namespace AdPresso\Modules\Tracking;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST API Controller for receiving tracking data from the frontend.
 */
class TrackingController {

	/**
	 * The namespace for the REST API routes.
	 * @var string
	 */
	protected string $namespace = 'adpresso/v1';

	/**
	 * The base of the REST URL.
	 * @var string
	 */
	protected string $rest_base = 'track';

	/**
	 * Registers the necessary WordPress hooks.
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Registers the REST API routes for this controller.
	 */
	public function register_routes(): void {
		register_rest_route( $this->namespace, '/' . $this->rest_base, [
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handle_request' ],
				// Public beacon endpoint; the same-host check lives in handle_request().
				'permission_callback' => '__return_true',
			],
		] );
	}

	/**
	 * Handles the incoming batch of tracking events.
	 *
	 * @param WP_REST_Request $request The incoming request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_request( WP_REST_Request $request ): WP_REST_Response|WP_Error {

		// Same-HOST check, not a full same-origin check (scheme/port aren't compared).
		$origin              = $request->get_header( 'origin' );
		$referer             = $request->get_header( 'referer' );
		$home_url_parts      = wp_parse_url( home_url() );
		$request_origin_host = $origin ? wp_parse_url( $origin, PHP_URL_HOST ) : ( $referer ? wp_parse_url( $referer, PHP_URL_HOST ) : '' );

		if ( $request_origin_host !== $home_url_parts['host'] ) {
			return new WP_Error(
				'rest_forbidden_origin',
				'Invalid request origin.',
				[ 'status' => 403 ]
			);
		}

		$payload = $this->parse_request_payload( $request );

		$events = $payload['events'] ?? $payload;

		if ( ! is_array( $events ) || empty( $events ) ) {
			return new WP_REST_Response( null, 204 );
		}

		// Publicly reachable endpoint - guard against an oversized batch.
		if ( count( $events ) > TrackingStorage::MAX_EVENTS_PER_BATCH ) {
			return new WP_Error(
				'rest_too_many_events',
				'Too many events in a single batch.',
				[ 'status' => 413 ]
			);
		}

		$success = StatsManager::get_instance()->record_batch( $events );

		if ( $success ) {
			// Acknowledge receipt with a 202 Accepted status.
			return new WP_REST_Response( [ 'status' => 'accepted' ], 202 );
		}

		// If something went wrong in the StatsManager.
		return new WP_REST_Response( [ 'status' => 'error' ], 500 );
	}

	/**
	 * JSON/body parser for WP REST.
	 * Order:
	 * 1) get_json_params()
	 * 2) Parse raw body as JSON
	 * 3) Body parameters (x-www-form-urlencoded / multipart)
	 * 4) Query string in raw body (parse_str)
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return array
	 */
	public function parse_request_payload( WP_REST_Request $request ): array {
		// hard upper limit against misuse
		$raw = $request->get_body();
		if ( strlen( $raw ) > 256 * 1024 ) {
			return [];
		}

		// try to read WP JSON.
		$data = $request->get_json_params();
		if ( is_array( $data ) && $data ) {
			return $data;
		}

		// Raw body.
		if ( $raw !== '' ) {
			// Remove BOM.
			if ( strncmp( $raw, "\xEF\xBB\xBF", 3 ) === 0 ) {
				$raw = substr( $raw, 3 );
			}
			$tmp = json_decode( $raw, true );
			if ( json_last_error() === JSON_ERROR_NONE && is_array( $tmp ) ) {
				return $tmp;
			}
		}

		// Fallback to body params.
		$data = $request->get_body_params();
		if ( is_array( $data ) && $data ) {
			return $data;
		}

		// Some clients may send body string in the body.
		if ( $raw !== '' ) {
			parse_str( $raw, $tmp );
			if ( is_array( $tmp ) && $tmp ) {
				return $tmp;
			}
		}

		return [];
	}
}
