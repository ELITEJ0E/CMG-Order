<?php

namespace App\Automations;

use App\Customer\BusinessDay;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Moments\MemberMoments;
use App\Tenancy\CurrentTenant;
use App\Warehouse\MemberFacts;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Fires an active Automation for the Member Moments that have fallen due (K8a; slice 10, D12, D14), as its Tenant. A
 * Moment falls due at its timing after it (or before it, for a day ahead), at the Send At time, or for a dated
 * trigger with none, when quiet hours end; it is due only if that is after the Automation was switched on. Each
 * batch of those due records a run and a firing for each Moment in one transaction, fired or skipped (stale, no
 * longer so, not of its Preferred Outlets, or already reached under its once rule), then queues the run's delivery.
 * A Moment is considered once. Near tier is not a Moment: its Members are read at most hourly, and fired for once per
 * tier, at most once every 30 days; those it does not fire for are left to the next read.
 */
final class RunAutomation implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const int BATCH = 1000;

    /** A Moment due more than this many days before today is skipped and counted (D14). */
    public const int STALE_DAYS = 2;

    /** How far back a run looks for Moments due: a run missed for a while catches up, the stale skipped. */
    public const int LOOKBACK_DAYS = 7;

    /** Near tier's Members are read at most this often. */
    public const int NEAR_TIER_MINUTES = 60;

    public int $tries = 3;

    /** Queued again by `automations:run` every 5 minutes, so one per Automation is enough. */
    public int $uniqueFor = 3600;

    public function __construct(public readonly int $tenantId, public readonly int $automationId) {}

    public function uniqueId(): string
    {
        return (string) $this->automationId;
    }

    public function handle(MemberMoments $moments, MessagingSettings $messaging, MemberFacts $facts): void
    {
        CurrentTenant::run($this->tenantId, function () use ($moments, $messaging, $facts): void {
            $automation = Automation::query()->find($this->automationId);

            if ($automation === null || ! $automation->isActive()) {
                return;
            }

            $kind = $automation->trigger->moment();

            if ($kind === null) {
                $this->nearTier($automation, $moments, $facts);

                return;
            }

            $now = CarbonImmutable::now();
            $from = CarbonImmutable::instance($automation->active_since)->max($now->subDays(self::LOOKBACK_DAYS));
            [$first, $last] = $this->days($automation, $from, $now);
            $quietUntil = $messaging->rules()->quietUntil;
            $afterId = 0;

            if ($first->greaterThan($last)) {
                return;
            }

            do {
                $batch = $moments->on($kind, $first, $last, $afterId, self::BATCH);

                if ($batch === []) {
                    break;
                }

                $afterId = end($batch)['id'];
                $due = array_values(array_filter(
                    $batch,
                    fn (array $moment): bool => $this->due($automation, $moment, $quietUntil)->between($from, $now),
                ));

                if (! $this->take($automation, $due, $moments, $facts)) {
                    break;
                }
            } while (count($batch) === self::BATCH);
        });
    }

    /**
     * When the Moment falls due: its time, or for a dated trigger or a set Send At time, its day at that time, or
     * when quiet hours end; days after it, days before it, or on the 1st of its month as its timing says.
     *
     * @param  array{occurred_on: string, created_at: CarbonImmutable}  $moment
     */
    private function due(Automation $automation, array $moment, string $quietUntil): CarbonImmutable
    {
        $days = $automation->timing_value ?? 0;

        if (! $automation->trigger->isDated() && $automation->send_at === null) {
            return $moment['created_at']->addDays($days);
        }

        [$hour, $minute] = array_map(intval(...), explode(':', $automation->send_at ?? $quietUntil));

        return $this->dueDay($automation, CarbonImmutable::parse($moment['occurred_on'], BusinessDay::TIMEZONE))->setTime($hour, $minute);
    }

    /**
     * The business day the Moment that falls on `$day` is due.
     */
    private function dueDay(Automation $automation, CarbonImmutable $day): CarbonImmutable
    {
        $days = $automation->timing_value ?? 0;

        return match ($automation->timing) {
            AutomationTiming::DaysAfter => $day->addDays($days),
            AutomationTiming::DaysBefore => $day->subDays($days),
            AutomationTiming::MonthStart => $day->startOfMonth(),
            default => $day,
        };
    }

    /**
     * The days the Moments that may be due from `$from` to `$now` fall on. A Moment that happened at a time may have
     * been written days after its day, a first Visit sent late: those are read back LOOKBACK_DAYS further, to be
     * found stale.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function days(Automation $automation, CarbonImmutable $from, CarbonImmutable $now): array
    {
        $late = $automation->trigger->isDated() || $automation->send_at !== null ? 0 : self::LOOKBACK_DAYS;
        $first = $from->setTimezone(BusinessDay::TIMEZONE)->startOfDay()->subDays($late);
        $last = $now->setTimezone(BusinessDay::TIMEZONE)->startOfDay();
        $days = $automation->timing_value ?? 0;

        return match ($automation->timing) {
            AutomationTiming::DaysAfter => [$first->subDays($days), $last->subDays($days)],
            AutomationTiming::DaysBefore => [$first->addDays($days), $last->addDays($days)],
            AutomationTiming::MonthStart => [$first->day === 1 ? $first : $first->startOfMonth()->addMonthNoOverflow(), $last->endOfMonth()->startOfDay()],
            default => [$first, $last],
        };
    }

    /**
     * Records a run of the Moments due, each fired or skipped, unless an earlier run considered it, and queues its
     * delivery. Returns false when the Automation was turned off, or off and on, since it was read.
     *
     * @param  list<array{id: int, member_id: string, occurred_on: string, detail: string|null, created_at: CarbonImmutable}>  $due
     */
    private function take(Automation $automation, array $due, MemberMoments $moments, MemberFacts $facts): bool
    {
        if ($due === []) {
            return true;
        }

        $kind = $automation->trigger->moment();
        $staleBefore = BusinessDay::today()->subDays(self::STALE_DAYS);
        $stale = [];

        foreach ($due as $moment) {
            if ($this->dueDay($automation, CarbonImmutable::parse($moment['occurred_on'], BusinessDay::TIMEZONE))->lessThan($staleBefore)) {
                $stale[$moment['id']] = true;
            }
        }

        $fresh = array_values(array_filter($due, fn (array $moment): bool => ! isset($stale[$moment['id']])));
        $holding = array_flip($kind === null ? [] : $moments->holding($kind, array_column($fresh, 'id')));
        $outlets = $this->favouriteOutlets($automation, $facts, array_column($fresh, 'member_id'));

        $run = DB::transaction(function () use ($automation, $due, $stale, $holding, $outlets): AutomationRun|false|null {
            $locked = $this->lock($automation);

            if ($locked === null) {
                return false;
            }

            $considered = array_flip(AutomationFiring::query()
                ->where('automation_id', $locked->id)
                ->whereIn('moment_id', array_column($due, 'id'))
                ->pluck('moment_id')->all());
            $new = array_values(array_filter($due, fn (array $moment): bool => ! isset($considered[$moment['id']])));

            if ($new === []) {
                return null;
            }

            $rule = new OnceRule($locked, array_column($new, 'member_id'));
            $firings = [];

            foreach ($new as $moment) {
                $occasion = $this->occasion($locked->trigger, $moment);
                $skipped = match (true) {
                    isset($stale[$moment['id']]) => AutomationSkip::Stale,
                    ! isset($holding[$moment['id']]) => AutomationSkip::Changed,
                    $outlets !== null && ! in_array($outlets[$moment['member_id']] ?? null, $locked->outlets ?? [], true) => AutomationSkip::Outlet,
                    ! $rule->allows($moment['member_id'], $occasion) => AutomationSkip::Capped,
                    default => null,
                };

                if ($skipped === null) {
                    $rule->fired($moment['member_id'], $occasion);
                }

                $firings[] = [
                    'moment_id' => $moment['id'],
                    'member_id' => $moment['member_id'],
                    'occurred_on' => $moment['occurred_on'],
                    'occasion' => $occasion,
                    'skipped' => $skipped?->value,
                ];
            }

            return $this->record($locked, $firings, count($new));
        });

        if ($run === false) {
            return false;
        }

        if ($run !== null && ! $run->isSettled()) {
            DeliverAutomationRun::dispatch($this->tenantId, $run->id);
        }

        return true;
    }

    /**
     * Fires near tier for the Members within its % of their next tier now (K8a), unless it reached them for that tier
     * already, or within 30 days; read at most every NEAR_TIER_MINUTES.
     */
    private function nearTier(Automation $automation, MemberMoments $moments, MemberFacts $facts): void
    {
        if (! Cache::add("automations:{$automation->id}:near-tier", true, now()->addMinutes(self::NEAR_TIER_MINUTES))) {
            return;
        }

        $today = BusinessDay::today()->toDateString();

        foreach (array_chunk($moments->nearNextTier((int) $automation->timing_value), self::BATCH) as $near) {
            $outlets = $this->favouriteOutlets($automation, $facts, array_column($near, 'member_id'));

            if ($outlets !== null) {
                $near = array_values(array_filter($near, fn (array $member): bool => in_array($outlets[$member['member_id']] ?? null, $automation->outlets ?? [], true)));
            }

            $run = DB::transaction(function () use ($automation, $near, $today): ?AutomationRun {
                $locked = $this->lock($automation);

                if ($locked === null) {
                    return null;
                }

                $rule = new OnceRule($locked, array_column($near, 'member_id'));
                $firings = [];

                foreach ($near as $member) {
                    if ($rule->allows($member['member_id'], $member['tier'])) {
                        $rule->fired($member['member_id'], $member['tier']);
                        $firings[] = ['moment_id' => null, 'member_id' => $member['member_id'], 'occurred_on' => $today, 'occasion' => $member['tier'], 'skipped' => null];
                    }
                }

                return $firings === [] ? null : $this->record($locked, $firings, count($firings));
            });

            if ($run !== null && ! $run->isSettled()) {
                DeliverAutomationRun::dispatch($this->tenantId, $run->id);
            }
        }
    }

    /**
     * The Automation, locked, if it is on as it was read: turned off, or off and on, while its Moments were read, they
     * are not this job's to take.
     */
    private function lock(Automation $automation): ?Automation
    {
        $locked = Automation::query()->lockForUpdate()->find($automation->id);

        return $locked !== null && $locked->isActive() && $locked->active_since->equalTo($automation->active_since) ? $locked : null;
    }

    /**
     * The run and its firings, with what the Automation has now: its offer and its message.
     *
     * @param  list<array{moment_id: int|null, member_id: string, occurred_on: string, occasion: string|null, skipped: string|null}>  $firings
     */
    private function record(Automation $automation, array $firings, int $moments): AutomationRun
    {
        $now = now();
        $skipped = array_count_values(array_filter(array_column($firings, 'skipped')));
        $fired = array_filter($firings, fn (array $firing): bool => $firing['skipped'] === null);

        $run = AutomationRun::query()->create([
            'automation_id' => $automation->id,
            'moments' => $moments,
            'members' => count(array_unique(array_column($fired, 'member_id'))),
            'stale' => $skipped[AutomationSkip::Stale->value] ?? 0,
            'capped' => $skipped[AutomationSkip::Capped->value] ?? 0,
            'changed' => $skipped[AutomationSkip::Changed->value] ?? 0,
            'other_outlet' => $skipped[AutomationSkip::Outlet->value] ?? 0,
            ...$automation->only(Automation::OFFER_COLUMNS),
            'message' => $automation->message(),
            // A run that fires for no one has nothing to deliver.
            'delivered_at' => $fired === [] ? $now : null,
        ]);

        AutomationFiring::query()->insert(array_map(fn (array $firing): array => [
            'tenant_id' => $automation->tenant_id,
            'automation_id' => $automation->id,
            'automation_run_id' => $run->id,
            ...$firing,
            'fired_at' => $now,
        ], $firings));

        if ($fired !== [] && $automation->first_fired_at === null) {
            $automation->forceFill(['first_fired_at' => $now])->save();
        }

        return $run;
    }

    /**
     * What its once rule counts once beyond the Moment itself: a birthday's year, or the tier reached.
     *
     * @param  array{occurred_on: string, detail: string|null}  $moment
     */
    private function occasion(AutomationTrigger $trigger, array $moment): ?string
    {
        return match ($trigger) {
            AutomationTrigger::Birthday => substr($moment['occurred_on'], 0, 4),
            AutomationTrigger::TierUp => $moment['detail'],
            default => null,
        };
    }

    /**
     * Each Member's preferred outlet as the warehouse has it, or null when the Automation is for every outlet. A Member
     * the warehouse has not seen yet has none, so is not of any.
     *
     * @param  list<string>  $memberIds
     * @return array<string, string|null>|null
     */
    private function favouriteOutlets(Automation $automation, MemberFacts $facts, array $memberIds): ?array
    {
        if ($automation->outlets === null) {
            return null;
        }

        return $memberIds === [] ? [] : $facts->profiles()
            ->whereIn('member_id', array_values(array_unique($memberIds)))
            ->pluck('favourite_outlet_id', 'member_id')
            ->all();
    }
}
