<?php

namespace AdPresso\Factories;

use AdPresso\Constants;
use WP_Post;
use AdPresso\Entities\Ad;

/**
 * Factory class for creating Ad objects.
 */
class AdFactory {

	/**
	 * Load an Ad from an ID or WP_Post object.
	 *
	 * @param int|WP_Post|null $source
	 *
	 * @return Ad|null
	 */
	public static function make( int|WP_Post|null $source ): ?Ad {
		if ( ! $source ) {
			return null;
		}

		if ( is_int( $source ) ) {
			$source = get_post( $source );
		}

		if ( ! $source instanceof WP_Post || $source->post_type !== Constants::POST_TYPE_AD ) {
			return null;
		}

		return new Ad( $source );
	}
}
