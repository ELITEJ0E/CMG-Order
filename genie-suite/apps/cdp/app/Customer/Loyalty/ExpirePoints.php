<?php

namespace App\Customer\Loyalty;

use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use App\Tenancy\CurrentTenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Expires the points lots that are due today or before, for every Tenant (D3): one `expire` entry per Member.
 */
#[Signature('loyalty:expire-points')]
#[Description('Expire the points lots that are due')]
final class ExpirePoints extends Command
{
    public function handle(PointsLedger $ledger): int
    {
        $today = BusinessDay::today();
        $expired = 0;

        PointLot::query()->withoutGlobalScope('tenant')
            ->where('remaining', '>', 0)
            ->where('expires_on', '<=', $today->toDateString())
            ->distinct()
            ->orderBy('tenant_id')
            ->orderBy('member_id')
            ->get(['tenant_id', 'member_id'])
            ->each(function (PointLot $due) use ($ledger, $today, &$expired): void {
                $expired += CurrentTenant::run($due->tenant_id, fn (): int => CustomerDatabase::transaction(
                    fn (): int => $ledger->expire(MemberPoints::lockFor($due->member_id), $today),
                ));
            });

        $this->components->info("Expired {$expired} ".str('point')->plural($expired).'.');

        return self::SUCCESS;
    }
}
