<?php

use Illuminate\Support\Facades\Route;

Route::prefix('notification-center')->group(function () {
    Route::get('/install', 'InstallController@index');
    Route::post('/install', 'InstallController@install');
    Route::get('/install/uninstall', 'InstallController@uninstall');
    Route::get('/install/update', 'InstallController@update');
});

Route::middleware(['auth', 'language', 'AdminSidebarMenu'])->prefix('notification-center')->group(function () {
    Route::get('groups/import-template', 'NotificationGroupController@downloadTemplate')
        ->name('notificationcenter.groups.download-template');
    Route::get('groups/export', 'NotificationGroupController@export')
        ->name('notificationcenter.groups.export');
    Route::post('groups/import-preview', 'NotificationGroupController@importPreview')
        ->name('notificationcenter.groups.import-preview');
    Route::post('groups/import-confirm', 'NotificationGroupController@importConfirm')
        ->name('notificationcenter.groups.import-confirm');

    Route::resource('groups', 'NotificationGroupController', [
        'as' => 'notificationcenter',
        'only' => ['index', 'create', 'store', 'edit', 'update', 'destroy'],
        'names' => [
            'index' => 'notificationcenter.groups.index',
            'create' => 'notificationcenter.groups.create',
            'store' => 'notificationcenter.groups.store',
            'edit' => 'notificationcenter.groups.edit',
            'update' => 'notificationcenter.groups.update',
            'destroy' => 'notificationcenter.groups.destroy',
        ],
    ]);

    Route::post('groups/{group}/test', 'NotificationGroupController@test')
        ->name('notificationcenter.groups.test');

    // Telegram destinations (phase 1 of the rules redesign)
    Route::get('destinations', 'DestinationController@index')
        ->name('notificationcenter.destinations.index');
    Route::get('destinations/list', 'DestinationController@list')
        ->name('notificationcenter.destinations.list');
    Route::post('destinations/import', 'DestinationController@import')
        ->name('notificationcenter.destinations.import');
    Route::post('destinations', 'DestinationController@store')
        ->name('notificationcenter.destinations.store');
    Route::put('destinations/{id}', 'DestinationController@update')
        ->whereNumber('id')->name('notificationcenter.destinations.update');
    Route::delete('destinations/{id}', 'DestinationController@destroy')
        ->whereNumber('id')->name('notificationcenter.destinations.destroy');
    Route::post('destinations/{id}/toggle', 'DestinationController@toggle')
        ->whereNumber('id')->name('notificationcenter.destinations.toggle');
    Route::post('destinations/{id}/test', 'DestinationController@test')
        ->whereNumber('id')->name('notificationcenter.destinations.test');
    Route::post('destinations/{id}/verify', 'DestinationController@verify')
        ->whereNumber('id')->name('notificationcenter.destinations.verify');

    // Rules: event + conditions + format → destinations (phase 2; not sending yet)
    Route::get('rules', 'RuleController@index')
        ->name('notificationcenter.rules.index');
    Route::get('rules/list', 'RuleController@list')
        ->name('notificationcenter.rules.list');
    Route::post('rules/preview', 'RuleController@preview')
        ->name('notificationcenter.rules.preview');
    Route::post('rules/import', 'RuleController@import')
        ->name('notificationcenter.rules.import');
    Route::post('rules', 'RuleController@store')
        ->name('notificationcenter.rules.store');
    Route::put('rules/{id}', 'RuleController@update')
        ->whereNumber('id')->name('notificationcenter.rules.update');
    Route::delete('rules/{id}', 'RuleController@destroy')
        ->whereNumber('id')->name('notificationcenter.rules.destroy');
    Route::post('rules/{id}/toggle', 'RuleController@toggle')
        ->whereNumber('id')->name('notificationcenter.rules.toggle');
    Route::post('rules/{id}/duplicate', 'RuleController@duplicate')
        ->whereNumber('id')->name('notificationcenter.rules.duplicate');

    // Shadow compare: legacy Groups vs Rules for every real send (phase 3; rules still do not send)
    Route::get('shadow', 'ShadowController@index')
        ->name('notificationcenter.shadow.index');
    Route::get('shadow/list', 'ShadowController@list')
        ->name('notificationcenter.shadow.list');
    Route::post('shadow/toggle', 'ShadowController@toggle')
        ->name('notificationcenter.shadow.toggle');
    Route::post('shadow/clear', 'ShadowController@clear')
        ->name('notificationcenter.shadow.clear');

    // Business's own Telegram bots (phase 5c); tokens are never sent back to the browser
    Route::get('bots', 'BotController@index')
        ->name('notificationcenter.bots.index');
    Route::get('bots/list', 'BotController@list')
        ->name('notificationcenter.bots.list');
    Route::post('bots', 'BotController@store')
        ->name('notificationcenter.bots.store');
    Route::put('bots/{id}', 'BotController@update')
        ->whereNumber('id')->name('notificationcenter.bots.update');
    Route::delete('bots/{id}', 'BotController@destroy')
        ->whereNumber('id')->name('notificationcenter.bots.destroy');
    Route::post('bots/{id}/check', 'BotController@check')
        ->whereNumber('id')->name('notificationcenter.bots.check');

    // Who sends each event for this business: old Groups or Rules (phase 4; back = rollback)
    Route::get('routing', 'RoutingController@index')
        ->name('notificationcenter.routing.index');
    Route::post('routing', 'RoutingController@update')
        ->name('notificationcenter.routing.update');

    // "Group" options (stored in notification_groups.direction)
    Route::get('directions', 'GroupDirectionController@index')
        ->name('notificationcenter.directions.index');
    Route::get('directions/list', 'GroupDirectionController@list')
        ->name('notificationcenter.directions.list');
    Route::post('directions', 'GroupDirectionController@store')
        ->name('notificationcenter.directions.store');
    Route::put('directions/{code}', 'GroupDirectionController@update')
        ->name('notificationcenter.directions.update');
    Route::delete('directions/{code}', 'GroupDirectionController@destroy')
        ->name('notificationcenter.directions.destroy');

    Route::resource('templates', 'NotificationTemplateController', [
        'as' => 'notificationcenter',
        'names' => [
            'index' => 'notificationcenter.templates.index',
            'create' => 'notificationcenter.templates.create',
            'store' => 'notificationcenter.templates.store',
            'edit' => 'notificationcenter.templates.edit',
            'update' => 'notificationcenter.templates.update',
            'destroy' => 'notificationcenter.templates.destroy',
        ],
    ]);

    Route::resource('logs', 'NotificationLogController', [
        'as' => 'notificationcenter',
        'only' => ['index'],
        'names' => [
            'index' => 'notificationcenter.logs.index',
        ],
    ]);

    Route::post('logs/{log}/retry', 'NotificationLogController@retry')
        ->name('notificationcenter.logs.retry');

    Route::get('settings', 'NotificationSettingController@index')
        ->name('notificationcenter.settings.index');
    Route::post('settings', 'NotificationSettingController@update')
        ->name('notificationcenter.settings.update');
    Route::post('settings/stock-report', 'NotificationSettingController@updateStockReport')
        ->name('notificationcenter.settings.stock-report');
    Route::post('settings/stock-report/send-now', 'NotificationSettingController@sendStockReportNow')
        ->name('notificationcenter.settings.stock-report.send-now');
    Route::post('settings/stock-schedules', 'NotificationSettingController@storeStockSchedule')
        ->name('notificationcenter.settings.stock-schedules.store');
    Route::put('settings/stock-schedules/{id}', 'NotificationSettingController@updateStockSchedule')
        ->whereNumber('id')->name('notificationcenter.settings.stock-schedules.update');
    Route::delete('settings/stock-schedules/{id}', 'NotificationSettingController@destroyStockSchedule')
        ->whereNumber('id')->name('notificationcenter.settings.stock-schedules.destroy');
    Route::post('settings/stock-schedules/{id}/toggle', 'NotificationSettingController@toggleStockSchedule')
        ->whereNumber('id')->name('notificationcenter.settings.stock-schedules.toggle');
    Route::post('settings/stock-schedules/{id}/send-now', 'NotificationSettingController@sendStockScheduleNow')
        ->whereNumber('id')->name('notificationcenter.settings.stock-schedules.send-now');
});
