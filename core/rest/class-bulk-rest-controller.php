<?php

namespace AdPresso\Core\Rest;

use AdPresso\Constants;
use WP_Error;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST API Controller for handling bulk actions on entities.
 */
class BulkActionsController {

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
		$post_types = [
			'ads'        => Constants::POST_TYPE_AD,
			'groups'     => Constants::POST_TYPE_GROUP,
			'placements' => Constants::POST_TYPE_PLACEMENT,
		];

		foreach ( $post_types as $key => $post_type ) {
			$rest_base = $key;

			register_rest_route( $this->namespace, '/' . $rest_base . '/bulk-trash', [
				[
					'methods'             => WP_REST_Server::CREATABLE, // = POST
					'callback'            => [ $this, 'bulk_trash_items' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => [
						'ids' => [
							'required'          => true,
							'type'              => 'array',
							'items'             => [ 'type' => 'integer' ],
							'validate_callback' => function( $param ) {
								return is_array( $param ) && ! empty( $param );
							},
							'sanitize_callback' => function( $param ) {
								return array_map( 'absint', $param );
							},
						],
					],
				],
			] );

			register_rest_route( $this->namespace, '/' . $rest_base . '/bulk-status', [
				[
					'methods'             => WP_REST_Server::CREATABLE, // = POST
					'callback'            => [ $this, 'bulk_update_status' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => [
						'ids'    => [
							'required'          => true,
							'type'              => 'array',
							'items'             => [ 'type' => 'integer' ],
							'validate_callback' => function( $param ) {
								return is_array( $param ) && ! empty( $param );
							},
							'sanitize_callback' => function( $param ) {
								return array_map( 'absint', $param );
							},
						],
						'status' => [
							'required'          => true,
							'type'              => 'string',
							'validate_callback' => function( $param ) {
								return in_array( $param, [ 'publish', 'draft', 'private', 'pending' ], true );
							},
						],
					],
				],
			] );

			register_rest_route( $this->namespace, '/(?P<entity_type>[a-z_]+)/empty-trash', [
				[
					'methods'             => WP_REST_Server::DELETABLE, // DELETE
					'callback'            => [ $this, 'empty_trash' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => [
						'entity_type' => [
							'required'          => true,
							'validate_callback' => function( $param ) use ( $post_types ) {
								return array_key_exists( $param, $post_types );
							},
						],
					],
				],
			] );
		}
	}

	/**
	 * General permission check for all bulk actions.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return bool|WP_Error
	 */
	public function permissions_check( WP_REST_Request $request ): bool|WP_Error {
		$nonce = $request->get_header( 'X-WP-Nonce' );

		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error(
				'rest_forbidden_nonce',
				'Nonce verification failed.',
				[ 'status' => 403 ]
			);
		}

		if ( ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error(
				'rest_forbidden_capability',
				__( 'You do not have permission to perform this action.', 'adpresso' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	/**
	 * Callback function to move multiple items to the trash.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public function bulk_trash_items( WP_REST_Request $request ): WP_REST_Response {
		$ids = $request->get_param( 'ids' );

		$trashed_ids = [];
		$failed_ids  = [];

		foreach ( $ids as $id ) {
			if ( current_user_can( 'delete_post', $id ) ) {
				$result = wp_trash_post( $id );
				if ( $result ) {
					$trashed_ids[] = $id;
				} else {
					$failed_ids[] = $id;
				}
			} else {
				$failed_ids[] = $id;
			}
		}

		if ( empty( $trashed_ids ) && ! empty( $failed_ids ) ) {
			return new WP_REST_Response( [ 'success' => false, 'failed' => $failed_ids, 'message' => 'Could not trash items. Permission denied or error.' ], 403 );
		}

		return new WP_REST_Response( [ 'success' => true, 'trashed' => $trashed_ids, 'failed' => $failed_ids ], 200 );
	}

	/**
	 * Callback function to update status of multiple items.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response
	 */
	public function bulk_update_status( WP_REST_Request $request ): WP_REST_Response {
		$ids    = $request->get_param( 'ids' );
		$status = $request->get_param( 'status' );

		$updated_ids = [];
		$failed_ids  = [];

		foreach ( $ids as $id ) {
			if ( current_user_can( 'edit_post', $id ) ) {
				$result = wp_update_post( [
					'ID'          => $id,
					'post_status' => $status,
				] );
				if ( $result ) {
					$updated_ids[] = $id;
				} else {
					$failed_ids[] = $id;
				}
			} else {
				$failed_ids[] = $id;
			}
		}

		if ( empty( $updated_ids ) && ! empty( $failed_ids ) ) {
			return new WP_REST_Response( [ 'success' => false, 'failed' => $failed_ids, 'message' => 'Could not update status. Permission denied or error.' ], 403 );
		}

		return new WP_REST_Response( [ 'success' => true, 'updated' => $updated_ids, 'failed' => $failed_ids ], 200 );
	}

	/**
	 * Callback function to permanently empty the trash for a specific entity type.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function empty_trash( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$entity_type_slug = $request->get_param( 'entity_type' );

		$post_types = [
			'ads'        => Constants::POST_TYPE_AD,
			'groups'     => Constants::POST_TYPE_GROUP,
			'placements' => Constants::POST_TYPE_PLACEMENT,
		];

		$post_type = $post_types[ $entity_type_slug ] ?? null;
		if ( ! $post_type ) {
			return new WP_Error( 'rest_invalid_type', 'Invalid entity type.', [ 'status' => 404 ] );
		}

		$query = new WP_Query( [
			'post_type'      => $post_type,
			'post_status'    => 'trash',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		] );

		if ( empty( $query->posts ) ) {
			return new WP_REST_Response( [ 'success' => true, 'deleted_count' => 0, 'message' => 'Trash was already empty.' ], 200 );
		}

		$count      = 0;
		$pt_obj     = get_post_type_object( $post_type );
		$delete_cap = $pt_obj->cap->delete_post ?? 'delete_post';

		foreach ( $query->posts as $post_id ) {
			if ( current_user_can( $delete_cap, $post_id ) ) {
				wp_delete_post( $post_id, true );
				$count++;
			}
		}

		return new WP_REST_Response( [
			'success'       => true,
			'deleted_count' => $count,
			'message'       => sprintf( '%d items permanently deleted.', $count ),
		], 200 );
	}
}
