<?php

if ( ! defined( 'ABSPATH' ) ) exit;

use AdPresso\Groups\GroupRepository;
use AdPresso\Plugin;

/**
 * Fetches the GroupRepository instance from the Plugin globals.
 *
 * @return GroupRepository
 */
function adpresso_get_group_repository(): GroupRepository {
	return Plugin::get()->globals[ GroupRepository::class ];
}
