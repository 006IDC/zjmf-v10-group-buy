<?php

use think\facade\Route;

Route::group('console/v1/six_group_buy', function () {
    Route::get('', "\\addon\\six_group_buy\\controller\\clientarea\\IndexController@overview")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'index', '_action' => 'overview']);
    Route::get('groups', "\\addon\\six_group_buy\\controller\\clientarea\\IndexController@groups")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'index', '_action' => 'groups']);
    Route::get('memberships', "\\addon\\six_group_buy\\controller\\clientarea\\IndexController@memberships")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'index', '_action' => 'memberships']);
    Route::get('quote', "\\addon\\six_group_buy\\controller\\clientarea\\IndexController@quote")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'index', '_action' => 'quote']);
    Route::get('group/:id', "\\addon\\six_group_buy\\controller\\clientarea\\IndexController@groupDetail")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'index', '_action' => 'group_detail']);
    Route::get('group/:id/share', "\\addon\\six_group_buy\\controller\\clientarea\\IndexController@share")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'index', '_action' => 'share']);
})
    ->middleware(\app\http\middleware\CheckHome::class)
    ->middleware(\app\http\middleware\ParamFilter::class);

Route::group('console/v1/six_group_buy', function () {
    Route::post('group', "\\addon\\six_group_buy\\controller\\clientarea\\IndexController@createGroup")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'index', '_action' => 'create_group']);
    Route::post('checkout', "\\addon\\six_group_buy\\controller\\clientarea\\IndexController@checkout")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'index', '_action' => 'checkout']);
    Route::post('group/:id/join', "\\addon\\six_group_buy\\controller\\clientarea\\IndexController@joinGroup")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'index', '_action' => 'join_group']);
})
    ->middleware(\app\http\middleware\CheckHome::class)
    ->middleware(\app\http\middleware\ParamFilter::class)
    ->middleware(\app\http\middleware\RejectRepeatRequest::class);

Route::group(DIR_ADMIN . '/v1/six_group_buy', function () {
    Route::get('dashboard', "\\addon\\six_group_buy\\controller\\AdminController@dashboard")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'admin', '_action' => 'dashboard']);
    Route::get('economics', "\\addon\\six_group_buy\\controller\\AdminController@economics")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'admin', '_action' => 'economics']);
    Route::get('products', "\\addon\\six_group_buy\\controller\\AdminController@products")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'admin', '_action' => 'products']);
    Route::get('settings', "\\addon\\six_group_buy\\controller\\AdminController@settings")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'admin', '_action' => 'settings']);
    Route::get('groups', "\\addon\\six_group_buy\\controller\\AdminController@groups")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'admin', '_action' => 'groups']);
    Route::get('group/:id', "\\addon\\six_group_buy\\controller\\AdminController@groupDetail")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'admin', '_action' => 'group_detail']);
})
    ->middleware(\app\http\middleware\CheckAdmin::class)
    ->middleware(\app\http\middleware\ParamFilter::class);

Route::group(DIR_ADMIN . '/v1/six_group_buy', function () {
    Route::put('settings', "\\addon\\six_group_buy\\controller\\AdminController@saveSettings")
        ->append(['_plugin' => 'six_group_buy', '_controller' => 'admin', '_action' => 'save_settings']);
})
    ->middleware(\app\http\middleware\CheckAdmin::class)
    ->middleware(\app\http\middleware\ParamFilter::class)
    ->middleware(\app\http\middleware\RejectRepeatRequest::class);
