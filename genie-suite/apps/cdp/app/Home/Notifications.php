<?php

namespace App\Home;

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Broadcasting\Whatsapp\TemplateStatus;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignStatus;
use App\Campaigns\CampaignTiming;
use App\Customer\BusinessDay;
use App\Customer\Loyalty\ProgrammeTerms;
use App\Customer\Vouchers\HomeVouchers;
use App\Tenancy\CurrentTenant;
use App\Warehouse\FactsAsOf;
use App\Warehouse\LifecycleHistory;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * The top bar's notifications (CDP prototype v1.1 `notes()`, `wireBell`): what needs staff's attention, worked out from
 * the records each time, never stored. Members slipping into Lapsing; what is coming up in the next UPCOMING_DAYS (a
 * Campaign's scheduled send, a Voucher's first day, the loyalty programme's saved change); Campaigns ending in the next
 * ENDING_DAYS; Vouchers whose copies have reached NEAR_CAP of their cap; and WhatsApp templates Meta rejected or has
 * still to review. One flat list, the latest day first, module order (MODULES) breaking ties.
 *
 * Each alert is for the staff who may open its page, and Vouchers' for Tenants with the Mobile App. An alert's ID is
 * stable while it says the same thing, so the bell's dot shows only for one the person has not seen
 * (NotificationRead): opening the panel marks every alert in it seen.
 */
final readonly class Notifications
{
    /** How far ahead the coming-up alerts look, today included. */
    public const int UPCOMING_DAYS = 14;

    /** How far ahead a Campaign's last day counts as soon. */
    public const int ENDING_DAYS = 7;

    /** The share of its cap a Voucher's copies reach to be near it. */
    public const float NEAR_CAP = 0.9;

    /** The modules, in the order that breaks a tie between two alerts of the same day. */
    public const array MODULES = ['members', 'campaigns', 'vouchers', 'loyalty'];

    /** The most alert IDs a person's read state keeps. */
    public const int MAX_SEEN = 500;

    public function __construct(
        private CurrentTenant $tenant,
        private LifecycleHistory $lifecycle,
        private HomeVouchers $vouchers,
        private ProgrammeTerms $programme,
    ) {}

    /**
     * Every alert now, the latest day first. `day` is the day it is about (today for one that is about no day), `when`
     * its time line after the module, and `line` its one sentence.
     *
     * @return list<array{id: string, module: string, day: string, title: string, when: string, line: string, href: string}>
     */
    public function current(): array
    {
        $today = BusinessDay::today();
        $alerts = [
            ...$this->slipping(),
            ...$this->scheduledSends($today),
            ...$this->campaignsEnding($today),
            ...(Gate::allows(Entitlement::MobileApp->value) ? [...$this->voucherStarts($today), ...$this->vouchersNearCap($today)] : []),
            ...(Gate::allows(Permission::ConfigureLoyalty->value) ? $this->ruleChange($today) : []),
            ...(Gate::allows(Permission::ManageCampaigns->value) ? $this->templates($today) : []),
        ];

        usort($alerts, fn (array $a, array $b): int => [$b['day'], array_search($a['module'], self::MODULES, true)]
            <=> [$a['day'], array_search($b['module'], self::MODULES, true)]);

        return $alerts;
    }

    /**
     * Whether any alert now is one the person has not seen.
     *
     * @param  list<array{id: string}>  $alerts
     */
    public function unread(int $userId, array $alerts): bool
    {
        $seen = array_flip($this->seen($userId));

        foreach ($alerts as $alert) {
            if (! isset($seen[$alert['id']])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Marks the alerts seen: those the person had in front of them, in place of the ones they saw before.
     *
     * @param  list<string>  $ids
     */
    public function read(int $userId, array $ids): void
    {
        NotificationRead::query()->upsert(
            [[
                'tenant_id' => $this->tenant->id(),
                'user_id' => $userId,
                'seen' => json_encode(array_values(array_unique(array_slice($ids, 0, self::MAX_SEEN)))),
                'read_at' => now(),
            ]],
            ['tenant_id', 'user_id'],
            ['seen', 'read_at'],
        );
    }

    /**
     * @return list<string>
     */
    private function seen(int $userId): array
    {
        return NotificationRead::query()->where('user_id', $userId)->first()?->seen ?? [];
    }

    /**
     * Members slipping: how many were Lapsing at the end of the day the warehouse's facts are as of. A warehouse that
     * can't be read leaves it out (and reported) rather than failing the panel.
     *
     * @return list<array<string, string>>
     */
    private function slipping(): array
    {
        try {
            $asOf = FactsAsOf::latest()?->date;
            $lapsing = $asOf === null ? 0 : (int) $this->lifecycle->daily()
                ->where('business_date', $asOf->toDateString())
                ->where('stage', 'lapsing')
                ->sum('members');
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }

        if ($asOf === null || $lapsing === 0) {
            return [];
        }

        return [[
            'id' => "L-lapsing-{$asOf->toDateString()}",
            'module' => 'members',
            'day' => $asOf->toDateString(),
            'title' => __('Members slipping'),
            'when' => __('as at :day', ['day' => self::date($asOf)]),
            'line' => trans_choice('{1} :count member is Lapsing: quiet for 2 to 3 times their usual gap.|[2,*] :count members are Lapsing: quiet for 2 to 3 times their usual gap.', $lapsing, ['count' => number_format($lapsing)]),
            'href' => '/lifecycle',
        ]];
    }

    /**
     * Each Campaign's send scheduled in the coming days.
     *
     * @return list<array<string, string>>
     */
    private function scheduledSends(CarbonImmutable $today): array
    {
        return Broadcast::query()
            ->whereNotNull('campaign_id')
            ->where('status', BroadcastStatus::Scheduled)
            // From today's first moment in Malaysia to the last day's last, as UTC: the column is kept in UTC.
            ->where('send_at', '>=', CarbonImmutable::parse($today->toDateString(), BusinessDay::TIMEZONE)->utc())
            ->where('send_at', '<', CarbonImmutable::parse($today->addDays(self::UPCOMING_DAYS)->toDateString(), BusinessDay::TIMEZONE)->utc())
            ->with('campaign:id,name')
            ->orderBy('send_at')->orderBy('id')
            ->get(['id', 'campaign_id', 'send_at'])
            ->map(function (Broadcast $broadcast): array {
                $day = BusinessDay::on($broadcast->send_at);

                return [
                    'id' => "U-send-{$broadcast->id}-{$day->toDateString()}",
                    'module' => 'campaigns',
                    'day' => $day->toDateString(),
                    'title' => __('Scheduled send'),
                    'when' => self::date($day),
                    'line' => __(':name sends.', ['name' => (string) $broadcast->campaign?->name]),
                    'href' => "/campaigns/{$broadcast->campaign_id}",
                ];
            })
            ->all();
    }

    /**
     * Campaigns running over days whose last day is in the coming week, today included. A Campaign of one day ends the
     * day it starts, which is no news.
     *
     * @return list<array<string, string>>
     */
    private function campaignsEnding(CarbonImmutable $today): array
    {
        return Campaign::query()
            ->whereIn('status', [CampaignStatus::Scheduled, CampaignStatus::Running, CampaignStatus::Paused])
            ->whereIn('timing', [CampaignTiming::Repeating, CampaignTiming::SelfPromote])
            ->whereBetween('ends_on', [$today->toDateString(), $today->addDays(self::ENDING_DAYS)->toDateString()])
            ->where(fn ($query) => $query->whereNull('starts_on')->orWhereColumn('starts_on', '<>', 'ends_on'))
            ->orderBy('ends_on')->orderBy('id')
            ->get(['id', 'name', 'ends_on'])
            ->map(fn (Campaign $campaign): array => [
                'id' => "E-{$campaign->id}-{$campaign->ends_on?->toDateString()}",
                'module' => 'campaigns',
                'day' => (string) $campaign->ends_on?->toDateString(),
                'title' => __('Campaign ends soon'),
                'when' => self::date($campaign->ends_on),
                'line' => __(':name ends on :day.', ['name' => $campaign->name, 'day' => self::date($campaign->ends_on)]),
                'href' => "/campaigns/{$campaign->id}",
            ])
            ->all();
    }

    /**
     * Each Voucher whose first day is in the coming days.
     *
     * @return list<array<string, string>>
     */
    private function voucherStarts(CarbonImmutable $today): array
    {
        $last = $today->addDays(self::UPCOMING_DAYS - 1);

        return collect($this->vouchers->between($today, $last))
            ->filter(fn (array $voucher): bool => $voucher['from'] >= $today->toDateString())
            ->map(fn (array $voucher): array => [
                'id' => "U-voucher-{$voucher['id']}-{$voucher['from']}",
                'module' => 'vouchers',
                'day' => $voucher['from'],
                'title' => __('Voucher starts'),
                'when' => self::date(CarbonImmutable::parse($voucher['from'])),
                'line' => __(':name starts.', ['name' => $voucher['name']]),
                'href' => "/vouchers/{$voucher['id']}",
            ])
            ->values()
            ->all();
    }

    /**
     * Each Voucher near its cap. Its cap counts the copies given, so what is left is copies to give.
     *
     * @return list<array<string, string>>
     */
    private function vouchersNearCap(CarbonImmutable $today): array
    {
        return array_map(fn (array $voucher): array => [
            'id' => "C-{$voucher['id']}",
            'module' => 'vouchers',
            'day' => $today->toDateString(),
            'title' => __('Voucher near its cap'),
            'when' => __(':issued of :cap', ['issued' => number_format($voucher['issued']), 'cap' => number_format($voucher['cap'])]),
            'line' => trans_choice('{0} :name has no copies left to give.|{1} :name has 1 copy left to give.|[2,*] :name has :count copies left to give.', max(0, $voucher['cap'] - $voucher['issued']), [
                'name' => $voucher['name'],
                'count' => number_format(max(0, $voucher['cap'] - $voucher['issued'])),
            ]),
            'href' => "/vouchers/{$voucher['id']}",
        ], $this->vouchers->nearCap(self::NEAR_CAP));
    }

    /**
     * The loyalty programme's change saved to start in the coming days: its rules and tier benefits start together.
     *
     * @return list<array<string, string>>
     */
    private function ruleChange(CarbonImmutable $today): array
    {
        $waiting = $this->programme->waiting();

        if ($waiting === null || $waiting['startsOn'] > $today->addDays(self::UPCOMING_DAYS - 1)->toDateString()) {
            return [];
        }

        return [[
            'id' => "U-rules-{$waiting['version']}-{$waiting['startsOn']}",
            'module' => 'loyalty',
            'day' => $waiting['startsOn'],
            'title' => __('Rule change takes effect'),
            'when' => self::date(CarbonImmutable::parse($waiting['startsOn'])),
            'line' => __('The saved changes to the loyalty rules and tier benefits take effect.'),
            'href' => '/loyalty',
        ]];
    }

    /**
     * Each WhatsApp template in use whose latest version Meta rejected, with Meta's reason, or has still to review.
     *
     * @return list<array<string, string>>
     */
    private function templates(CarbonImmutable $today): array
    {
        return WhatsappTemplate::query()->active()
            ->whereHas('latest', fn ($latest) => $latest->whereIn('status', [TemplateStatus::Waiting, TemplateStatus::Rejected]))
            ->with('latest')
            ->orderBy('name')->orderBy('id')
            ->get()
            ->map(function (WhatsappTemplate $template) use ($today): array {
                $rejected = $template->latest->status === TemplateStatus::Rejected;
                $reason = $rejected ? trim((string) $template->latest->rejection, " \t\n.") : '';

                return [
                    'id' => "T-{$template->latest->id}-{$template->latest->status->value}",
                    'module' => 'campaigns',
                    'day' => $today->toDateString(),
                    'title' => $rejected ? __('WhatsApp template rejected') : __('WhatsApp template waiting for Meta'),
                    'when' => $rejected ? __('rejected') : __('waiting'),
                    'line' => $reason === '' ? __(':name.', ['name' => $template->name]) : __(':name: :reason.', ['name' => $template->name, 'reason' => $reason]),
                    'href' => "/messaging/templates/{$template->id}",
                ];
            })
            ->all();
    }

    /** A day as the panel writes it: 14 Dec 2026. */
    private static function date(?CarbonInterface $day): string
    {
        return $day?->format('j M Y') ?? '';
    }
}
