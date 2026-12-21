<?php

use Genie\Auth\Http\BackchannelLogoutController;
use Genie\Auth\Http\SsoController;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(function (): void {
    Route::get('/auth/sso/redirect', [SsoController::class, 'redirect'])->middleware('guest')->name('genie-auth.redirect');
    Route::get('/auth/sso/callback', [SsoController::class, 'callback'])->middleware('guest')->name('genie-auth.callback');

    if (config('genie-auth.logout_route')) {
        Route::post('/logout', [SsoController::class, 'logout'])->middleware('auth')->name('logout');
    }
});

// Called server to server by Keycloak: no session, no CSRF token.
Route::post('/auth/sso/backchannel-logout', BackchannelLogoutController::class)->name('genie-auth.backchannel-logout');
