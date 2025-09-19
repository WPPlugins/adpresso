<?php

namespace AdPresso\Core\Rest;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_User_Query;

defined( 'ABSPATH' ) || exit;

/**
 * REST API Controller for fetching options for searchable filter dropdowns.
 * This provides a performant way to search through large datasets like users.
 */
class FilterOptionsController {

	protected string $namespace = 'adpresso/v1';
	protected string $rest_base = 'filter-options';

	/**
	 * Registers all necessary hooks.
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Registers the routes for the controller.
	 * The route will be dynamic to support different option types (e.g., users, tags).
	 * Example route: /adpresso/v1/filter-options/users?search=steph
	 */
	public function register_routes(): void {
		register_rest_route( $this->namespace, '/' . $this->rest_base . '/(?P<type>[\w-]+)', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_options' ],
				'permission_callback' => [ $this, 'get_items_permissions_check' ],
				'args'                => [
					'type'    => [
						'description' => 'The type of options to fetch.',
						'type'        => 'string',
						'required'    => true,
					],
					'search'  => [
						'description' => 'Limit results to those matching a string.',
						'type'        => 'string',
					],
					'include' => [
						'description' => 'Ensure specific IDs are included in the results (e.g., for already selected items).',
						'type'        => 'array',
						'items'       => [ 'type' => 'integer' ],
					],
				],
			],
		] );
	}

	/**
	 * Permission check for the endpoint.
	 */
	public function get_items_permissions_check( WP_REST_Request $request ): bool {
		$post_id = (int) $request['id'];
		return current_user_can( 'edit_posts', $post_id );
	}

	/**
	 * Main callback to fetch and return options based on the type.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public function get_options( WP_REST_Request $request ): WP_REST_Response {
		$type        = $request->get_param( 'type' );
		$search      = $request->get_param( 'search' );
		$include_ids = $request->get_param( 'include' );

		$options = [];

		switch ( $type ) {
			case 'users':
			case 'authors':
				$options = $this->search_users( $search, $include_ids );
				break;
		}

		return new WP_REST_Response( $options, 200 );
	}

	/**
	 * Searches for users and formats them for a select control.
	 *
	 * @param string|null $search      The search term.
	 * @param array|null  $include_ids An array of user IDs to ensure are included.
	 *
	 * @return array
	 */
	private function search_users( ?string $search, ?array $include_ids ): array {
		$query_args = [
			'number' => 20, // Limit the number of results per search
			'fields' => [ 'ID', 'display_name' ],
		];

		if ( ! empty( $search ) ) {
			// Search in multiple fields for better results
			$query_args['search']         = '*' . esc_sql( $search ) . '*';
			$query_args['search_columns'] = [
				'ID',
				'user_login',
				'user_nicename',
				'user_email',
				'display_name',
			];
		}

		// If specific IDs should be included (e.g., to show already selected authors)
		if ( ! empty( $include_ids ) ) {
			$query_args['include'] = array_map( 'intval', $include_ids );
			// If we are including specific IDs, we probably don't want to limit by search term
			// unless the user is actively typing. This logic can be refined.
			if ( empty( $search ) ) {
				unset( $query_args['search'] );
			}
		}

		$user_query = new WP_User_Query( $query_args );
		$users      = $user_query->get_results();

		$formatted_options = [];
		if ( ! empty( $users ) ) {
			foreach ( $users as $user ) {
				$formatted_options[] = [
					'value' => (string) $user->ID,
					'label' => $user->display_name,
				];
			}
		}

		return $formatted_options;
	}
}
