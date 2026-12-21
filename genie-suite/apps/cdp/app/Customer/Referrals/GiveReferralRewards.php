<?php

namespace App\Customer\Referrals;

use App\Tenancy\CurrentTenant;
use Genie\Auth\Tenants\TenantDirectoryUnavailable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The daily referral run (D5), for every Tenant with referrals and the Mobile App: a first order a job missed, and
 * rewards that could not be given yet, tried again for Referrals::RETRY_DAYS.
 */
#[Signature('referrals:rewards')]
#[Description('Give referral rewards a job missed, and try again those that could not be given')]
final class GiveReferralRewards extends Command
{
    public function handle(Referrals $referrals): int
    {
        $settled = 0;

        foreach (Referral::query()->withoutGlobalScope('tenant')->distinct()->orderBy('tenant_id')->pluck('tenant_id') as $tenantId) {
            try {
                $settled += CurrentTenant::run($tenantId, fn (): int => $referrals->run());
            } catch (TenantDirectoryUnavailable $exception) {
                report($exception);
            }
        }

        $this->components->info("Looked at {$settled} ".str('referral')->plural($settled).'.');

        return self::SUCCESS;
    }
}
