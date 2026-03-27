<?php

namespace AdPresso\Core\Rest;

use AdPresso\Entities\Placement;
use AdPresso\Factories\PlacementFactory;
use AdPresso\Infrastructure\SvgLoader;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use AdPresso\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * REST API Controller for handling entity assignments.
 */
class AssignmentController {

	protected string $namespace = 'adpresso/v1';
	protected string $rest_base = 'assignments';

	public function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		// Endpoint for getting initial data for a specific ad
		register_rest_route( $this->namespace, '/' . $this->rest_base . '/ad/(?P<ad_id>[\d]+)', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_ad_assignments' ],
				'permission_callback' => [ $this, 'get_ad_assignments_permission_check' ],
				'args'                => [
					'ad_id' => [
						'validate_callback' => function( $param, $request, $key ) {
							return is_numeric( $param );
						},
						'required'          => true,
					],
				],
			],
		] );

		register_rest_route( $this->namespace, '/' . $this->rest_base . '/group/(?P<group_id>[\d]+)', [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_group_assignments' ],
				'permission_callback' => [ $this, 'get_group_assignments_permission_check' ],
				'args'                => [
					'group_id' => [
						'validate_callback' => function( $param ) {
							return is_numeric( $param );
						},
						'required'          => true,
					],
				],
			],
		] );
	}

	/**
	 * Permission check for the ad assignments endpoint.
	 */
	public function get_ad_assignments_permission_check( WP_REST_Request $request ): bool|\WP_Error {
		$ad_id = (int) $request->get_param( 'ad_id' );
		if ( $ad_id === 0 ) {
			return true;
		}
		if ( ! current_user_can( 'edit_post', $ad_id ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to view these assignments.', 'adpresso' ), [ 'status' => 403 ] );
		}

		return true;
	}

	/**
	 * Callback function to get all assignment data for a single ad.
	 */
	public function get_ad_assignments( WP_REST_Request $request ): WP_REST_Response {
		$ad_id = (int) $request->get_param( 'ad_id' );
		if ( $ad_id === 0 ) {
			return new WP_REST_Response( [], 200 );
		}

		$group_repository     = adpresso_get_group_repository();
		$placement_repository = adpresso_get_placement_repository();

		// 1. Get all available groups
		$all_groups = $group_repository->get_all();

		// 2. Get the IDs of groups this ad is assigned to
		$assigned_group_ids = $group_repository->find_by_contained_ad( $ad_id, [], true );

		// 3. Prepare the groups array for the response, adding the 'is_assigned_to_ad' flag
		$groups_response = [];
		foreach ( $all_groups as $group ) {
			$groups_response[] = [
				'id'                => $group->get_id(),
				'title'             => $group->get_title(),
				//				'placement_count'   => $placement_repository->count_placements_for_group( $group->get_id() ),
				'is_assigned_to_ad' => in_array( $group->get_id(), $assigned_group_ids, true ),
				'image'             => SvgLoader::get( ADPRESSO_ABSPATH . $group->get_image(), [ 'class' => 'adpresso-icon-main' ] ),
			];
		}

		// 4. Sort the groups: assigned groups first, then alphabetically by title
		usort( $groups_response, function( $a, $b ) {
			if ( $a['is_assigned_to_ad'] !== $b['is_assigned_to_ad'] ) {
				return $b['is_assigned_to_ad'] <=> $a['is_assigned_to_ad']; // true (1) comes before false (0)
			}

			return strcasecmp( $a['title'], $b['title'] ); // Secondary sort by title
		} );

		// 5. Get the placement IDs for the singular ad context
		$start                  = microtime( true );
		$placements             = $placement_repository->get_all( [ 'any' ], false );
		$assigned_placement_ids = $placement_repository->get_by_using_item( $ad_id, 'ad', [ 'any' ], true );
		$placements_response    = [];

		foreach ( $placements as $placement_id => $placement ) {
			$item                  = $placement->get_item();
			$placements_response[] = [
				'id'         => $placement_id,
				'title'      => $placement->get_title(),
				'type_label' => $placement->get_type_object() ? $placement->get_type_object()->get_title() : '',
				'item_id'    => $item ? $item->get_id() : 0,
				'image'      => $placement->get_image(),
			];
		}
		$end = microtime( true );
		usort( $placements_response, function( $a, $b ) use ( $assigned_placement_ids ) {
			$a_is_assigned = in_array( $a['id'], $assigned_placement_ids, true );
			$b_is_assigned = in_array( $b['id'], $assigned_placement_ids, true );

			if ( $a_is_assigned !== $b_is_assigned ) {
				return $b_is_assigned <=> $a_is_assigned; // true (1) kommt vor false (0)
			}

			return strcasecmp( $a['title'], $b['title'] ); // Zweite Sortierung nach Titel
		} );

		$response_data = [
			'groups'                  => $groups_response,
			'placements'              => $placements_response,
			'singular_ad_assignments' => [
				'placement_ids' => $assigned_placement_ids,
			],
			'total_time'              => ( $end - $start ) * 1000 . 'ms',
		];

		return new WP_REST_Response( $response_data, 200 );
	}

	/**
	 * Permission check für den Group-Assignments-Endpunkt.
	 */
	public function get_group_assignments_permission_check( WP_REST_Request $request ): bool|\WP_Error {
		$group_id = (int) $request->get_param( 'group_id' );
		if ( ! current_user_can( 'edit_post', $group_id ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to view these assignments.', 'adpresso' ), [ 'status' => 403 ] );
		}

		return true;
	}

	/**
	 * Callback-Funktion, um alle Zuweisungs-Daten für eine einzelne Gruppe zu holen.
	 */
	public function get_group_assignments( WP_REST_Request $request ): WP_REST_Response {
		$group_id = (int) $request->get_param( 'group_id' );

		$placement_repository = adpresso_get_placement_repository();

		$placements         = $placement_repository->get_all( [ 'any' ], false );
		$placements_response    = [];
		$assigned_placement_ids = $placement_repository->get_by_using_item( $group_id, 'group', [ 'any' ], true );

		foreach ( $placements as $placement_id => $placement ) {
			$item      = $placement->get_item();

			$placements_response[] = [
				'id'         => $placement_id,
				'title'      => $placement->get_title(),
				'type_label' => $placement->get_type_object() ? $placement->get_type_object()->get_title() : '',
				'item_id'    => $item ? $item->get_id() : 0, // Important for the replace logic
				'image'      => $placement->get_image(),
			];
		}

		// 4. Sortiere die Placements: zugewiesene zuerst, dann alphabetisch
		usort( $placements_response, function( $a, $b ) use ( $assigned_placement_ids ) {
			$a_is_assigned = in_array( $a['id'], $assigned_placement_ids, true );
			$b_is_assigned = in_array( $b['id'], $assigned_placement_ids, true );

			if ( $a_is_assigned !== $b_is_assigned ) {
				return $b_is_assigned <=> $a_is_assigned; // true (1) kommt vor false (0)
			}

			return strcasecmp( $a['title'], $b['title'] ); // Zweite Sortierung nach Titel
		} );

		$response_data = [
			'placements'             => $placements_response,
			'assigned_placement_ids' => $assigned_placement_ids,
		];

		return new WP_REST_Response( $response_data, 200 );
	}
}
