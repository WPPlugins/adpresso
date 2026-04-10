<?php

use AdPresso\Admin\Screens\SettingsPage;
use AdPresso\Modules\Tracking\SettingsTab;
use AdPresso\Modules\ModuleManager;
use AdPresso\Modules\Tracking\TrackingAdmin;

ModuleManager::register( 'tracking', [
	'label'       => 'Tracking',
	'loader'      => fn() => TrackingAdmin::get(),
	'register_ui' => fn( bool $is_active ) => SettingsPage::get()->register_tab(
		new SettingsTab()
	),
] );
