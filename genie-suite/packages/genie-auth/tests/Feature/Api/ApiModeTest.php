<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

it('registers no SSO routes, views or migrations in api mode', function () {
    expect(Route::has('genie-auth.redirect'))->toBeFalse()
        ->and(View::exists('genie-auth::refused'))->toBeFalse()
        ->and(app('migrator')->paths())->toBe([]);
});
