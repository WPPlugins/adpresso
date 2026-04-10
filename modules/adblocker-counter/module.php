<?php

use AdPresso\Constants;
use AdPresso\Modules\AdblockerCounter\AdBlockerCounterAdmin;
use AdPresso\Modules\AdblockerCounter\AdblockerCounterService;
use AdPresso\Modules\ModuleManager;

ModuleManager::register( 'adblocker_counter', [
	'label'       => 'AdBlocker Counter',
	'loader'      => fn() => AdblockerCounterService::init(),
	'register_ui' => [ AdBlockerCounterAdmin::class, 'get_instance' ],
	'setting'     => Constants::OPTION_PREFIX . 'settings_adblocker',
] );
