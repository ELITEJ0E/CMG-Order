<?php

namespace App\Home;

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Customer\BusinessDay;
use App\Customer\PublicHolidays;
use App\Customer\Vouchers\HomeVouchers;
use Carbon\CarbonImmutable;
use Genie\Auth\Access\Entitlement;
use Illuminate\Support\Facades\Gate;

/**
 * What Home's Coming Up and the Calendar list (CDP hi-fi `calendar-kit.js`; HITL 3 group A, A5), over five weeks from
 * this week's Monday: each Campaign's scheduled Broadcast on the Malaysian day it goes out, each Voucher over the days
 * it runs (with the Mobile App, which Vouchers come with), and the public holidays. Loyalty rules and tier benefits
 * change the moment staff save them, so they have no day ahead to show.
 */
final readonly class Events
{
    /** Five weeks, as the Calendar's grid. */
    public const int DAYS = 35;

    public function __construct(private HomeVouchers $vouchers, private PublicHolidays $holidays) {}

    /**
     * The days the events are read for: this week's Monday, and the Sunday five weeks on.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function window(CarbonImmutable $today): array
    {
        $monday = $today->startOfWeek(CarbonImmutable::MONDAY);

        return [$monday, $monday->addDays(self::DAYS - 1)];
    }

    /**
     * Every event touching the window, by its first day, the longer first, then by name. `until` is its last day
     * (the same as `from` for one day); `href` opens its record (a holiday opens nothing); `states` lists a holiday's
     * states, none when it is national; `provisional` a holiday whose date may still change.
     *
     * @return list<array{kind: 'campaign'|'voucher'|'holiday', name: string, from: string, until: string, href: string|null, states: list<string>, provisional: bool}>
     */
    public function around(CarbonImmutable $today): array
    {
        [$from, $to] = self::window($today);
        $sends = Broadcast::query()
            ->whereNotNull('campaign_id')
            ->where('status', BroadcastStatus::Scheduled)
            ->whereBetween('send_at', [
                CarbonImmutable::parse($from->toDateString(), BusinessDay::TIMEZONE),
                CarbonImmutable::parse($to->toDateString(), BusinessDay::TIMEZONE)->endOfDay(),
            ])
            ->with('campaign:id,name')
            ->get(['id', 'campaign_id', 'send_at'])
            ->map(fn (Broadcast $broadcast): array => [
                'kind' => 'campaign',
                'name' => (string) $broadcast->campaign?->name,
                'from' => BusinessDay::on($broadcast->send_at)->toDateString(),
                'until' => BusinessDay::on($broadcast->send_at)->toDateString(),
                'href' => "/campaigns/{$broadcast->campaign_id}",
                'states' => [],
                'provisional' => false,
            ]);

        $vouchers = Gate::allows(Entitlement::MobileApp->value) ? collect($this->vouchers->between($from, $to))->map(fn (array $voucher): array => [
            'kind' => 'voucher',
            'name' => $voucher['name'],
            'from' => $voucher['from'],
            'until' => $voucher['until'],
            'href' => "/vouchers/{$voucher['id']}",
            'states' => [],
            'provisional' => false,
        ]) : collect();

        $holidays = collect($this->holidays->between($from, $to))->map(fn (array $holiday): array => [
            'kind' => 'holiday',
            'name' => $holiday['name'],
            'from' => $holiday['from'],
            'until' => $holiday['until'],
            'href' => null,
            'states' => $holiday['states'],
            'provisional' => $holiday['provisional'],
        ]);

        return $sends->concat($vouchers)->concat($holidays)
            ->sort(fn (array $a, array $b): int => [$a['from'], $b['until'], $a['name']] <=> [$b['from'], $a['until'], $b['name']])
            ->values()
            ->all();
    }
}
