<?php

namespace App\Customer\Members;

use App\Campaigns\CampaignSends;
use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use App\Customer\Whatsapp\WhatsappDeliveries;
use App\Segments\SegmentMembers;
use App\Tenancy\CurrentTenant;
use App\Warehouse\MemberFacts;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * All Members (slice 15, D5): the current Tenant's Members, filtered, sorted and paged in one query in the Customer
 * API's database, over the Member, their rhythm and their points, all live, as All Transactions does (slice 12d). Only
 * the Segments come from the CDP's database, as IDs, and the warehouse-only columns are read for the page's rows.
 */
final readonly class MemberList
{
    /** Rows fetched at a time while exporting. */
    private const int EXPORT_BATCH = 1000;

    public function __construct(private SegmentMembers $segments, private MemberFacts $facts, private CampaignSends $campaigns) {}

    /**
     * Whether the Segments the filter ticks have too many Members to filter by (D5); the list is then empty.
     */
    public function tooManyInSegments(MemberListQuery $query): bool
    {
        return $this->segmentMembers($query) === false;
    }

    /**
     * The counts on All Members' tabs (CDP hi-fi v1.0 `members.html`), over every Member, whatever the filters: each
     * tab is a filter the page sets. Reachable is consent to a channel the CDP sends on: SMS, and push for a Tenant
     * with the mobile app. New is a Member who joined in the last 28 days, today included.
     *
     * Closed counts the anonymised Members, whom every other tab leaves out (HITL 10b).
     *
     * @return array{members: int, active: int, lapsing: int, atRisk: int, dormant: int, reachable: int, new: int, closed: int}
     */
    public function tabs(bool $push): array
    {
        $today = BusinessDay::today();
        $stage = MemberColumn::Stage->sql($today);
        $joined = MemberColumn::Joined->sql($today);
        // The reachable, read once off the granted-consent index and joined, not looked up for each Member: at
        // 500,000 Members the lookup alone took 0.6 s.
        $reachable = CustomerDatabase::connection()->table('member_current_consents')
            ->where('tenant_id', app(CurrentTenant::class)->id())
            ->where('granted', true)
            ->whereIn('channel', self::reachableChannels($push))
            ->distinct()
            ->select('member_id');
        $counts = $this->base()
            ->leftJoinSub($reachable, 'reachable', 'reachable.member_id', '=', 'members.id')
            ->toBase()
            ->selectRaw(<<<SQL
                count(*) as members,
                count(*) filter (where {$stage} = 'active') as active,
                count(*) filter (where {$stage} = 'lapsing') as lapsing,
                count(*) filter (where {$stage} = 'at_risk') as at_risk,
                count(*) filter (where {$stage} = 'dormant') as dormant,
                count(reachable.member_id) as reachable,
                count(*) filter (where {$joined} >= ?) as new
                SQL, [self::newSince($today)])
            ->first();

        return [
            'members' => (int) $counts->members,
            'active' => (int) $counts->active,
            'lapsing' => (int) $counts->lapsing,
            'atRisk' => (int) $counts->at_risk,
            'dormant' => (int) $counts->dormant,
            'reachable' => (int) $counts->reachable,
            'new' => (int) $counts->new,
            'closed' => Member::onlyTrashed()->count(),
        ];
    }

    /**
     * The channels that make a Member reachable, the broadcast channels: SMS, WhatsApp, and push for a Tenant with the
     * mobile app (CDP v1.1 gaps W6). By consent, as the Campaign builder's Reach counts SMS and WhatsApp: whether a
     * number is on WhatsApp is known only as a message goes out.
     *
     * @return list<string>
     */
    public static function reachableChannels(bool $push): array
    {
        return $push ? [Channel::Sms->value, Channel::Whatsapp->value, Channel::Push->value] : [Channel::Sms->value, Channel::Whatsapp->value];
    }

    /**
     * The first day a Member who joined counts as new: 28 days, today included.
     */
    public static function newSince(CarbonImmutable $today): string
    {
        return $today->subDays(27)->toDateString();
    }

    /**
     * How many Members the filters match.
     */
    public function count(MemberListQuery $query): int
    {
        $members = $this->members($query);

        return $members === null ? 0 : $members->count();
    }

    /**
     * One page of the filtered, sorted list. `$total` is the filtered count.
     *
     * @return array{rows: list<array<string, mixed>>, page: int, lastPage: int, from: int, to: int, total: int}
     */
    public function page(MemberListQuery $query, int $total, bool $push): array
    {
        $today = BusinessDay::today();
        $lastPage = max(1, (int) ceil($total / $query->perPage));
        $page = min($query->page, $lastPage);
        $offset = ($page - 1) * $query->perPage;
        $count = max(0, min($query->perPage, $total - $offset));
        $ids = [];

        // The page's Members are picked first, sorting their IDs alone; then only those are read with what a row
        // shows. A page in the list's second half is counted from its end, in the opposite sort (as slice 12d).
        if ($count > 0 && ($members = $this->members($query)) !== null) {
            $fromEnd = $offset > $total / 2;
            $ids = $query->sort($members, $today, reversed: $fromEnd)
                ->offset($fromEnd ? $total - $offset - $count : $offset)
                ->limit($fromEnd ? $count : $query->perPage)
                ->pluck('members.id')
                ->all();
            $ids = $fromEnd ? array_reverse($ids) : $ids;
        }

        $rows = $this->rows($ids, $today, $push);

        return [
            'rows' => $rows,
            'page' => $page,
            'lastPage' => $lastPage,
            'from' => $rows === [] ? 0 : $offset + 1,
            'to' => $offset + count($rows),
            'total' => $total,
        ];
    }

    /**
     * The values a tick-list offers that depend on the Tenant: their tiers and outlets, and their Segments.
     *
     * @return array{tier: list<string>, joinedOutlet: list<string>, segments: list<array{id: int, name: string}>}
     */
    public function choices(): array
    {
        return [
            'tier' => $this->base()->toBase()->whereNotNull('member_points.tier')->distinct()->orderBy('member_points.tier')->pluck('member_points.tier')->all(),
            'joinedOutlet' => Member::query()->toBase()->whereNotNull('joined_outlet_id')->distinct()->orderBy('joined_outlet_id')->pluck('joined_outlet_id')->all(),
            'segments' => $this->segments->segments(),
        ];
    }

    /**
     * Every row of the filtered list in its sort, a batch at a time through a database cursor, so an export of the
     * whole base holds one batch in memory (D2).
     *
     * @param  Closure(array<string, mixed>): void  $each
     */
    public function each(MemberListQuery $query, bool $push, Closure $each): void
    {
        $today = BusinessDay::today();
        $members = $this->members($query);

        if ($members === null) {
            return;
        }

        $builder = $query->sort($members->select('members.id'), $today);
        $sql = $builder->toSql();
        $bindings = $builder->getBindings();

        CustomerDatabase::transaction(function () use ($sql, $bindings, $each, $today, $push): void {
            $connection = CustomerDatabase::connection();
            $connection->statement("declare member_export no scroll cursor for {$sql}", $bindings);

            do {
                $ids = array_column($connection->select('fetch '.self::EXPORT_BATCH.' from member_export'), 'id');
                array_map($each, $this->rows($ids, $today, $push));
            } while (count($ids) === self::EXPORT_BATCH);

            $connection->statement('close member_export');
        });
    }

    /**
     * The Tenant's Members, with their rhythm and points joined: not anonymised unless `$closed` (HITL 10b).
     *
     * @return Builder<Member>
     */
    private function base(bool $closed = false): Builder
    {
        return ($closed ? Member::withTrashed() : Member::query())
            ->leftJoin('member_rhythms', 'member_rhythms.member_id', '=', 'members.id')
            ->leftJoin('member_points', fn ($join) => $join->on('member_points.tenant_id', '=', 'members.tenant_id')->on('member_points.member_id', '=', 'members.id'));
    }

    /**
     * The filtered Members, or null when the ticked Segments have too many to filter by.
     *
     * @return Builder<Member>|null
     */
    private function members(MemberListQuery $query): ?Builder
    {
        $segmentMembers = $this->segmentMembers($query);

        if ($segmentMembers === false) {
            return null;
        }

        $members = $query->filter($this->base($query->closed()), BusinessDay::today(), $segmentMembers);

        // View N Failed Members (CP-27): the Tenant's Campaign's sends, or none for a Campaign it does not have.
        if ($query->whatsappFailed !== null) {
            $members->whereIn('members.id', WhatsappDeliveries::failedMembers($this->failedCampaign($query)['sends'] ?? []));
        }

        return $members;
    }

    /**
     * The Campaign View N Failed Members asks for: its name and sends, or null when the Tenant has no such Campaign.
     *
     * @return array{name: string, sends: list<int>}|null
     */
    public function failedCampaign(MemberListQuery $query): ?array
    {
        return $query->whatsappFailed === null ? null : $this->campaigns->of($query->whatsappFailed);
    }

    /**
     * The Members of the ticked Segments: null with no Segment filter, false when they are too many.
     *
     * @return list<string>|false|null
     */
    private function segmentMembers(MemberListQuery $query): array|false|null
    {
        $ids = $query->segmentIds();

        if ($ids === []) {
            return null;
        }

        return $this->segments->memberIds($ids) ?? false;
    }

    /**
     * The Members as rows, in the order of `$ids`.
     *
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    private function rows(array $ids, CarbonImmutable $today, bool $push): array
    {
        if ($ids === []) {
            return [];
        }

        $select = ['members.*'];

        foreach (MemberColumn::cases() as $column) {
            $sql = $column->sql($today);

            if ($sql !== null && ! in_array($column, [MemberColumn::Id, MemberColumn::Phone, MemberColumn::Email, MemberColumn::Birthday, MemberColumn::Gender, MemberColumn::ProfileComplete], true)) {
                // Quoted, as Postgres folds an alias to lower case.
                $select[] = "{$sql} as \"list_{$column->value}\"";
            }
        }

        // Do Not Direct Market shows apart from No consent in Marketing (CDP v1.1 gaps W6).
        $select[] = MemberColumn::DND_SQL.' as "list_dnd"';

        $members = $this->base(closed: true)->selectRaw(implode(', ', $select))->whereIn('members.id', $ids)->get()->keyBy('id');
        $channels = Member::grantedChannels($ids);
        $segments = $this->segments->of($ids);
        $facts = $this->warehouseFacts($ids);

        return array_map(fn (string $id): array => self::row($members[$id], $channels[$id] ?? [], $segments[$id] ?? [], $facts[$id] ?? null, $push), $ids);
    }

    /**
     * The warehouse-only columns of the Members (D5). The list still opens when the warehouse cannot be read: those
     * columns are then empty.
     *
     * @param  list<string>  $ids
     * @return array<string, object>
     */
    private function warehouseFacts(array $ids): array
    {
        try {
            return $this->facts->profiles()->whereIn('member_id', $ids)
                ->get(['member_id', 'favourite_outlet_id', 'main_channel', 'main_order_type', 'main_day_part', 'main_payment'])
                ->keyBy('member_id')
                ->all();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * Who referred the Member: their mobile number as stored, or an anonymised one's Member ID.
     */
    private static function referrer(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return ctype_digit((string) $value) ? MalaysianPhone::e164((string) $value) : (string) $value;
    }

    /**
     * A Member as a row of the list and the export.
     *
     * @param  list<Channel>  $channels
     * @param  list<array{id: int, name: string}>  $segments
     * @return array<string, mixed>
     */
    private static function row(Member $member, array $channels, array $segments, ?object $facts, bool $push): array
    {
        $get = fn (MemberColumn $column): mixed => $member->getAttribute("list_{$column->value}");
        $date = fn (MemberColumn $column): ?string => $get($column) === null ? null : substr((string) $get($column), 0, 10);

        return [
            'id' => $member->id,
            'code' => $member->code,
            // Null for an anonymised Member, whose row holds no personal data (HITL 10b).
            'phone' => $member->phone === null ? null : MalaysianPhone::e164($member->phone),
            'name' => $member->name,
            'email' => $member->email,
            'stage' => $get(MemberColumn::Stage),
            'lastVisit' => $date(MemberColumn::LastVisit),
            'visits' => (int) $get(MemberColumn::Visits),
            'spent' => (int) $get(MemberColumn::Spent),
            'tier' => $get(MemberColumn::Tier),
            'joinedThrough' => $member->join_source->value,
            'joinedOutlet' => $member->joined_outlet_id,
            'joined' => $member->created_at->setTimezone(BusinessDay::TIMEZONE)->toDateString(),
            'joinedAt' => $member->created_at->toIso8601String(),
            'consent' => array_values(array_filter(
                array_map(fn (Channel $channel): string => $channel->value, $channels),
                fn (string $channel): bool => $push || $channel !== Channel::Push->value,
            )),
            'dnd' => (bool) $member->getAttribute('list_dnd'),
            'segments' => $member->trashed() ? [] : $segments,
            'birthday' => $member->birthday?->toDateString(),
            'gender' => $member->gender?->value,
            'city' => $get(MemberColumn::City),
            'state' => $get(MemberColumn::State),
            'averageSpend' => $get(MemberColumn::AverageSpend) === null ? null : (int) $get(MemberColumn::AverageSpend),
            'points' => (int) $get(MemberColumn::Points),
            'usualGap' => $get(MemberColumn::UsualGap) === null ? null : (float) $get(MemberColumn::UsualGap),
            'rhythm' => $get(MemberColumn::Rhythm),
            'favouriteOutlet' => $facts?->favourite_outlet_id,
            'mainChannel' => $facts?->main_channel,
            'mainOrderType' => $facts?->main_order_type,
            'mainDayPart' => $facts?->main_day_part,
            'mainPayment' => $facts?->main_payment,
            'addresses' => (int) $get(MemberColumn::Addresses),
            // Referrals are the Mobile App's (D5): a Tenant without it holds none.
            'referrals' => (int) $get(MemberColumn::Referrals),
            'referredBy' => self::referrer($get(MemberColumn::ReferredBy)),
            'firstVisit' => $date(MemberColumn::FirstVisit),
            'profileComplete' => $member->profile_complete,
            'app' => (bool) $get(MemberColumn::App),
        ];
    }
}
