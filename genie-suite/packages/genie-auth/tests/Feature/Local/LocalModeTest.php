<?php

use Illuminate\Support\Facades\Route;

it('registers no SSO routes in local mode', function () {
    expect(Route::has('genie-auth.redirect'))->toBeFalse()
        ->and(Route::has('genie-auth.callback'))->toBeFalse();
});
