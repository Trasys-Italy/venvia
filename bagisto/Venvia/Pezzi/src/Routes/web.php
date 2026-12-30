<?php

use Illuminate\Support\Facades\Route;
use Venvia\Pezzi\Http\Controllers\PezziController;
use Webkul\Core\Http\Middleware\NoCacheMiddleware;

Route::group(['middleware' => ['web', 'admin', NoCacheMiddleware::class], 'prefix' => config('app.admin_url').'/venvia/pezzi'], function (): void {
    Route::controller(PezziController::class)->name('admin.venvia.pezzi.')->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::get('nuovo', 'create')->name('create');
        Route::post('nuovo', 'store')->name('store');
        Route::get('{id}', 'edit')->whereNumber('id')->name('edit');
        Route::put('{id}', 'update')->whereNumber('id')->name('update');
        Route::post('{id}/vendi', 'vendi')->whereNumber('id')->name('vendi');
        Route::post('{id}/annulla', 'annulla')->whereNumber('id')->name('annulla');
        Route::post('sincronizza', 'sincronizza')->name('sincronizza');
    });
});
