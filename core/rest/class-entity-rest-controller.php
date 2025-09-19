<?php

namespace AdPresso\Core\Rest;

use AdPresso\Conditions\ConditionHelper;
use AdPresso\Core\Rest\Handlers\QueryHandlerRegistry;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use AdPresso\Constants;
use AdPresso\Entities\Ad;
use AdPresso\Entities\Placement;

defined( 'ABSPATH' ) || exit;

/**
 * REST API Controller for fetching Ad, Group, and Placement entities.
 *
 */
class EntityController {

	protected string $namespace = 'adpresso/v1';
	protected string $rest_base = 'entities';

	/**
	 * The registry for all query handlers.
	 * @var QueryHandlerRegistry
	 */
	private QueryHandlerRegistry $query_handler_registry;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->query_handler_registry = QueryHandlerRegistry::get_instance();
		$this->register_default_handlers();

		/**
		 * Allows themes and plugins to register their own custom query handlers.
		 *
		 * @param QueryHandlerRegistry $registry The registry instance.
		 */
		apply_filters( 'adpresso_register_query_handlers', $this->query_handler_registry );
	}

	/**
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
		add_action( 'save_post', [ $this, 'clear_transient_cache_on_update' ], 10, 2 );
	}

	/**
	 * Registers the REST API routes for this controller.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route( $this->namespace, '/' . $this->rest_base, [
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_items' ],
				'permission_callback' => [ $this, 'get_items_permissions_check' ],
				'args'                => $this->get_collection_params(),
			],
		] );
	}

	/**
	 * Registers the default handlers for core filtering and sorting capabilities.
	 * Add-ons can register their own handlers via the 'adpresso_register_query_handlers' filter.
	 */
	private function register_default_handlers(): void {
		// --- Filter Handlers ---
		$this->query_handler_registry->register( new Handlers\PostStatusQueryHandler() );
		$this->query_handler_registry->register( new Handlers\AuthorQueryHandler() );
		$this->query_handler_registry->register( new Handlers\IdQueryHandler() );

		$sort_map = apply_filters( 'adpresso_rest_sortable_columns_map', [
			// Simple column sorts
			'id'            => 'ID',
			'title'         => 'title',
			'name'          => 'title',
			'date'          => 'date',
			'date_modified' => 'modified',
			'author'        => 'author',
			'conditions' => [
				'meta_key'  => Constants::META_PREFIX . 'conditions_tree',
				'orderby'   => 'meta_value',
			],
			'preview' => [
				'meta_key'  => Constants::META_PREFIX . 'image_id',
				'orderby'   => 'meta_value_num',
			],
		] );

		$this->query_handler_registry->register( new Handlers\SortQueryHandler( $sort_map ) );
	}

	/**
	 * Checks if the user is allowed to access the items.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return bool|\WP_Error
	 */
	public function get_items_permissions_check( WP_REST_Request $request ): bool|\WP_Error {
		// Check if the user has a general capability to view these types of posts.
		if ( ! current_user_can( 'edit_posts' ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to access these items.', 'adpresso' ), [ 'status' => 403 ] );
		}
		return true;
	}

	/**
	 * Get a collection of entities (Ads, Groups, Placements).
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|\WP_Error
	 */
	public function get_items( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$cache_key   = 'adpresso_entities_' . md5( wp_json_encode( $request->get_params() ) );
		$cached_data = get_transient( $cache_key );

		// TODO: enable cache again.
		if ( false && false !== $cached_data && is_array( $cached_data ) ) {
			$response = new WP_REST_Response( $cached_data['items'], 200 );
			$response->header( 'X-WP-Total', $cached_data['total_items'] );
			$response->header( 'X-WP-TotalPages', $cached_data['total_pages'] );
			return $response;
		}

		$query_args = $this->build_query_args( $request );
//		echo '<pre>' . var_dump( $query_args ) . '</pre>';exit( 1 );
		$query      = new WP_Query( $query_args );

		if ( ! $query->have_posts() ) {
			$response = new WP_REST_Response( [], 200 );
			$response->header( 'X-WP-Total', 0 );
			$response->header( 'X-WP-TotalPages', 0 );
			set_transient( $cache_key, [ 'items' => [], 'total_items' => 0, 'total_pages' => 0 ], 15 * MINUTE_IN_SECONDS );
			return $response;
		}

		$items = [];
		foreach ( $query->posts as $post ) {
			$items[] = $this->prepare_item_for_response( $post, $request );
		}

		$response = new WP_REST_Response( $items, 200 );
		$response->header( 'X-WP-Total', $query->found_posts );
		$response->header( 'X-WP-TotalPages', $query->max_num_pages );

		$data_to_cache = [
			'items'       => $items,
			'total_items' => $query->found_posts,
			'total_pages' => $query->max_num_pages,
		];
		set_transient( $cache_key, $data_to_cache, 15 * MINUTE_IN_SECONDS );

		return $response;
	}

	/**
	 * Builds the WP_Query arguments from the REST request parameters
	 * by delegating to the registered Query Handlers.
	 *
	 * @param WP_REST_Request $request The request object.
	 *
	 * @return array The arguments for WP_Query.
	 */
	protected function build_query_args( WP_REST_Request $request ): array {
		$params            = $request->get_params();
		$entity_type       = $params['entity_type'];
		$args              = [
			'post_status'    => 'any',
			'posts_per_page' => $params['per_page'],
			'paged'          => $params['page'],
			'order'          => ( strtolower( $params['order'] ) === 'asc' ) ? 'ASC' : 'DESC',
		];
		$entity_type_map   = [
			'ads'        => Constants::POST_TYPE_AD,
			'groups'     => Constants::POST_TYPE_GROUP,
			'placements' => Constants::POST_TYPE_PLACEMENT,
		];
		$args['post_type'] = $entity_type_map[ $entity_type ] ?? array_values( $entity_type_map );

		// --- Apply Sorting ---
		$orderby_key = $params['orderby'];
		// Find the responsible handler for 'orderby' and let it apply its logic.
		$sort_handler = $this->query_handler_registry->find( 'orderby', $entity_type );
		if ( $sort_handler ) {
			$args = $sort_handler->apply( $args, $orderby_key, $entity_type );
		} else {
			$args['orderby'] = 'date';
		}

		// --- Apply Search Term (if present) ---
		if ( ! empty( $params['s'] ) ) {
			$args['s'] = $params['s'];
		}

		// --- Apply Filters ---
		$filters = $params['filters'] ?? [];
		foreach ( $filters as $filter_key => $filter_value ) {
			if ( empty( $filter_value ) ) {
				continue;
			}

			// Find the responsible handler for the current filter key.
			$filter_handler = $this->query_handler_registry->find( (string) $filter_key, $entity_type );

			if ( $filter_handler ) {
				$args = $filter_handler->apply( $args, $filter_value, $entity_type );
			}
		}

		return $args;
	}

	/**
	 * Prepares a single item for the API response by fetching the processed Entity object.
	 *
	 * @param \WP_Post        $post
	 * @param WP_REST_Request $request
	 *
	 * @return array
	 */
	protected function prepare_item_for_response( \WP_Post $post, WP_REST_Request $request ): array {
		$entity = null;
		switch ( $post->post_type ) {
			case Constants::POST_TYPE_AD:
				$entity = adpresso_get_ad_repository()->get( $post->ID );
				break;
			case Constants::POST_TYPE_GROUP:
				$entity = adpresso_get_group_repository()->get( $post->ID );
				break;
			case Constants::POST_TYPE_PLACEMENT:
				$entity = adpresso_get_placement_repository()->get( $post->ID );
				break;
		}

		if ( ! $entity ) {
			return [ 'id' => $post->ID, 'title' => $post->post_title, 'error' => 'Could not load entity object.' ];
		}
		$id              = $entity->get_id();
		$conditions_tree = json_decode( $entity->conditions_json, true );
		if ( json_last_error() === JSON_ERROR_NONE && is_array( $conditions_tree ) && ! empty( $conditions_tree['groups'] ) ) {
			$conditions = ConditionHelper::summarize_conditions_recursive( $conditions_tree );
		}

		$type_object = $entity->get_type_object();
		$type_label  = '';
		$type_image  = '';
		if ( $entity instanceof Placement || $entity instanceof Ad ) {
			$type_label = $type_object ? $type_object->get_title() : '';
			$type_image = $type_object ? $type_object->get_image() : '';
		}

		if ( $entity instanceof Ad ) {
			$placements = $entity->get_used_in_format( adpresso_get_placement_repository()->get_by_using_ad( $id ) );
			$groups     = $entity->get_used_in_format( adpresso_get_group_repository()->find_by_contained_ad( $id ) );
		}

		return [
			'id'            => $id,
			'title'         => esc_html( $entity->get_title() ),
			'image'         => esc_html( $type_image ),
			'status'        => $post->post_status,
			'date_modified' => mysql2date( 'Y/m/d', $post->post_modified ),
			'author'        => esc_html( get_the_author_meta( 'display_name', $post->post_author ) ),
			'edit_link'     => esc_url_raw( html_entity_decode( get_edit_post_link( $id, 'raw' ) ) ),
			'type'          => esc_html( $type_label ),
			'conditions'    => $conditions ?? [],
			'used_in'       => [ 'placements' => $placements ?? [], 'groups' => $groups ?? [] ],
			'preview'       => $entity instanceof Ad && $entity->get_type() === 'image' ? esc_url_raw( wp_get_attachment_image_url( $entity->get_meta( Constants::META_PREFIX . 'image_id' ), 'thumbnail' ) ) : null,
		];
	}

	/**
	 * Defines the acceptable parameters for the collection endpoint.
	 *
	 * @return array[]
	 */
	public function get_collection_params(): array {
		$params = [
			'entity_type' => [ 'required' => true, 'type' => 'string', 'enum' => [ 'ads', 'groups', 'placements' ] ],
			'page'        => [ 'required' => false, 'type' => 'integer', 'default' => 1, 'sanitize_callback' => 'absint' ],
			'per_page'    => [ 'required' => false, 'type' => 'integer', 'default' => 20, 'sanitize_callback' => 'absint' ],
			'orderby'     => [ 'required' => false, 'type' => 'string', 'default' => 'date', 'sanitize_callback' => 'sanitize_key' ],
			'order'       => [ 'required' => false, 'type' => 'string', 'default' => 'desc', 'enum' => [ 'asc', 'desc' ] ],
			's'           => [ 'required' => false, 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
			'filters'     => [ 'required' => false, 'type' => 'object' ],
		];

		return apply_filters( 'adpresso_entities_collection_params', $params );
	}

	/**
	 * Clears all related transients when a post is saved or deleted.
	 *
	 * @param int      $post_id
	 * @param \WP_Post $post
	 *
	 * @return void
	 */
	public function clear_transient_cache_on_update( int $post_id, \WP_Post $post ): void {
		$relevant_post_types = [
			Constants::POST_TYPE_AD,
			Constants::POST_TYPE_GROUP,
			Constants::POST_TYPE_PLACEMENT,
		];
		if ( in_array( $post->post_type, $relevant_post_types, true ) ) {
			global $wpdb;
			$prefix = '_transient_adpresso_entities_';
			$sql    = $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' );
			$wpdb->query( $sql );
		}
	}
}
