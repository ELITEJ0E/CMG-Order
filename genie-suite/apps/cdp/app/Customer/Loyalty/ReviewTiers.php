<?php

namespace App\Customer\Loyalty;

use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use App\Tenancy\CurrentTenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * The daily tier review (D2, HITL 35), for every Tenant whose programme is on: Members whose 12 months on their tier
 * were up by the programme's latest review day (the first of the month, quarter or year), and Members whose tier the
 * programme no longer has, get the tier their qualifying points give, as the programme moves them down. Run daily, a
 * review day the run missed is made up the day after.
 */
#[Signature('loyalty:review-tiers')]
#[Description('Review the tiers of Members whose 12 months were up by the latest review day')]
final class ReviewTiers extends Command
{
    public function handle(MemberTiers $tiers): int
    {
        $today = BusinessDay::today();
        $reviewed = 0;

        foreach (MemberPoints::query()->withoutGlobalScope('tenant')->distinct()->orderBy('tenant_id')->pluck('tenant_id') as $tenantId) {
            $reviewed += CurrentTenant::run($tenantId, function () use ($tiers, $today): int {
                $programme = ProgrammeVersion::current();

                if (! $programme->enabled) {
                    return 0;
                }

                $due = MemberPoints::query()
                    ->whereNotNull('tier')
                    ->where(fn (Builder $query) => $query
                        ->where('tier_review_on', '<=', $programme->tier_review->lastOnOrBefore($today)->toDateString())
                        ->orWhereNotIn('tier', array_column($programme->tiers, 'code')))
                    ->pluck('member_id');

                foreach ($due as $memberId) {
                    CustomerDatabase::transaction(fn () => $tiers->review(MemberPoints::lockFor($memberId), $programme, $today));
                }

                return $due->count();
            });
        }

        $this->components->info("Reviewed {$reviewed} ".str('Member')->plural($reviewed).'.');

        return self::SUCCESS;
    }
}
