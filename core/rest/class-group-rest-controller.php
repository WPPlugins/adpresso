<?php

namespace AdPresso\Core\Rest;

use AdPresso\Constants;
use AdPresso\Entities\Group;
use WP_Error;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST API Controller for the Group entity.
 */
final class GroupController extends AbstractEntityController {

	/**
	 * The base of this controller's route.
	 * @var string
	 */
	protected string $rest_base = 'groups';

	/**
	 * The WordPress post type this controller manages.
	 * @var string
	 */
	protected string $post_type = Constants::POST_TYPE_GROUP;

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct();
	}

	public function get_items_permissions_check( WP_REST_Request $request ): bool {
		return current_user_can( adpresso_get_capability( 'edit_group' ) );
	}

	public function get_item_permissions_check( WP_REST_Request $request ): bool {
		return current_user_can( 'edit_post', (int) $request['id'] );
	}

	public function create_item_permissions_check( WP_REST_Request $request ): bool {
		$post_type_object = get_post_type_object( $this->post_type );
		return $post_type_object && current_user_can( $post_type_object->cap->create_posts );
	}

	public function update_item_permissions_check( WP_REST_Request $request ): bool {
		return current_user_can( 'edit_post', (int) $request['id'] );
	}

	public function delete_item_permissions_check( WP_REST_Request $request ): bool {
		return current_user_can( 'delete_post', (int) $request['id'] );
	}

	// Main Callback Methods ---

	/**
	 * Retrieves a collection of groups.
	 */
	public function get_items( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		// Caching logic can be added here later (Transients)
		$query_args = $this->build_query_args( $request );
		$query      = new WP_Query( $query_args );

		if ( ! $query->have_posts() ) {
			return new WP_REST_Response( [], 200, [
				'X-WP-Total'      => 0,
				'X-WP-TotalPages' => 0,
			] );
		}

		_prime_post_caches( wp_list_pluck( $query->posts, 'ID' ), false, true );

		$group_repository = adpresso_get_group_repository();
		$items            = [];
		foreach ( $query->posts as $post ) {
			// TODO: if we set process_data flag to false, conditions won't be summarized.
			$group = $group_repository->get( $post->ID, true );
			if ( $group ) {
				// condition_builder_data/edit_ui_sections are only needed by the edit modal (get_item()), not the list.
				$items[] = $group->prepare_for_rest_response( false );
			}
		}

		return new WP_REST_Response( $items, 200, [
			'X-WP-Total'      => $query->found_posts,
			'X-WP-TotalPages' => $query->max_num_pages,
		] );
	}

	/**
	 * Retrieves a single group.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$group = adpresso_get_group_repository()->get( (int) $request['id'] );
		if ( ! $group ) {
			return new WP_Error( 'rest_not_found', __( 'Group not found.', 'adpresso' ), [ 'status' => 404 ] );
		}
		return new WP_REST_Response( $group->prepare_for_rest_response(), 200 );
	}

	/**
	 * Creates a single group.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$group = new Group( null );

		$saved_group = adpresso_get_group_repository()->save( $group, $request->get_params() );

		if ( ! $saved_group ) {
			return new WP_Error( 'rest_cannot_create', __( 'Failed to create group.', 'adpresso' ), [ 'status' => 500 ] );
		}

		$response = new WP_REST_Response( $saved_group->prepare_for_rest_response(), 201 );
		$response->header( 'Location', rest_url( sprintf( '%s/%s/%d', $this->namespace, $this->rest_base, $saved_group->get_id() ) ) );
		return $response;
	}

	/**
	 * Updates a single group.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$group = adpresso_get_group_repository()->get( (int) $request['id'] );
		if ( ! $group ) {
			return new WP_Error( 'rest_not_found', __( 'Group not found.', 'adpresso' ), [ 'status' => 404 ] );
		}

		$saved_group = adpresso_get_group_repository()->save( $group, $request->get_params() );

		if ( ! $saved_group ) {
			return new WP_Error( 'rest_cannot_update', __( 'Failed to update group.', 'adpresso' ), [ 'status' => 500 ] );
		}

		return new WP_REST_Response( $saved_group->prepare_for_rest_response(), 200 );
	}

	/**
	 * Deletes a single group.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$group = adpresso_get_group_repository()->get( (int) $request['id'] );
		if ( ! $group ) {
			return new WP_Error( 'rest_not_found', __( 'Group not found.', 'adpresso' ), [ 'status' => 404 ] );
		}

		$previous_data = $group->prepare_for_rest_response();
		$force         = (bool) $request['force'];

		// Same answer as WP core's posts endpoint: trashing twice is a client error, not a server failure.
		if ( ! $force && get_post_status( $group->get_id() ) === 'trash' ) {
			return new WP_Error( 'rest_already_trashed', __( 'The group has already been moved to the trash.', 'adpresso' ), [ 'status' => 410 ] );
		}

		$result = adpresso_get_group_repository()->delete( $group, $force );

		if ( ! $result ) {
			return new WP_Error( 'rest_cannot_delete', __( 'Failed to delete group.', 'adpresso' ), [ 'status' => 500 ] );
		}

		return new WP_REST_Response( [ 'deleted' => true, 'previous' => $previous_data ], 200 );
	}

	// Schema and Parameter methods ---

	/**
	 * Collection parameters for the Group entity.
	 *
	 * @return array
	 */
	protected function get_collection_params(): array {
		return [
			'page'     => [ 'type' => 'integer', 'default' => 1, 'sanitize_callback' => 'absint' ],
			'per_page' => [ 'type' => 'integer', 'default' => 100, 'sanitize_callback' => 'absint' ],
			'orderby'  => [ 'type' => 'string', 'default' => 'date', 'sanitize_callback' => 'sanitize_key' ],
			'order'    => [ 'type' => 'string', 'default' => 'desc', 'enum' => [ 'asc', 'desc' ] ],
			's'        => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
			'filters'  => [ 'type' => 'object' ],
		];
	}

	/**
	 * Get the endpoint args for the Group entity.
	 *
	 * @param string $method
	 *
	 * @return array
	 */
	protected function get_endpoint_args_for_item_schema( string $method ): array {
		return [
			'title'     => [
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'required'          => $method === WP_REST_Server::CREATABLE,
			],
			'status'    => [ 'type' => 'string', 'enum' => [ 'publish', 'draft', 'pending', 'private' ] ],
			'meta_data' => [ 'type' => 'object' ],
		];
	}

	/**
	 * Builds query args by delegating to the QueryHandlerRegistry.
	 * This method is now part of the abstract controller.
	 */
	protected function build_query_args( WP_REST_Request $request ): array {
		return parent::build_query_args( $request );
	}
}
