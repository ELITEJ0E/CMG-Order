<?php

namespace App\Warehouse;

use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantNotSet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * The CDP's facts about its Members in the warehouse, for the current Tenant only. The marts hold every Tenant and
 * have no BelongsToTenant, so every query on them starts here.
 *
 * Each query reads a subquery limited to the current Tenant, under the mart's own name, so no condition, `orWhere`
 * or join added to it can reach another Tenant's rows.
 */
final class MemberFacts
{
    public const PROFILE = 'cdp_member_profile';

    public const DAILY = 'cdp_member_daily';

    public const POINTS_DAILY = 'cdp_member_points_daily';

    public const POINTS_EXPIRING = 'cdp_member_points_expiring';

    public const APP_DAYS = 'cdp_member_app_days';

    public function __construct(private readonly CurrentTenant $tenant) {}

    /**
     * One row per Member, Members who never visited included.
     *
     * @throws TenantNotSet
     */
    public function profiles(): Builder
    {
        return $this->scoped(self::PROFILE);
    }

    /**
     * The profiles of the Members there were on the as-of date, as the stage history counts them (slice 12): a Member
     * who joined after it is left out, unless their first Visit came before they joined.
     *
     * @throws TenantNotSet
     */
    public function profilesOn(CarbonImmutable $asOf): Builder
    {
        return $this->profiles()->where(fn (Builder $query) => $query
            ->where('joined_on', '<=', $asOf->toDateString())
            ->orWhereNotNull('first_visit_on'));
    }

    /**
     * Visits and amount collected per Member, business date, outlet, channel and order type.
     *
     * @throws TenantNotSet
     */
    public function daily(): Builder
    {
        return $this->scoped(self::DAILY);
    }

    /**
     * Points earned and redeemed per Member and business date.
     *
     * @throws TenantNotSet
     */
    public function pointsDaily(): Builder
    {
        return $this->scoped(self::POINTS_DAILY);
    }

    /**
     * Points left to expire per Member and expiry day after the as-of date, as of the load rather than the as-of date.
     *
     * @throws TenantNotSet
     */
    public function pointsExpiring(): Builder
    {
        return $this->scoped(self::POINTS_EXPIRING);
    }

    /**
     * The days each Member used the mobile app or the mini program (`app`), once a day per app (HITL 14).
     *
     * @throws TenantNotSet
     */
    public function appDays(): Builder
    {
        return $this->scoped(self::APP_DAYS);
    }

    private function scoped(string $mart): Builder
    {
        return WarehouseDatabase::forTenant($mart, $this->tenant->id());
    }
}
