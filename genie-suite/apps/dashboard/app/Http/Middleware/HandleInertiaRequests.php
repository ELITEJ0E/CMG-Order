<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Dashboard\BusinessDay;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\DataHorizon;
use App\Services\Dashboard\LiveHour;
use App\Services\Detail\DetailPreviews;
use App\Services\Outlets\OutletDirectory;
use App\Services\Sync\TenantSync;
use App\Support\CdpAccess;
use Closure;
use Genie\Auth\Access\Permission;
use Genie\Auth\GenieAuthServiceProvider;
use Genie\Auth\Identity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * The page's URL as the browser sent it. Inertia's default, `fullUrl()`,
     * sorts the query and encodes its commas, which would turn
     * `?period=2026-07&outlets=140001,140008` into `?outlets=140001%2C140008&period=2026-07`
     * in the address bar.
     */
    public function urlResolver(): Closure
    {
        return fn (Request $request): string => $request->getRequestUri();
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user()?->loadMissing('tenant');
        $filters = DashboardFilters::fromRequest($request);

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'locale' => app()->getLocale(),
            // The merchants' timezone, which business dates and times are read in.
            'timezone' => config('dashboard.business_timezone'),
            // Every page's filters, read from its URL here and only here; a page
            // that passes its own `filters` prop overrides these with the same.
            'filters' => $filters->toArray(),
            'defaultFilters' => (new DashboardFilters(tenantId: $filters->tenantId()))->toArray(),
            // The Tenant's first day with figures: the Period filter's "Data available" and its lower bound.
            'dataFrom' => fn () => $filters->tenantId() !== null ? app(DataHorizon::class)->firstDay($filters->tenantId()) : null,
            // Against Today, the hour its comparison runs to (HITL 39), for the Compare hover's time.
            'comparedTo' => fn () => $filters->periodIsToday && $filters->tenantId() !== null
                ? app(LiveHour::class)->comparedTo($filters->tenantId())
                : null,
            'features' => [
                'cdp' => CdpAccess::granted($request),
            ],
            // The detail slide-in the URL names (`?preview=outlet:<id>`), resolved
            // only when asked for, so opening one is a partial visit for `preview`.
            'preview' => fn () => $request->filled('preview') ? app(DetailPreviews::class)->resolve($request) : null,
            'sync' => fn () => $filters->tenantId() !== null ? app(TenantSync::class)->state($filters->tenantId()) : null,
            'auth' => [
                'mode' => GenieAuthServiceProvider::sso() ? 'sso' : 'local',
                'accountUrl' => GenieAuthServiceProvider::sso() ? rtrim((string) config('genie-auth.issuer'), '/').'/account' : null,
                // What the user's roles let them do (the catalogue's permissions, AppServiceProvider).
                'can' => [
                    'export' => $user !== null && Gate::allows(Permission::ExportDashboard->value),
                ],
                'user' => $user ? [
                    'name' => $user->name,
                    'email' => $user->email,
                    'initials' => strtoupper(collect(preg_split('/\s+/', trim($user->name)))
                        ->filter()
                        ->map(fn (string $part) => mb_substr($part, 0, 1))
                        ->join('')),
                    'tenantName' => $user->tenant?->tenant_name,
                    // Under the Tenant's name in the rail ("78 outlets").
                    'outletCount' => fn () => $filters->tenantId() !== null
                        ? OutletDirectory::tradingCount($filters->tenantId(), BusinessDay::today())
                        : null,
                    'tenantInitial' => $user->tenant?->tenant_name
                        ? mb_strtoupper(mb_substr($user->tenant->tenant_name, 0, 1))
                        : null,
                    'role' => self::roleLabel($request),
                ] : null,
            ],
        ];
    }

    /**
     * In SSO mode, the user's role from the shared catalogue; local mode has no role model yet.
     */
    private static function roleLabel(Request $request): string
    {
        $role = Identity::current($request)?->catalogueRoles()[0] ?? null;

        return $role !== null ? __($role->label()) : User::DEFAULT_ROLE;
    }
}
