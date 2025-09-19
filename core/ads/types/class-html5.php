<?php

namespace AdPresso\Ads\Types;

use AdPresso\Entities\Ad;
use AdPresso\Fields\AdFieldRegistry;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use AdPresso\Constants;
use AdPresso\Interfaces\AdTypeInterface;
use AdPresso\Notifications\Notification_Center;

/**
 * HTML5 ad type. Contains HTML5 ZIP upload.
 */
class Html5 implements AdTypeInterface {

	/**
	 * Get the ID of the ad type.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'html5';
	}

	/**
	 * Get the visible title of the ad type.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'HTML5 Ad (ZIP)', 'adpresso' );
	}

	/**
	 * Get the public description of the ad type.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Upload ZIP packages from Google Web Designer or similar tools.', 'adpresso' );
	}

	/**
	 * Mark, if the ad type needs to be rendered in the Frontend or backend.
	 *
	 * @return bool
	 */
	public function requires_js_rendering(): bool {
		return false;
	}

	/**
	 * Mark, if the ad type is coming from a premium plugin.
	 *
	 * @return bool
	 */
	public function is_premium(): bool {
		return false;
	}

	/**
	 * Get the image or icon URL of the ad type.
	 *
	 * @return string
	 */
	public function get_image(): string {
		return plugin_dir_url( ADPRESSO_FILE ) . 'admin/assets/img/ad-types/ap-ui-type-html5-PRE1.svg';
	}

	/**
	 * Returns the frontend config for the ad type to be used for rendering in the frontend.
	 *
	 * @param Ad $ad
	 *
	 * @return array
	 */
	public function get_frontend_config( Ad $ad ): array {
		return [
			'title'     => $ad->get_title(),
			'directory' => $ad->get_meta( 'html5_directory' ),
			'url'       => $ad->get_meta( 'html5_url' ),
			'width'     => $ad->get_meta( 'html5_width' ),
			'height'    => $ad->get_meta( 'html5_height' ),
			'id'        => $ad->get_id(),
		];
	}

	/**
	 * Render the ad output.
	 *
	 * @param Ad|null $ad Optional ad object to render.
	 *
	 * @return string HTML output.
	 */
	public function output( ?Ad $ad ): string {
		$dir_url       = $ad->get_meta( 'html5_directory' );
		$path          = wp_parse_url( $dir_url, PHP_URL_PATH );
		$lastDirectory = basename( $path );
		$upload_dir    = wp_upload_dir();
		$base_dir      = $upload_dir['basedir'];
		$base_url      = $upload_dir['baseurl'];

		$ad_folder = $base_dir . '/' . Constants::HTML5_DIR . '/' . $lastDirectory;

		if ( empty( $ad_folder ) || ! is_dir( $ad_folder ) ) {
			Notification_Center::get()->register( [
				'slug'     => 'adpresso-html5-folder-error',
				'message'  => 'Couldn`t find HTML5 directory',
				'location' => 'admin_bar',
				'context'  => 'adpresso-notifications',
			] );
			return '<!-- No HTML5 ad directory found -->';
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $ad_folder, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::SELF_FIRST
		);

		$index_url = '';
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}

			$filename = $file->getFilename();
			if ( preg_match( '/^index(_[a-zA-Z0-9\-]+)?\.html?$/', $filename ) ) {
				$upload_dir = wp_get_upload_dir()['basedir'];
				$index_url  = str_replace( $upload_dir, '', $file->getPathname() );
				break;
			}
		}
		$index_url = str_replace( '\\', '/', $index_url );
		$index_url = $base_url . $index_url;

		// TODO: Make it depending on the debug mode.
		$args = [
			'sslverify' => false,
		];
		$response = wp_remote_head( $index_url, $args );
		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {

			Notification_Center::get()->register( [
				'slug'     => 'adpresso-html5-file-error',
				'message'  => 'Couldn`t find HTML5 index html file',
				'location' => 'admin_bar',
				'context'  => 'adpresso-notifications',
			] );
			return '<!-- HTML5 ad index.html not found -->';
		}

		return sprintf(
			'<iframe src="%s" width="100%%" height="300" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-forms"></iframe>',
			esc_url( $index_url )
		);
	}

	/**
	 * @return void
	 */
	public function register_fields(): void {
		AdFieldRegistry::get()->register_type_fields( $this->get_id(), [
			[
				'id'      => 'html5_directory',
				'type'    => 'html5-upload',
				'default' => '',
				'label'   => __( 'HTML5 ZIP Upload', 'adpresso' ),
			],
		] );
	}
}
