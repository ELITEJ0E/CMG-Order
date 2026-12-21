<?php

namespace App\Http\Api\Docs;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;

/**
 * The middleware a route runs, by class, with its groups expanded, so the docs can say what the middleware does.
 */
final class RouteMiddleware
{
    /**
     * Whether the route runs the middleware.
     *
     * @param  class-string  $middleware
     */
    public static function runs(Route $route, string $middleware): bool
    {
        // The HTTP kernel gives the router its middleware groups when it is made, which a console command (as
        // scramble:export) never does on its own.
        app(Kernel::class);

        $names = array_map(fn (string $name): string => explode(':', $name, 2)[0], app(Router::class)->gatherRouteMiddleware($route));

        return in_array($middleware, $names, true);
    }
}
