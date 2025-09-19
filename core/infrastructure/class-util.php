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

	/**
	 * Generates a secure frontend prefix.
	 *
	 * @param int $len
	 *
	 * @return string
	 */
	public static function build_frontend_prefix( int $len = 5 ): string {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( str_starts_with( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}

		// Domain-Label bestimmen (mit einfachen Ausnahmen für 2-teilige Suffixe).
		$labels = $host ? explode( '.', $host ) : [];
		$two_part_suffixes = ['co.uk','org.uk','ac.uk','gov.uk','com.au','net.au','com.br','com.ar','co.jp','co.kr','co.nz','co.in','com.sg','com.tr','com.mx','com.cn'];
		$baseLabel = 'site';
		if ( $labels ) {
			$last2 = implode( '.', array_slice( $labels, -2 ) );
			if ( count( $labels ) >= 3 && in_array( $last2, $two_part_suffixes, true ) ) {
				$baseLabel = $labels[ count( $labels ) - 3 ];
			} else {
				$baseLabel = $labels[ max( 0, count( $labels ) - 2 ) ];
			}
		}

		// Nur a-z0-9 und '-' zulassen, Mehrfach-'-' kürzen.
		$baseLabel = preg_replace( '/[^a-z0-9-]+/', '-', $baseLabel );
		$baseLabel = trim( preg_replace( '/-+/', '-', $baseLabel ), '-' );
		if ( $baseLabel === '' ) {
			$baseLabel = 'site';
		}

		// Kürzel bilden: erst Initialen aus Bindestrich-getrennten Teilen, dann auffüllen.
		$parts = array_values( array_filter( explode( '-', $baseLabel ) ) );
		$code  = '';
		foreach ( $parts as $p ) {
			if ( strlen( $code ) < $len && $p !== '' ) {
				$code .= $p[0];
			}
		}
		// Falls zu kurz, mit weiteren Buchstaben aus dem ersten Teil auffüllen.
		if ( strlen( $code ) < $len ) {
			$fillFrom = $parts[0] ?? $baseLabel;
			$code    .= substr( $fillFrom, 1, max( 0, $len - strlen( $code ) ) );
		}

		// Start mit Buchstabe erzwingen, Länge fixieren, Fallback auffüllen.
		if ( $code === '' || !ctype_alpha( $code[0] ) ) {
			$code = 'x' . $code;
		}
		$code = substr( $code, 0, $len );
		if ( strlen( $code ) < $len ) {
			$code = str_pad( $code, $len, 'x' );
		}

		return $code . '-';
	}
}
