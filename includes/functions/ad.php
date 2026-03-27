<?php
if ( ! defined( 'ABSPATH' ) ) exit;
use AdPresso\Ads\AdRepository;
use AdPresso\Constants;
use AdPresso\Entities\Ad;
use AdPresso\Plugin;

/**
 * Get an Ad by its post ID.
 *
 * @param int  $post_id
 * @param bool $process_data
 *
 * @return Ad|null
 * @throws Exception
 */
function adpresso_get_ad( int $post_id, bool $process_data = true ): ?Ad {
	if ( get_post_type( $post_id ) !== Constants::POST_TYPE_AD ) {
		return null;
	}

	return adpresso_get_ad_repository()->get( $post_id, $process_data );
}

/**
 * Returns the AdRepository instance from the plugin's global state.
 *
 * @return AdRepository
 */
function adpresso_get_ad_repository(): AdRepository {
	return Plugin::get()->globals[ AdRepository::class ];
}
