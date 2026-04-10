<?php

namespace AdPresso\Factories;

use AdPresso\Constants;
use WP_Post;
use AdPresso\Entities\Group;

/**
 * Group Factory class.
 */
class GroupFactory {

	/**
	 *  Load an Ad from an ID or WP_Post object.
	 *
	 * @param int|WP_Post|null $source
	 *
	 * @return Group|null
	 */
	public static function make( int|WP_Post|null $source ): ?Group {
		if ( ! $source ) {
			return null;
		}

		if ( is_int( $source ) ) {
			$source = get_post( $source );
		}

		if ( ! $source instanceof WP_Post || $source->post_type !== Constants::POST_TYPE_GROUP ) {
			return null;
		}

		return new Group( $source );
	}
}
