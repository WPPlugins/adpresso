<?php

namespace AdPresso\Core\Rest;

use AdPresso\Infrastructure\Util;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST API Controller for handling bulk actions on entities.
 */
class GeneralController {

	protected string $namespace = 'adpresso/v1';

	/**
	 * Registers the WP hooks.
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Registers the bulk routes for all CPTs.
	 */
	public function register_routes(): void {
		register_rest_route( 'adpresso/v1', '/counts', [
			[
				'methods'             => WP_REST_Server::READABLE, // GET
				'callback'            => [ $this, 'get_counts' ],
				'permission_callback' => function() {
					return current_user_can( adpresso_get_capability( 'edit_ad' ) );
				},
			],
		] );
	}

	/**
	 * Get the counts of all CPTs.
	 *
	 * @return WP_REST_Response
	 */
	public function get_counts(): WP_REST_Response {
		return new WP_REST_Response( Util::get_entity_status_counts(), 200 );
	}
}
