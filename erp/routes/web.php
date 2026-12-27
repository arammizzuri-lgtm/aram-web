<?php

use App\Http\Controllers\ClientPageController;
use App\Http\Middleware\PrivatePage;
use App\Support\ItemPhoto;
use Illuminate\Support\Facades\Route;

/*
 * Every screen of the ERP is a page of a Filament panel, the papers too, so that it stands behind
 * the panel's session and its login. Here is only what people without an account open: the private
 * page of a client. MountServiceProvider moves it under the mount, to /erp/c/….
 */
Route::controller(ClientPageController::class)->middleware(PrivatePage::class)->name('client.')
    ->prefix('c/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->group(function (): void {
        Route::get('/', 'page')->name('page');
        Route::post('pin', 'pin')->middleware('throttle:30,1')->name('pin');
        Route::post('accept/{offer}', 'accept')->whereNumber('offer')->middleware('throttle:30,1')->name('accept');
        Route::get('{kind}/{paper}', 'paper')->whereIn('kind', ['invoice', 'offer'])->whereNumber('paper')->name('paper');
        Route::get('photo/{size}/{name}', 'photo')->whereIn('size', array_keys(ItemPhoto::SIZES))->where('name', '[A-Za-z0-9._-]+')->name('photo');
    });
