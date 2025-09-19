<?php

use AdPresso\Admin\Screens\SettingsPage;
use AdPresso\Modules\AdsTxt\AdsTxtService;
use AdPresso\Modules\AdsTxt\SettingsTab;
use AdPresso\Modules\ModuleManager;

ModuleManager::register( 'ads_txt', [
	'label'       => 'ads.txt',
	'loader'      => fn() => AdsTxtService::init(),
	'register_ui' => fn( bool $is_active ) => SettingsPage::get()->register_tab(
		new SettingsTab()
	),
] );
