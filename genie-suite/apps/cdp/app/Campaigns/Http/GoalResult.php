<?php

namespace App\Campaigns\Http;

use App\Campaigns\Builder\CampaignPlan;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignFunnel;
use App\Campaigns\CampaignGoal;
use App\Tenancy\TenantNotSet;
use App\Warehouse\GoalFigures;

/**
 * A Campaign's Goal Result (CDP prototype v1.1 `campaign.html` goalCard, K6b): the one figure its goal is judged on,
 * and, where the goal compares, what it was before. Each goal's measure (`campaigns-data.js` SCOPE):
 *
 * - Win back: the lapsing Members messaged who ordered again within 14 days (Ordered After).
 * - Sign-ups: those who joined since it started and then used the code, and their share of the code's uses.
 * - First-timers: new Members messaged whose second order came within 30 days of joining.
 * - Average spend: the messaged Members' average order, the 4 weeks before against the 14 days after.
 * - Regulars: orders per messaged Member a month, the month before against the month after.
 * - Quiet time: Members' orders in its hours on its days, messaged or not, a week on average, before and since.
 * - One outlet: Members' sales there, messaged or not, a week on average, before and since.
 * - Festive: Members' sales over its days, messaged or not, against the same days a year before.
 * - A menu item: the units bought need the item named on the Campaign, which it is not yet, so the card has no figure.
 *
 * An announcement and a Campaign from scratch have none. Money is in sen.
 */
final readonly class GoalResult
{
    public function __construct(private GoalFigures $figures) {}

    /**
     * @param  string  $startedOn  its first message's business date, or a self-promote Campaign's first day
     * @param  string  $until  the last Closed Day it can count, or its last day, whichever is first
     * @return array{figure: float|int|null, before: float|int|null, unit: string, share?: float|null}|null
     *
     * @throws TenantNotSet
     */
    public function of(Campaign $campaign, ?CampaignFunnel $funnel, string $startedOn, string $until): ?array
    {
        $details = $campaign->goal_details ?? [];

        return match ($campaign->goal) {
            CampaignGoal::WinBack => ['figure' => $funnel?->orderedAfter, 'before' => null, 'unit' => 'members'],
            CampaignGoal::SignUps => ['figure' => ($new = $this->figures->newMembers($campaign->id, $startedOn))['members'], 'before' => null, 'unit' => 'members', 'share' => $new['share']],
            CampaignGoal::FirstTimers => ['figure' => $this->figures->secondOrders($campaign->id), 'before' => null, 'unit' => 'members'],
            CampaignGoal::AverageSpend => self::compared($this->figures->averageOrder($campaign->id), 'average_order'),
            CampaignGoal::Regulars => self::compared($this->figures->ordersPerMember($campaign->id, $startedOn), 'orders_per_member'),
            CampaignGoal::QuietTime => self::compared($this->figures->weeklyOrdersAt(self::hours($details), self::weekdays($details['days'] ?? []), $startedOn, $until), 'orders_a_week'),
            CampaignGoal::OneOutlet => ($details['outlet'] ?? null) === null ? null
                : self::compared($this->figures->weeklySalesAt($details['outlet'], $startedOn, $until), 'sales_a_week'),
            CampaignGoal::Festive => self::compared($this->figures->salesOnAndAYearBefore($startedOn, $until), 'sales_last_year'),
            CampaignGoal::MenuItem => ['figure' => null, 'before' => null, 'unit' => 'units'],
            default => null,
        };
    }

    /**
     * @param  array{before: float|int|null, after: float|int|null}  $figures
     * @return array{figure: float|int|null, before: float|int|null, unit: string}
     */
    private static function compared(array $figures, string $unit): array
    {
        return ['figure' => $figures['after'], 'before' => $figures['before'], 'unit' => $unit];
    }

    /**
     * The hours its orders count in: those its dayparts or its own hours cover, by the hour an order was completed.
     *
     * @param  array<string, mixed>  $details
     * @return list<int>
     */
    private static function hours(array $details): array
    {
        $spans = isset($details['hours'][0], $details['hours'][1])
            ? [$details['hours']]
            : array_values(array_intersect_key(CampaignPlan::DAYPARTS, array_flip($details['dayparts'] ?? [])));
        $hours = [];

        foreach ($spans as [$from, $to]) {
            $first = (int) substr($from, 0, 2);
            $last = (int) ceil(((int) substr($to, 0, 2) * 60 + (int) substr($to, 3, 2)) / 60) - 1;
            $hours = [...$hours, ...range($first, max($first, $last))];
        }

        return array_values(array_unique($hours));
    }

    /**
     * @param  list<string>  $days
     * @return list<int> ISO weekdays, Monday 1
     */
    private static function weekdays(array $days): array
    {
        return array_values(array_map(fn (string $day): int => array_search($day, CampaignPlan::DAYS, true) + 1, array_intersect($days, CampaignPlan::DAYS)));
    }
}
