<?php

use AdPresso\Admin\Screens\SettingsPage;
use AdPresso\Modules\Privacy\PrivacyService;
use AdPresso\Modules\Privacy\SettingsTab;
use AdPresso\Modules\ModuleManager;

ModuleManager::register( 'privacy', [
	'label'       => 'Privacy',
	'loader'      => fn() => PrivacyService::get(),
	'register_ui' => fn( bool $is_active ) => SettingsPage::get()->register_tab(
		new SettingsTab()
	),
] );
