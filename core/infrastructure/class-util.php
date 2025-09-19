<?php

namespace AdPresso\Infrastructure;

use Exception;

/**
 * Provides utility functions.
 *
 */
final class Util {

	/**
	 * Checks if the current user can use unfiltered_html.
	 *
	 * @return bool
	 */
	public static function can_user_unfiltered_html(  ): bool {
		if ( defined( 'DISALLOW_UNFILTERED_HTML' ) && DISALLOW_UNFILTERED_HTML ) {
			return false;
		}

		return current_user_can( 'unfiltered_html' );
	}

	/**
	 * Checks if the author of a given post can use unfiltered_html.
	 *
	 * @param $post
	 *
	 * @return bool
	 */
	public static function can_author_unfiltered_html( $post ): bool {
		if ( defined( 'DISALLOW_UNFILTERED_HTML' ) && DISALLOW_UNFILTERED_HTML ) {
			return false;
		}

		return author_can( $post, 'unfiltered_html' );
	}

	/**
	 * Checks if the current request is a REST request.
	 *
	 * @return bool
	 */
	public static function is_rest_request(): bool {
		$request = Params::server()->getString( 'REQUEST_URI');

		if ( empty( $request ) ) {
			return false;
		}

		return str_contains( $request, trailingslashit( rest_get_url_prefix() ) );
	}

	/**
	 * Returns the image sizes.
	 *
	 * @return array
	 */
	public static function get_image_sizes(  ) : array {
		return [
			'thumbnail' => __( 'Thumbnail', 'adpresso' ),
			'medium'    => __( 'Medium', 'adpresso' ),
			'large'     => __( 'Large', 'adpresso' ),
			'full'      => __( 'Full Size', 'adpresso' ),
		];
	}

	/**
	 * Creates a random ID of a given length.
	 * Used to generate unique IDs for virtual placements.
	 *
	 * @param int $chars
	 *
	 * @return string
	 */
	public static function create_random_id( int $chars ): string {
		$length = ( $chars > 0 ) ? $chars : 16;

		try {
			$byteLength = (int) ceil( $length / 2 );
			return bin2hex( random_bytes( $byteLength ) );
		} catch ( Exception $e ) {
			$fallbackId = hash( 'sha256', uniqid( (string) wp_rand(), true ) );
			return substr( $fallbackId, 0, $length );
		}
	}
}
