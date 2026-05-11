<?php

namespace AdPresso\Api;

use WP_Error;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use AdPresso\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the REST API request for extracting HTML5 ZIP files from the Media Library.
 */
class Html5ExtractController {

	/**
	 * Registers the WP hooks.
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Registers the necessary REST routes.
	 */
	public function register_routes(): void {
		register_rest_route( 'adpresso/v1', '/extract-html5', [
			'methods'             => WP_REST_Server::CREATABLE, // POST
			'callback'            => [ $this, 'extract_zip' ],
			'permission_callback' => function() {
				return current_user_can( 'upload_files' );
			},
		] );
	}

	/**
	 * Handles the extraction process.
	 *
	 * @param WP_REST_Request $request
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function extract_zip( WP_REST_Request $request ): WP_Error|WP_REST_Response {
		$attachment_id = $request->get_param( 'attachment_id' );

		if ( empty( $attachment_id ) ) {
			return new WP_Error( 'missing_id', __( 'Attachment ID is missing.', 'adpresso' ), [ 'status' => 400 ] );
		}

		$file_path = get_attached_file( $attachment_id );

		if ( ! $file_path || ! file_exists( $file_path ) ) {
			return new WP_Error( 'file_not_found', __( 'ZIP file not found on server.', 'adpresso' ), [ 'status' => 404 ] );
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		global $wp_filesystem;

		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['error'] ) ) {
			return new WP_Error( 'upload_error', $upload_dir['error'], [ 'status' => 500 ] );
		}

		$relative_base_dir = defined( 'AdPresso\Constants::HTML5_DIR' ) ? Constants::HTML5_DIR : 'adpresso-html5';
		$unique_dir_name   = 'ad_' . $attachment_id . '_' . time();
		$relative_path     = trailingslashit( $relative_base_dir ) . $unique_dir_name;
		$absolute_dir      = trailingslashit( $upload_dir['basedir'] ) . $relative_path;

		if ( ! $wp_filesystem->mkdir( $absolute_dir, FS_CHMOD_DIR ) ) {
			return new WP_Error( 'mkdir_failed', __( 'Could not create target directory.', 'adpresso' ), [ 'status' => 500 ] );
		}

		$result = unzip_file( $file_path, $absolute_dir );

		if ( $result === true ) {
			return new WP_REST_Response( [ 'directory' => $relative_path ], 200 );
		} else {
			$wp_filesystem->rmdir( $absolute_dir, true );
			$error_msg = is_wp_error( $result ) ? $result->get_error_message() : __( 'Failed to extract ZIP.', 'adpresso' );

			return new \WP_Error( 'extract_failed', $error_msg, [ 'status' => 500 ] );
		}
	}
}
