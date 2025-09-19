<?php
namespace AdPresso\Modules\AdblockerAssetMasking;

use AdPresso\Constants;
use AdPresso\Modules\ModuleManager;

defined( 'ABSPATH' ) || exit;

ModuleManager::register(
	'asset_masking',
	[
		'label'       => __( 'Asset Masking', 'adpresso' ),
		'loader'      => [ AssetMaskingService::class, 'get_instance' ],
		// The 'register_ui' callback initializes the backend settings UI.
		'register_ui' => [ AssetMaskingAdmin::class, 'get_instance' ],
		'setting' => Constants::OPTION_PREFIX . 'settings_adblocker'
	]
);
