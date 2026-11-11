<?php

use AdPresso\Admin\Screens\SettingsPage;
use AdPresso\Modules\Adsense\AdSenseService;
use AdPresso\Modules\Adsense\SettingsTab;
use AdPresso\Modules\ModuleManager;

// The toggle publishes or drafts the Auto Ads ad and placement (also with the module off).
add_action( 'update_option_adpresso_settings_adsense', [ AdSenseService::class, 'sync_auto_ads_status' ], 10, 2 );

ModuleManager::register( 'adsense', [
	'label'       => 'AdSense',
	'loader'      => fn() => AdSenseService::get(),
	'register_ui' => fn( bool $is_active ) => SettingsPage::get()->register_tab(
		new SettingsTab()
	),
] );
