<?php

namespace App\Automations\Builder;

use App\Automations\AutomationTrigger;
use App\Campaigns\Builder\ReachEstimate;
use App\Customer\BusinessDay;
use App\Customer\Moments\MemberMoments;
use App\Segments\Rules;

/**
 * Who an Automation would message in a month and what it would cost (`campaign-builder.html` `figs()` with `auto`,
 * K8b): the Members its trigger happened to over the last 30 days, or will over the next 30 for a birthday and expiring
 * points, whose Moments are written ahead; for near tier, those within its share of the next tier now. Then, as a
 * Campaign's Reach and Cost (ReachEstimate), those the Member facts know, narrowed to the Preferred Outlet, each on the
 * first of its channels that reaches them. An Automation does no 14-day overlap check of its own (`clash()`).
 */
final readonly class AutomationReach
{
    /** The days a month of the trigger is counted over. */
    public const int MONTH_DAYS = 30;

    /** Near tier's share when the plan has none yet: its first preset. */
    private const int NEAR_TIER_PERCENT = 10;

    public function __construct(private ReachEstimate $estimate, private MemberMoments $moments) {}

    /**
     * @return array{asOf: string|null, members: int, will: int, by: array<string, int>, reachable: array<string, int>, noConsent: int, noChannel: int, outletOut: int, smsNoApp: int, overlap: null, cost: int, costBy: array<string, int>, whatsappDailyLimit: int|null}|null null without a trigger
     */
    public function of(AutomationPlan $plan): ?array
    {
        if ($plan->trigger === null) {
            return null;
        }

        return [
            ...$this->estimate->figures($plan->message, Rules::everyone(), $plan->outlets, $this->month($plan)),
            'overlap' => null,
        ];
    }

    /**
     * The Members the trigger happens to in a month.
     *
     * @return list<string>
     */
    private function month(AutomationPlan $plan): array
    {
        $trigger = $plan->trigger;
        $moment = $trigger?->moment();

        if ($moment === null) {
            $percent = $trigger === AutomationTrigger::NearTier && $plan->timingValue !== null
                && $plan->timingValue >= AutomationTrigger::CUSTOM_PERCENT[0] && $plan->timingValue <= AutomationTrigger::CUSTOM_PERCENT[1]
                ? $plan->timingValue
                : self::NEAR_TIER_PERCENT;

            return array_values(array_unique(array_column($this->moments->nearNextTier($percent), 'member_id')));
        }

        $today = BusinessDay::today();

        return in_array($trigger, [AutomationTrigger::Birthday, AutomationTrigger::PointsExpiring], true)
            ? $this->moments->membersOn($moment, $today, $today->addDays(self::MONTH_DAYS - 1))
            : $this->moments->membersOn($moment, $today->subDays(self::MONTH_DAYS), $today->subDay());
    }
}
