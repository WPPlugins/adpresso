<?php

namespace AdPresso\Admin\Ajax;

use AdPresso\Infrastructure\Params;
use ZipArchive;
use AdPresso\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the AJAX request for uploading and extracting HTML5 ZIP files.
 */
class Html5UploadHandler {

	/**
	 * Registers the necessary AJAX hooks.
	 * Diese Methode wird von der Plugin-Hauptklasse über $this->hook() aufgerufen.
	 */
	public function hooks(): void {
		add_action( 'wp_ajax_adpresso_extract_html5_zip', [ $this, 'handle_upload' ] );
	}

	/**
	 * Handles the actual AJAX request.
	 * Validates nonce, downloads the ZIP, extracts it, and returns the relative directory path.
	 */
	public function handle_upload(): void {
		if ( ! check_ajax_referer( 'adpresso_html5_upload', 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security check failed.', 'adpresso' ) ], 403 );
		}

		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to upload files.', 'adpresso' ) ], 403 );
		}
		$zip_url = Params::post()->getUrl( 'zip_url' );
		if ( empty( $zip_url ) ) {
			wp_send_json_error( [ 'message' => __( 'ZIP URL missing.', 'adpresso' ) ], 400 );
		}

		$zip_url   = esc_url_raw( $zip_url );
		$temp_path = download_url( $zip_url );
		require_once ABSPATH . 'wp-admin/includes/file.php';

		if ( is_wp_error( $temp_path ) ) {
			wp_send_json_error( [
				'message' => __( 'Download failed:', 'adpresso' ) . ' ' . $temp_path->get_error_message(),
			], 500 );
		}

		if ( ! WP_Filesystem() ) {
			wp_delete_file( $temp_path );
			wp_send_json_error( [ 'message' => __( 'Could not initialize Filesystem.', 'adpresso' ) ], 500 );
		}
		global $wp_filesystem;

		$upload_dir = wp_upload_dir();
		if ( $upload_dir['error'] ) {
			wp_delete_file( $temp_path );
			wp_send_json_error( [ 'message' => __( 'Could not get upload directory:', 'adpresso' ) . ' ' . $upload_dir['error'] ], 500 );
		}

		$relative_base_dir = defined( 'AdPresso\Constants::HTML5_DIR' ) ? Constants::HTML5_DIR : 'adpresso-html5';
		$unique_dir_name   = 'ad_' . uniqid() . '_' . time();
		$relative_path     = trailingslashit( $relative_base_dir ) . $unique_dir_name;
		$absolute_dir      = trailingslashit( $upload_dir['basedir'] ) . $relative_path;

		if ( ! $wp_filesystem->mkdir( $absolute_dir, FS_CHMOD_DIR ) ) {
			wp_delete_file( $temp_path );
			wp_send_json_error( [ 'message' => __( 'Could not create target directory.', 'adpresso' ) ], 500 );
		}

		$zip = new ZipArchive();
		$res = $zip->open( $temp_path );
		if ( $res === true ) {
			$extracted = $zip->extractTo( $absolute_dir );
			$zip->close();

			$wp_filesystem->delete( $temp_path );

			if ( $extracted ) {
				wp_send_json_success( [ 'directory' => $relative_path ] );
			} else {
				$wp_filesystem->rmdir( $absolute_dir, true );
				wp_send_json_error( [ 'message' => __( 'Failed to extract ZIP content.', 'adpresso' ) ], 500 );
			}
		} else {
			$wp_filesystem->delete( $temp_path );
			$wp_filesystem->rmdir( $absolute_dir, true );
			wp_send_json_error( [ 'message' => __( 'Failed to open ZIP file.', 'adpresso' ) . ' Code: ' . $res ], 500 );
		}
	}
}
