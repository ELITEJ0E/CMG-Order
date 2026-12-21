<?php

use Illuminate\Support\Facades\Route;

test('local mode keeps Fortify login and registers no SSO routes', function () {
    expect(Route::has('genie-auth.redirect'))->toBeFalse();

    $this->get('/login')->assertOk();
    $this->get(sharedPropsPage())->assertInertia(fn ($page) => $page
        ->where('auth.mode', 'local')
        ->where('auth.accountUrl', null));
});
