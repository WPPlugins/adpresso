<?php

use AdPresso\Admin\Screens\SettingsPage;
use AdPresso\Modules\Adsense\AdSenseService;
use AdPresso\Modules\Adsense\SettingsTab;
use AdPresso\Modules\ModuleManager;

ModuleManager::register( 'adsense', [
	'label'       => 'AdSense',
	'loader'      => fn() => AdSenseService::get(),
	'register_ui' => fn( bool $is_active ) => SettingsPage::get()->register_tab(
		new SettingsTab()
	),
] );
