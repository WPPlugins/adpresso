<?php

use AdPresso\Modules\AdblockerCounter\AdBlockerCounterAdmin;
use AdPresso\Modules\AdblockerCounter\AdblockerCounterService;
use AdPresso\Modules\ModuleManager;

ModuleManager::register( 'adblocker-counter', [
	'label'       => 'AdBlocker Counter',
	'loader'      => fn() => AdblockerCounterService::init(),
	'register_ui' => [ AdBlockerCounterAdmin::class, 'get_instance' ],
] );
