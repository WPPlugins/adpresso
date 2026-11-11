<?php

namespace AdPresso\Ads\Types;

use AdPresso\Constants;
use AdPresso\Entities\Ad;
use AdPresso\Fields\AdFieldRegistry;
use AdPresso\Frontend\FrontendAttributes;
use AdPresso\Infrastructure\Util;
use AdPresso\Interfaces\AdTypeInterface;
use AdPresso\Notifications\Notification_Center;
use AdPresso\RuntimeDebugger;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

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
		return 'admin/assets/img/ad-types/ap-ui-type-html5.svg';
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
			'type'      => $this->get_id(),
			'title'     => $ad->get_title(),
			'directory' => $ad->get_meta( 'html5_directory' ),
			'url'       => $this->resolve_index_url( $ad ),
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
	public function output( ?Ad $ad, array $context ): string {
		if ( ! $ad ) {
			return '';
		}

		$index_url = $this->resolve_index_url( $ad );
		if ( '' === $index_url ) {
			return '<!-- No HTML5 ad directory found -->';
		}

		$is_raw_output   = ! empty( $context['is_raw_output'] );
		$item_attributes = $is_raw_output ? '' : FrontendAttributes::get_standard_item_attributes( $ad, $this->get_id(), $context );
		$custom_ad_code  = Util::get_custom_code( $ad, 'custom_ad_code' );

		// A second style attribute would be dropped by the browser.
		$item_attributes = str_contains( $item_attributes, 'style="' )
			? preg_replace( '/\bstyle="/', 'style="border:0; ', $item_attributes, 1 )
			: trim( $item_attributes . ' style="border:0;"' );

		$content = sprintf(
			'<iframe src="%s" %s width="%s" height="%s" sandbox="allow-scripts allow-same-origin allow-popups allow-forms"></iframe>%s',
			esc_url( $index_url ),
			$item_attributes,
			esc_attr( (string) ( $ad->get_meta( 'html5_width' ) ?: '100%' ) ),
			esc_attr( (string) ( $ad->get_meta( 'html5_height' ) ?: '300' ) ),
			$custom_ad_code
		);

		return apply_filters( 'adpresso.output.ad.wrapper', $content, $this );
	}

	/**
	 * Resolves the index.html URL inside the ad's extracted ZIP directory.
	 *
	 * @param Ad $ad
	 *
	 * @return string Empty string if the directory or index file can't be resolved/verified.
	 */
	private function resolve_index_url( Ad $ad ): string {
		$dir_url       = $ad->get_meta( 'html5_directory' );
		$path          = wp_parse_url( $dir_url, PHP_URL_PATH );
		$lastDirectory = basename( $path );
		$upload_dir    = wp_upload_dir();
		$base_dir      = $upload_dir['basedir'];
		$base_url      = $upload_dir['baseurl'];

		$ad_folder = $base_dir . '/' . Constants::HTML5_DIR . '/' . $lastDirectory;

		if ( empty( $ad_folder ) || ! is_dir( $ad_folder ) ) {
			self::notify_missing( $ad, 'folder' );
			RuntimeDebugger::add_server_error_log_entry( 'HTML5 ad directory for ad ' . $ad->get_id() . ' not found: ' . $ad_folder );
			return '';
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $ad_folder, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::SELF_FIRST
		);

		$index_url  = '';
		$index_path = '';
		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}

			$filename = $file->getFilename();
			if ( preg_match( '/^index(_[a-zA-Z0-9\-]+)?\.html?$/', $filename ) ) {
				$upload_dir = wp_get_upload_dir()['basedir'];
				$index_path = $file->getPathname();
				$index_url  = str_replace( $upload_dir, '', $index_path );
				break;
			}
		}
		$index_url = str_replace( '\\', '/', $index_url );
		$index_url = $base_url . $index_url;

		// The folder is local under uploads, so check the file itself instead of an HTTP request per render.
		if ( $index_path === '' || ! is_readable( $index_path ) ) {
			self::notify_missing( $ad, 'file' );
			return '';
		}

		return $index_url;
	}

	/**
	 * Tells the admin which HTML5 ad lost its upload, one notice per ad.
	 *
	 * @param Ad     $ad   The ad.
	 * @param string $what 'folder' or 'file'.
	 *
	 * @return void
	 */
	private static function notify_missing( Ad $ad, string $what ): void {
		$link    = sprintf(
			'<a href="%s">%s</a>',
			esc_url( Util::get_entity_edit_url( 'ads', $ad->get_id(), 'ads' ) ),
			esc_html( '' !== $ad->get_title() ? $ad->get_title() : '#' . $ad->get_id() )
		);
		$message = 'folder' === $what
			/* translators: %s: the ad's title, linked to its edit screen */
			? __( 'HTML5 ad %s: its uploaded folder is missing. Upload the ZIP file again.', 'adpresso' )
			/* translators: %s: the ad's title, linked to its edit screen */
			: __( 'HTML5 ad %s: no index.html in its uploaded folder. Upload a ZIP file with an index.html again.', 'adpresso' );

		Notification_Center::get()->register(
			[
				'slug'     => 'adpresso-html5-' . $what . '-error-' . $ad->get_id(),
				'message'  => sprintf( $message, $link ),
				'location' => 'admin_bar',
				'context'  => 'adpresso-notifications',
			]
		);
	}

	/**
	 * Register the fields for the ad type.
	 *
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
