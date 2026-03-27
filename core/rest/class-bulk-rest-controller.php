<?php

namespace AdPresso\Core\Rest;

use AdPresso\Constants;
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
	 * Registriert die WordPress-Hooks.
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Registriert die Bulk-Routen für alle CPTs.
	 */
	public function register_routes(): void {
		// Hole die REST-Basis-Slugs für deine Post-Typen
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

			register_rest_route( $this->namespace, '/(?P<entity_type>[a-z_]+)/empty-trash', [
				[
					'methods'             => WP_REST_Server::DELETABLE, // DELETE
					'callback'            => [ $this, 'empty_trash' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => [
						'entity_type' => [
							'required'          => true,
							'validate_callback' => function( $param ) use ( $post_types ) {
								// Prüfen, ob der Slug (z.B. 'ads') gültig ist
								return array_key_exists( $param, $post_types );
							},
						],
					],
				],
			] );
		}
	}

	/**
	 * Allgemeine Berechtigungsprüfung für Bulk-Aktionen.
	 * Dein React-Code sendet den 'wp_rest'-Nonce.
	 */
	public function permissions_check( WP_REST_Request $request ): bool|\WP_Error {
		$nonce = $request->get_header( 'X-WP-Nonce' );

		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new \WP_Error(
				'rest_forbidden_nonce',
				__( 'Nonce verification failed. Security check.', 'adpresso' ),
				[ 'status' => 403 ]
			);
		}

		// Wir prüfen die Berechtigung für *jedes einzelne Item* im Callback,
		// aber ein Basis-Check ist hier sinnvoll.
		if ( ! current_user_can( 'edit_posts' ) ) {
			return new \WP_Error(
				'rest_forbidden_capability',
				__( 'You do not have permission to perform this action.', 'adpresso' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	/**
	 * Callback-Funktion zum Verschieben mehrerer Items in den Papierkorb.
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

		// Erfolgreiche Antwort. Dein React-Code erwartet kein
		// spezielles Datenobjekt, sondern nur einen 200 OK Status.
		return new WP_REST_Response( [ 'success' => true, 'trashed' => $trashed_ids, 'failed' => $failed_ids ], 200 );
	}

	/**
	 * NEU: Callback zum dauerhaften Leeren des Papierkorbs für einen Typ.
	 */
	public function empty_trash( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$entity_type_slug = $request->get_param( 'entity_type' );

		// Mapping Array (Wiederverwendung oder zentral auslagern)
		$post_types = [
			'ads'        => Constants::POST_TYPE_AD,
			'groups'     => Constants::POST_TYPE_GROUP,
			'placements' => Constants::POST_TYPE_PLACEMENT,
		];

		$post_type = $post_types[ $entity_type_slug ] ?? null;
		if ( ! $post_type ) {
			return new \WP_Error( 'rest_invalid_type', 'Invalid entity type.', [ 'status' => 404 ] );
		}

		// 1. Alle Posts im Trash suchen
		$query = new WP_Query( [
			'post_type'      => $post_type,
			'post_status'    => 'trash',
			'posts_per_page' => -1,   // Alles holen
			'fields'         => 'ids', // Nur IDs für Performance
		] );

		if ( empty( $query->posts ) ) {
			return new WP_REST_Response( [ 'success' => true, 'deleted_count' => 0, 'message' => 'Trash was already empty.' ], 200 );
		}

		$count      = 0;
		$pt_obj     = get_post_type_object( $post_type );
		$delete_cap = $pt_obj->cap->delete_post ?? 'delete_post';

		// 2. Löschen (Force Delete = true)
		foreach ( $query->posts as $post_id ) {
			// WICHTIG: Manuelle Prüfung für jeden Post, da User evtl. nicht alles löschen darf
			if ( current_user_can( $delete_cap, $post_id ) ) {
				// true = Endgültig löschen (bypass trash)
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
