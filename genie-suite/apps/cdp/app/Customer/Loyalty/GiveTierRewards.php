<?php

namespace App\Customer\Loyalty;

use App\Customer\BusinessDay;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The daily tier rewards (HITL 40), for every Tenant whose programme is on and who has the Mobile App: each month's
 * and each birthday month's Vouchers to the Members on a tier that gives them, and any reward on reaching a tier a job
 * did not give. Run daily after the tier review, so a Member moved down that night has the tier they are on now; a day
 * the run missed is made up the next, within the month.
 */
#[Signature('loyalty:tier-rewards')]
#[Description('Give tier rewards: monthly, in the birthday month, and any on reaching a tier not given yet')]
final class GiveTierRewards extends Command
{
    public function handle(TierRewards $rewards): int
    {
        $today = BusinessDay::today();
        $given = 0;

        foreach (ProgrammeVersion::query()->withoutGlobalScope('tenant')->distinct()->orderBy('tenant_id')->pluck('tenant_id') as $tenantId) {
            try {
                $given += CurrentTenant::run($tenantId, fn (): int => $rewards->run($today));
            } catch (TenantDirectoryUnavailable $exception) {
                report($exception);
            }
        }

        $this->components->info("Gave {$given} tier ".str('reward')->plural($given).'.');

        return self::SUCCESS;
    }
}
