<?php

namespace App\Analytics;

use App\Tenancy\TenantNotSet;
use App\Warehouse\MemberFacts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * App Use (CDP hi-fi v1.0 `acquisition-funnel.html`, HITL 14): of the Members who ordered in the dates, those who
 * also used the Mobile App in the same dates, the App Users that end the Acquisition Funnel. A day in the app is a
 * sign-in or the app's backend calling for the Member; the mini program's days are kept but are not app use. Totals
 * only, never a Member.
 */
final readonly class AppUse
{
    /** What App Use can be ranked by, and its column in the Members' daily facts. */
    public const PARTS = ['outlet' => 'outlet_id', 'channel' => 'channel'];

    public function __construct(private MemberFacts $facts) {}

    /**
     * The Unique Members in the dates and the App Users among them.
     *
     * @return array{members: int, appUsers: int}
     *
     * @throws TenantNotSet
     */
    public function totals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return self::row($this->within($from, $to)->selectRaw(self::COUNTS)->first());
    }

    /**
     * The Members and App Users by outlet or order channel: a Member counts once at each they ordered at in the dates,
     * so the parts overlap and do not add up to the totals. A part with no Member is left out; one the POS sent
     * without a name reads `''`.
     *
     * @param  key-of<self::PARTS>  $part
     * @return array<string, array{members: int, appUsers: int}>
     *
     * @throws TenantNotSet
     */
    public function by(string $part, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $column = MemberFacts::DAILY.'.'.self::PARTS[$part];

        return $this->within($from, $to)
            ->groupByRaw("coalesce({$column}, '')")
            ->selectRaw("coalesce({$column}, '') as part, ".self::COUNTS)
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->part => self::row($row)])
            ->all();
    }

    private const COUNTS = 'count(distinct '.MemberFacts::DAILY.'.member_id) as members, count(distinct app.member_id) as app_users';

    /**
     * The Members' days in the dates, each beside the Member's use of the Mobile App in the same dates, if any.
     *
     * @throws TenantNotSet
     */
    private function within(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $dates = [$from->toDateString(), $to->toDateString()];
        $app = $this->facts->appDays()->where('app', 'mobile_app')->whereBetween('business_date', $dates)->distinct()->select('member_id');

        return $this->facts->daily()
            ->whereBetween(MemberFacts::DAILY.'.business_date', $dates)
            ->leftJoinSub($app, 'app', 'app.member_id', '=', MemberFacts::DAILY.'.member_id');
    }

    /**
     * @return array{members: int, appUsers: int}
     */
    private static function row(?object $row): array
    {
        return ['members' => (int) ($row->members ?? 0), 'appUsers' => (int) ($row->app_users ?? 0)];
    }
}
