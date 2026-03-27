<?php

namespace AdPresso\Core\Rest;

use AdPresso\Constants;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST API Controller for handling bulk actions on entities.
 */
class GeneralController {

	protected string $namespace = 'adpresso/v1';

	/**
	 * Registriert die WordPress-Hooks.
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Registriert die Bulk-Routen für alle CPTs.
	 */
	public function register_routes(): void {
		register_rest_route( 'adpresso/v1', '/counts', [
			[
				'methods'             => WP_REST_Server::READABLE, // GET
				'callback'            => [ $this, 'get_counts' ],
				'permission_callback' => function() {
					return current_user_can( 'edit_posts' );
				},
			],
		] );
	}

	/**
	 * @return WP_REST_Response
	 */
	public function get_counts(): WP_REST_Response {
		$counts = [];

		// Mapping deiner Tabs zu Post Types
		$types = [
			'ads'        => Constants::POST_TYPE_AD,
			'groups'     => Constants::POST_TYPE_GROUP,
			'placements' => Constants::POST_TYPE_PLACEMENT,
		];

		foreach ( $types as $tab_key => $post_type ) {
			$post_type_counts = wp_count_posts( $post_type );
			// Total berechnen (Publish + Draft + Pending + Private + Future)
			$total = (int) $post_type_counts->publish + (int) $post_type_counts->draft + (int) $post_type_counts->pending + (int) $post_type_counts->private + (int) $post_type_counts->future;

			$counts[ $tab_key ] = [
				'total' => $total,
				'trash' => (int) $post_type_counts->trash,
			];
		}

		return new WP_REST_Response( $counts, 200 );
	}
}
