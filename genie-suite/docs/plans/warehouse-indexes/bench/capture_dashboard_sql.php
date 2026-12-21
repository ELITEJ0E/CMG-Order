<?php

/**
 * Capture the SQL the Dashboard sends to a Tenant's warehouse when each of its data pages opens.
 *
 * Boots apps/dashboard in-process, signs in as an unsaved User of the Tenant (GENIE_AUTH_MODE=local reads the
 * Tenant from Auth::user()->tenant_id), and sends each page through the HTTP kernel as the browser's Inertia
 * visit would, then each deferred prop group the page names (My Dashboard's card areas) as a partial reload, the
 * detail slide-ins (`?preview=`) as partial reloads for `preview`, and each AI Engine card under /api/ai/v1 with a
 * stand-in for the data grant middleware. Every statement on the Tenant's warehouse connection goes to
 * dashboard-sql-<tenant>.jsonl beside this file, one JSON object per line.
 *
 * Read-only: every Postgres session the app opens is set to `default_transaction_read_only`, sessions and the
 * cache are kept in memory, and no row is written (a page that tried would fail with a read-only error, which
 * the summary reports). Each request starts cold: the cache, once() memos and scoped singletons are cleared.
 *
 * Usage (from anywhere):
 *   php docs/plans/warehouse-indexes/bench/capture_dashboard_sql.php --tenant=9001 \
 *       [--database=genie_analytics] [--host=localhost] [--port=54321] \
 *       [--today=YYYY-MM-DD] [--variants=default,30d,month] [--only=sales,menu] [--out=FILE] \
 *       [--outlet=ID] [--item=CODE] [--no-ai] [--app=PATH]
 *
 *   --database/--host/--port  the warehouse to read (WAREHOUSE_<NAME>_* of the Tenant's warehouse); the app's own
 *                             database (sessions, layouts, Tenants) stays the one in apps/dashboard/.env.
 *   --today                   freeze "today" (Carbon test now, 14:00 in the business timezone), for a Tenant whose
 *                             data ends earlier; the default period is the 28 days to today.
 *   --variants                default: the page's own default (28 days to today, against the 28 before);
 *                             30d: the 30 days to today against the 30 before; month: the last whole month
 *                             (the monthly marts) against the month before.
 *   --only                    capture only pages whose name starts with one of these prefixes.
 */

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AiDataGrant;
use App\Models\User;
use App\Services\AiData\Cards\CardShapes;
use App\Services\Members\MemberMeasure;
use App\Services\Menu\MenuMeasure;
use App\Services\Operations\OperationsMeasure;
use App\Services\Rewards\RewardMeasure;
use App\Services\Sales\SalesMeasure;
use App\Services\Sales\SalesMixLens;
use App\Services\Warehouse\Warehouses;
use Genie\Auth\Access\Entitlement;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Once;

$options = getopt('', [
    'tenant:', 'database:', 'host:', 'port:', 'today:', 'variants:', 'only:', 'out:', 'outlet:', 'item:', 'no-ai', 'app:', 'help',
]);

if (isset($options['help']) || ! isset($options['tenant']) || ! ctype_digit((string) $options['tenant'])) {
    fwrite(STDERR, "Usage: php capture_dashboard_sql.php --tenant=<id> [--database=DB] [--host=H] [--port=P] [--today=YYYY-MM-DD]\n"
        ."       [--variants=default,30d,month] [--only=prefix,...] [--out=FILE] [--outlet=ID] [--item=CODE] [--no-ai] [--app=PATH]\n");
    exit(isset($options['help']) ? 0 : 2);
}

$tenantId = (int) $options['tenant'];
$appPath = realpath($options['app'] ?? __DIR__.'/../../../../apps/dashboard') ?: exit("No Dashboard app at --app.\n");
$variants = array_values(array_filter(explode(',', $options['variants'] ?? 'default,30d,month')));
$only = array_values(array_filter(explode(',', $options['only'] ?? '')));
$outPath = $options['out'] ?? __DIR__."/dashboard-sql-{$tenantId}.jsonl";
$withAi = ! isset($options['no-ai']);

foreach ($variants as $variant) {
    if (! in_array($variant, ['default', '30d', 'month'], true)) {
        exit("Unknown variant {$variant}: default, 30d or month.\n");
    }
}

if (is_file($appPath.'/bootstrap/cache/config.php')) {
    exit("{$appPath}/bootstrap/cache/config.php exists: a cached config ignores the overrides below. Run `php artisan config:clear` first.\n");
}

// ---------------------------------------------------------------------------------------------------------------
// Environment, before the app reads it: nothing kept in the database, no debug bar, and the warehouse asked for.
// ---------------------------------------------------------------------------------------------------------------

$setEnv = function (string $key, string $value): void {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
};

$setEnv('APP_ENV', 'local');
$setEnv('GENIE_AUTH_MODE', 'local');
$setEnv('SESSION_DRIVER', 'array');
$setEnv('CACHE_STORE', 'array');
$setEnv('DEBUGBAR_ENABLED', 'false');
$setEnv('TELESCOPE_ENABLED', 'false');
$setEnv('LOG_CHANNEL', 'stderr');
$setEnv('LOG_LEVEL', 'error');

// The warehouses are named in WAREHOUSES (.env); the overrides go to every one of them, so whichever the Tenant's
// file names reads the database asked for.
$readDotenv = function (string $file, string $key): ?string {
    foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [] as $line) {
        if (preg_match('/^\s*'.preg_quote($key, '/').'\s*=\s*(.*)$/', $line, $m)) {
            return trim($m[1], " \"'");
        }
    }

    return null;
};
$warehouseNames = array_values(array_filter(array_map('trim', explode(',',
    (string) (getenv('WAREHOUSES') ?: $readDotenv($appPath.'/.env', 'WAREHOUSES'))))));
foreach ($warehouseNames as $name) {
    $prefix = 'WAREHOUSE_'.strtoupper($name).'_';
    foreach (['database' => 'DATABASE', 'host' => 'HOST', 'port' => 'PORT'] as $option => $suffix) {
        if (isset($options[$option])) {
            $setEnv($prefix.$suffix, (string) $options[$option]);
        }
    }
}

require $appPath.'/vendor/autoload.php';

/** @var Illuminate\Foundation\Application $app */
$app = require $appPath.'/bootstrap/app.php';
$kernel = $app->make(HttpKernel::class);
// Some providers (the debug bar) read the request while they boot.
$app->instance('request', Request::create('/'));
$kernel->bootstrap();

// ---------------------------------------------------------------------------------------------------------------
// Read-only sessions on every Postgres connection, now and from here on.
// ---------------------------------------------------------------------------------------------------------------

$makeReadOnly = function (Connection $connection): void {
    if ($connection->getDriverName() === 'pgsql') {
        $connection->getPdo()->exec('SET SESSION CHARACTERISTICS AS TRANSACTION READ ONLY');
    }
};
foreach (DB::getConnections() as $connection) {
    $makeReadOnly($connection);
}
Event::listen(ConnectionEstablished::class, fn (ConnectionEstablished $event) => $makeReadOnly($event->connection));

// ---------------------------------------------------------------------------------------------------------------
// The Tenant, its warehouse connection, today, and the periods.
// ---------------------------------------------------------------------------------------------------------------

$timezone = (string) config('dashboard.business_timezone');
if (isset($options['today'])) {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $options['today']) !== 1) {
        exit("--today takes YYYY-MM-DD.\n");
    }
    Carbon::setTestNow(Carbon::parse($options['today'].' 14:00:00', $timezone)->utc());
}
$today = Carbon::parse(Carbon::now($timezone)->toDateString());

$warehouseConnection = $app->make(Warehouses::class)->connectionFor($tenantId);
$warehouseDatabase = (string) config("database.connections.{$warehouseConnection}.database");

$user = new User;
$user->forceFill(['id' => 0, 'tenant_id' => $tenantId, 'name' => 'Bench Reader', 'email' => 'bench@example.invalid']);

$periodQuery = function (string $variant) use ($today): array {
    return match ($variant) {
        'default' => [],
        '30d' => ['period' => $today->copy()->subDays(29)->toDateString().'..'.$today->toDateString()],
        'month' => ['period' => $today->copy()->startOfMonth()->subMonth()->format('Y-m')],
    };
};

/** The same windows in the AI Engine's card filters. */
$cardFilters = function (string $variant) use ($today): array {
    [$start, $end] = match ($variant) {
        'default' => [$today->copy()->subDays(27), $today->copy()],
        '30d' => [$today->copy()->subDays(29), $today->copy()],
        'month' => [$today->copy()->startOfMonth()->subMonth(), $today->copy()->startOfMonth()->subDay()],
    };
    $days = $start->diffInDays($end) + 1;
    [$compareStart, $compareEnd] = $variant === 'month'
        ? [$start->copy()->subMonth(), $start->copy()->subDay()]
        : [$start->copy()->subDays((int) $days), $start->copy()->subDay()];

    return [
        'start_date' => $start->toDateString(),
        'end_date' => $end->toDateString(),
        'compare_start_date' => $compareStart->toDateString(),
        'compare_end_date' => $compareEnd->toDateString(),
    ];
};

// Refuse to go on unless both databases the pages touch are read-only.
foreach ([$warehouseConnection, (string) config('database.default')] as $name) {
    if (DB::connection($name)->selectOne("select current_setting('transaction_read_only') as ro")->ro !== 'on') {
        exit("The {$name} connection is not read-only: stopping.\n");
    }
}

// An outlet and an item to open the detail pages on: the Tenant's best seller in its last 30 days of figures.
// Read before recording starts.
$warehouse = DB::connection($warehouseConnection);
$lastDay = $warehouse->selectOne('select max(business_date) as d from marts.mart_daily_sales_by_outlet where tenant_id = ?', [$tenantId])?->d;
$outletId = $options['outlet'] ?? ($lastDay === null ? null : $warehouse->selectOne(
    'select outlet_id from marts.mart_daily_sales_by_outlet where tenant_id = ? and business_date > ?::date - 30
     group by outlet_id order by sum(net_sales) desc nulls last limit 1',
    [$tenantId, $lastDay],
)?->outlet_id);
$itemCode = $options['item'] ?? ($lastDay === null ? null : $warehouse->selectOne(
    'select product_id from marts.mart_daily_menu_performance_by_outlet where tenant_id = ? and business_date > ?::date - 30
     group by product_id order by sum(gross_amount) desc nulls last limit 1',
    [$tenantId, $lastDay],
)?->product_id) ?? $warehouse->selectOne(
    'select source_product_code from core.dim_products where tenant_id = ? order by source_product_code limit 1',
    [$tenantId],
)?->source_product_code;

// ---------------------------------------------------------------------------------------------------------------
// The pages.
// ---------------------------------------------------------------------------------------------------------------

/** @var list<array{page: string, path: string, query?: array<string, string>, preview?: bool, ai?: bool}> $pages */
$pages = [
    ['page' => 'my-dashboard', 'path' => '/'],
    ['page' => 'sales', 'path' => '/sales'],
];
foreach (SalesMixLens::cases() as $lens) {
    $pages[] = ['page' => 'sales/mix/'.$lens->path(), 'path' => '/sales/'.$lens->path()];
}
foreach (SalesMeasure::cases() as $measure) {
    $pages[] = ['page' => 'sales/measure/'.$measure->value, 'path' => '/sales/'.$measure->value];
}
$pages[] = ['page' => 'operations', 'path' => '/operations'];
$pages[] = ['page' => 'operations/fulfillment', 'path' => '/operations/fulfillment'];
foreach (OperationsMeasure::cases() as $measure) {
    $pages[] = ['page' => 'operations/measure/'.$measure->value, 'path' => '/operations/'.$measure->value];
}
$pages[] = ['page' => 'outlets', 'path' => '/outlets'];
foreach (['growth', 'same-store-growth', 'sales-per-outlet', 'new-outlet-performance'] as $growth) {
    $pages[] = ['page' => 'outlets/'.$growth, 'path' => '/outlets/'.$growth];
}
if ($outletId !== null) {
    $pages[] = ['page' => 'outlet-detail', 'path' => '/outlet', 'query' => ['id' => (string) $outletId]];
    $pages[] = ['page' => 'outlets/preview-outlet', 'path' => '/outlets', 'query' => ['preview' => "outlet:{$outletId}"], 'preview' => true];
}
$pages[] = ['page' => 'menu/items', 'path' => '/menu/items'];
$pages[] = ['page' => 'menu/margin', 'path' => '/menu/margin'];
$pages[] = ['page' => 'menu/popularity', 'path' => '/menu/popularity'];
$pages[] = ['page' => 'menu/top-10-items-share', 'path' => '/menu/top-10-items-share'];
foreach (MenuMeasure::cases() as $measure) {
    $pages[] = ['page' => 'menu/measure/'.$measure->value, 'path' => '/menu/'.$measure->value];
}
if ($itemCode !== null) {
    $pages[] = ['page' => 'menu-item-detail', 'path' => '/menu/item', 'query' => ['code' => (string) $itemCode]];
    $pages[] = ['page' => 'menu/items/preview-item', 'path' => '/menu/items', 'query' => ['preview' => "item:{$itemCode}"], 'preview' => true];
}
$pages[] = ['page' => 'inventory', 'path' => '/inventory'];
$pages[] = ['page' => 'members', 'path' => '/members'];
foreach (MemberMeasure::cases() as $measure) {
    $pages[] = ['page' => 'members/measure/'.$measure->value, 'path' => '/members/'.$measure->value];
}
$pages[] = ['page' => 'rewards', 'path' => '/rewards'];
foreach (RewardMeasure::cases() as $measure) {
    $pages[] = ['page' => 'rewards/measure/'.$measure->value, 'path' => '/rewards/'.$measure->value];
}
if ($withAi) {
    $pages[] = ['page' => 'ai/masking/map', 'path' => '/api/ai/v1/masking/map', 'ai' => true, 'periodless' => true];
    $pages[] = ['page' => 'ai/openapi', 'path' => '/api/ai/v1/openapi.json', 'ai' => true, 'periodless' => true];
    foreach ($app->make(CardShapes::class)->cards() as $card) {
        $pages[] = ['page' => 'ai/cards/'.$card->value, 'path' => '/api/ai/v1/cards/'.$card->value, 'ai' => true];
    }
}

if ($only !== []) {
    $pages = array_values(array_filter($pages, function (array $page) use ($only): bool {
        foreach ($only as $prefix) {
            if (str_starts_with($page['page'], $prefix)) {
                return true;
            }
        }

        return false;
    }));
}

// ---------------------------------------------------------------------------------------------------------------
// The AI data grant: a stand-in for AuthorizeAiDataGrant that lets every request in with an unsaved grant of the
// Tenant, with the CDP, as `ai:grant` would issue.
// ---------------------------------------------------------------------------------------------------------------

$grant = new AiDataGrant;
$grant->forceFill(['tenant_id' => $tenantId, 'entitlements' => [Entitlement::Dashboard->value, Entitlement::Cdp->value]]);
$app->bind(App\Http\Middleware\AuthorizeAiDataGrant::class, fn () => new class($grant)
{
    public function __construct(private readonly AiDataGrant $grant) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $request->attributes->set(AiDataGrant::class, $this->grant);

        return $next($request);
    }
});

// ---------------------------------------------------------------------------------------------------------------
// Recording.
// ---------------------------------------------------------------------------------------------------------------

/** @var array{page: string, endpoint: string, variant: string, request: string}|null $current */
$current = null;
$records = [];
$otherConnections = [];
DB::listen(function (QueryExecuted $event) use (&$current, &$records, &$otherConnections, $warehouseConnection): void {
    if ($current === null) {
        return;
    }
    if ($event->connectionName !== $warehouseConnection) {
        $key = $current['page'].' '.$current['variant'];
        $otherConnections[$key][$event->connectionName] = ($otherConnections[$key][$event->connectionName] ?? 0) + 1;

        return;
    }
    $records[] = [
        'page' => $current['page'],
        'endpoint' => $current['endpoint'],
        'variant' => $current['variant'],
        'request' => $current['request'],
        'connection' => $event->connectionName,
        'sql' => $event->sql,
        'bindings' => array_values($event->connection->prepareBindings($event->bindings)),
        'time_ms' => round((float) $event->time, 3),
    ];
});

$inertiaVersion = (string) $app->make(HandleInertiaRequests::class)->version(Request::create('/'));
$results = [];

/**
 * One request through the kernel, cold, as the user. Returns [status, decoded JSON body or null, error or null].
 *
 * @param  array<string, string>  $headers
 */
$send = function (string $method, string $uri, array $headers, ?string $body = null) use ($app, $kernel, $user): array {
    Cache::flush();
    Once::flush();
    $app->forgetScopedInstances();

    $server = [];
    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }
    if ($body !== null) {
        $server['CONTENT_TYPE'] = 'application/json';
    }
    $request = Request::create($uri, $method, [], [], [], $server, $body);
    $app->instance('request', $request);
    $app['auth']->forgetGuards();
    $app['auth']->guard('web')->setUser($user);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    $app['auth']->guard('web')->setUser($user);

    $error = property_exists($response, 'exception') && $response->exception !== null
        ? get_class($response->exception).': '.$response->exception->getMessage()
        : null;
    $content = $response->getContent();
    $json = is_string($content) ? json_decode($content, true) : null;
    if ($error === null && $response->getStatusCode() >= 400) {
        $error = is_array($json) && isset($json['message']) ? (string) $json['message'] : 'HTTP '.$response->getStatusCode();
    }

    return [$response->getStatusCode(), is_array($json) ? $json : null, $error];
};

$started = microtime(true);
fwrite(STDERR, sprintf("Tenant %d on %s (database %s); today %s; %d pages x %d variants\n",
    $tenantId, $warehouseConnection, $warehouseDatabase, $today->toDateString(), count($pages), count($variants)));
fwrite(STDERR, sprintf("Detail pages on outlet %s and item %s\n", $outletId ?? '(none)', $itemCode ?? '(none)'));

foreach ($variants as $variant) {
    foreach ($pages as $page) {
        if (($page['periodless'] ?? false) && $variant !== $variants[0]) {
            continue;
        }

        $before = count($records);
        $errors = [];

        if ($page['ai'] ?? false) {
            $query = ($page['periodless'] ?? false) ? [] : $cardFilters($variant);
            $uri = $page['path'].($query === [] ? '' : '?'.http_build_query($query));
            $current = ['page' => $page['page'], 'endpoint' => $uri, 'variant' => $variant, 'request' => 'api'];
            [$status, , $error] = $send('GET', $uri, ['Accept' => 'application/json']);
            if ($error !== null) {
                $errors[] = "{$status} {$error}";
            }
        } else {
            $query = array_merge($periodQuery($variant), $page['query'] ?? []);
            $uri = $page['path'].($query === [] ? '' : '?'.http_build_query($query));
            $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => $inertiaVersion, 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html, application/xhtml+xml'];

            if ($page['preview'] ?? false) {
                // The slide-in: a partial visit for `preview` alone, on the page's component (ServesPreviewVisits).
                // The component comes from the page itself, read unrecorded.
                $current = null;
                [, $json] = $send('GET', $page['path'].(($q = $periodQuery($variant)) === [] ? '' : '?'.http_build_query($q)), $headers);
                $component = (string) ($json['component'] ?? '');
                $current = ['page' => $page['page'], 'endpoint' => $uri, 'variant' => $variant, 'request' => 'partial:preview'];
                [$status, $json, $error] = $send('GET', $uri, $headers + ['X-Inertia-Partial-Component' => $component, 'X-Inertia-Partial-Data' => 'preview']);
                if ($error !== null || $status !== 200) {
                    $errors[] = "{$status} ".($error ?? 'not an Inertia page');
                } elseif (($json['props']['preview'] ?? null) === null) {
                    $errors[] = 'preview resolved to null';
                }
            } else {
                $current = ['page' => $page['page'], 'endpoint' => $uri, 'variant' => $variant, 'request' => 'page'];
                [$status, $json, $error] = $send('GET', $uri, $headers);
                if ($error !== null || $status !== 200 || ! isset($json['component'])) {
                    $errors[] = "{$status} ".($error ?? 'not an Inertia page');
                } else {
                    // Then what the browser asks for once the page is up: each deferred group, its own request.
                    foreach ((array) ($json['deferredProps'] ?? []) as $group => $props) {
                        $current = ['page' => $page['page'], 'endpoint' => $uri, 'variant' => $variant, 'request' => "deferred:{$group}"];
                        [$status, , $error] = $send('GET', $uri, $headers + [
                            'X-Inertia-Partial-Component' => (string) $json['component'],
                            'X-Inertia-Partial-Data' => implode(',', (array) $props),
                        ]);
                        if ($error !== null || $status !== 200) {
                            $errors[] = "deferred:{$group} {$status} ".($error ?? '');
                        }
                    }
                }
            }
        }
        $current = null;

        $statements = array_slice($records, $before);
        $results[] = [
            'page' => $page['page'],
            'variant' => $variant,
            'statements' => count($statements),
            'ms' => array_sum(array_column($statements, 'time_ms')),
            'errors' => $errors,
        ];
        fwrite(STDERR, sprintf("  %-7s %-52s %4d stmts %9.1f ms%s\n", $variant, $page['page'], count($statements),
            array_sum(array_column($statements, 'time_ms')), $errors === [] ? '' : '  ERROR '.implode(' | ', $errors)));
    }
}

$handle = fopen($outPath, 'w') ?: exit("Cannot write {$outPath}\n");
foreach ($records as $record) {
    fwrite($handle, json_encode($record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
}
fclose($handle);

$failed = array_filter($results, fn (array $result): bool => $result['errors'] !== []);
fwrite(STDERR, sprintf("\n%d statements on %s in %.0f s -> %s\n", count($records), $warehouseConnection, microtime(true) - $started, $outPath));
fwrite(STDERR, sprintf("%d of %d page captures failed\n", count($failed), count($results)));
$other = [];
foreach ($otherConnections as $counts) {
    foreach ($counts as $connection => $count) {
        $other[$connection] = ($other[$connection] ?? 0) + $count;
    }
}
foreach ($other as $connection => $count) {
    fwrite(STDERR, "Not recorded: {$count} statements on {$connection} (the app's own database)\n");
}
exit($failed === [] ? 0 : 1);
