<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/**
 * A bare Inertia page on the web middleware, open to guests and signed-in
 * users alike, for tests of what every page shares (auth, filters, locale,
 * Sync). Registered on first use in each test; returns its path.
 */
function sharedPropsPage(): string
{
    $path = '/_test/shared-props';

    if (! Route::has('test.shared-props')) {
        // Any page component will do: the tests read only the shared props.
        Route::middleware('web')->get($path, fn () => Inertia::render('auth/Login'))->name('test.shared-props');
        Route::getRoutes()->refreshNameLookups();
    }

    return $path;
}
