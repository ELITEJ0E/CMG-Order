<?php

namespace App\Automations;

use App\Customer\BusinessDay;
use App\Customer\Moments\MemberMoments;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use App\Warehouse\FactsAsOf;
use App\Warehouse\MemberFacts;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Compares each Member's rhythm in the Customer API, which the lapsed trigger and All Members read, with the
 * warehouse's, which Segments and the Lifecycle page read (slice 10, D13; slice 15, D5): the Usual Gap, Visits, what
 * they spent (net of refunds), and the Lifecycle Stage on the as-of date. The same rules live in PHP and in dbt, and
 * they must agree. Members with an order recorded or changed after the as-of date (a Visit, or a void or refund of an
 * older order) are left out, since the warehouse may not have seen it yet. Differences are logged.
 * Scheduled hourly; it checks each night's facts once, whenever they are built.
 */
#[Signature('rhythms:check {--force : Check even if these facts were checked}')]
#[Description('Compare the Members\' rhythms in the Customer API with the warehouse\'s')]
final class CheckRhythms extends Command
{
    public const string CHECKED = 'rhythms:checked-as-of';

    /** The Member IDs logged per Tenant, at most. */
    public const int SAMPLE = 20;

    public function handle(MemberMoments $moments, MemberFacts $facts): int
    {
        $asOf = FactsAsOf::latest();

        if ($asOf === null || (! $this->option('force') && Cache::get(self::CHECKED) === $asOf->date->toDateString())) {
            $this->components->info('Nothing new to check.');

            return self::SUCCESS;
        }

        $differ = 0;

        foreach (Tenant::query()->orderBy('id')->pluck('id') as $tenantId) {
            $differ += CurrentTenant::run($tenantId, fn (): int => $this->check($tenantId, $moments, $facts, $asOf->date->toDateString()));
        }

        Cache::forever(self::CHECKED, $asOf->date->toDateString());
        $this->components->info("{$differ} ".str('Member')->plural($differ)." differ as of {$asOf->date->toDateString()}.");

        return self::SUCCESS;
    }

    /**
     * @return int the Members whose rhythm differs
     */
    private function check(int $tenantId, MemberMoments $moments, MemberFacts $facts, string $asOf): int
    {
        $differ = [];

        $facts->profiles()->whereNotNull('last_visit_on')->orderBy('member_id')->select(['member_id', 'usual_gap_days', 'visits_total', 'collected_total', 'lifecycle_stage'])
            ->chunk(1000, function ($profiles) use ($moments, $asOf, &$differ): void {
                $memberIds = $profiles->pluck('member_id')->all();
                $rhythms = $moments->rhythms($memberIds, CarbonImmutable::parse($asOf));
                // From the end of the as-of date, in the Tenants' time.
                $changed = array_flip($moments->ordersChangedSince($memberIds, CarbonImmutable::parse($asOf, BusinessDay::TIMEZONE)->addDay()));

                foreach ($profiles as $profile) {
                    if (isset($changed[$profile->member_id])) {
                        continue;
                    }

                    $rhythm = $rhythms[$profile->member_id] ?? null;

                    if (self::differs($rhythm, $profile)) {
                        $differ[] = $profile->member_id;
                    }
                }
            });

        if ($differ !== []) {
            Log::warning('rhythms:check: rhythms differ between the Customer API and the warehouse', [
                'tenant_id' => $tenantId,
                'as_of' => $asOf,
                'members' => count($differ),
                'sample' => array_slice($differ, 0, self::SAMPLE),
            ]);
        }

        return count($differ);
    }

    /**
     * @param  array{usual_gap_days: string|null, visits: int, spent: int, stage: string}|null  $rhythm
     */
    private static function differs(?array $rhythm, object $profile): bool
    {
        return self::gap($rhythm['usual_gap_days'] ?? null) !== self::gap($profile->usual_gap_days)
            || ($rhythm['visits'] ?? 0) !== (int) $profile->visits_total
            || ($rhythm['spent'] ?? 0) !== (int) $profile->collected_total
            || ($rhythm['stage'] ?? 'never_visited') !== $profile->lifecycle_stage;
    }

    private static function gap(string|float|null $days): ?string
    {
        return $days === null ? null : number_format((float) $days, 1, '.', '');
    }
}
