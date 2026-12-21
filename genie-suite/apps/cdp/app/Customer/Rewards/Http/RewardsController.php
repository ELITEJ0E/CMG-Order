<?php

namespace App\Customer\Rewards\Http;

use App\Analytics\Period;
use App\Customer\BusinessDay;
use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointKind;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Loyalty\Tier;
use App\Customer\Offers\OfferIssue;
use App\Customer\Orders\OrderLedger;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\MemberVoucherStatus;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherStage;
use App\Customer\Vouchers\VoucherStages;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Rewards (slice 13d, D6), for staff with `vouchers_rewards.manage`, as Vouchers are: offer a Voucher for points in the
 * mobile app's reward shop, to every Member or to some Tiers (slice 13e), change its price or text, and take it off
 * sale. Each lists how many were exchanged and used, and the points spent on it: on Points-to-voucher in the chosen
 * dates (v1.1 `rewards-catalogue.html`, LR-17), or ever before the Tenant's first POS Order; on its page ever. Each save
 * is in the Change Log (HITL 64).
 */
final class RewardsController
{
    /** The columns staff set, which the Change Log keeps before and after. */
    public const array LOGGED = ['voucher_id', 'name', 'description', 'points', 'active', 'tiers', 'redemptions_per_member', 'redeem_until'];

    public function index(Request $request, VoucherStages $stages, OrderLedger $ledger): Response
    {
        $tiers = self::tiers();
        $period = $ledger->period($request);
        $rewards = self::withCounts(Reward::query(), $period)->with('voucher')
            ->orderByDesc('active')->orderBy('points')->orderBy('id')
            ->get();
        $stageOf = $stages->of($rewards->pluck('voucher')->unique('id'));

        return Inertia::render('Rewards/Index', [
            'period' => $period?->toArray(),
            'firstOrderOn' => $period?->firstOrderOn->toDateString(),
            'asOf' => BusinessDay::today()->toDateString(),
            // Off, the shop is empty and nothing can be exchanged (HITL 37), whatever is offered here.
            'pointsToVoucher' => ProgrammeVersion::current()->points_to_voucher,
            'rewards' => $rewards->map(fn (Reward $reward): array => self::row($reward, $tiers, $stageOf[$reward->voucher_id]))->all(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Rewards/Edit', ['reward' => null, 'vouchers' => self::offerable(), 'tiers' => self::tiers()]);
    }

    public function store(SaveRewardRequest $request, ChangeLog $log): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $reward = CustomerDatabase::transaction(function () use ($request, $log, $user): Reward {
            $reward = Reward::query()->create([...$request->rewardAttributes(), 'created_by' => $user->id]);
            $log->saved($user->id, ChangeArea::Rewards, 'reward.create', $reward, ['reward', $reward->id, $reward->name], self::LOGGED);

            return $reward;
        });

        return to_route('rewards.edit', $reward)->with('status', $reward->active
            ? __('Reward saved. Members can exchange points for it in the app now.')
            : __('Reward saved. Turn it on to offer it in the app.'));
    }

    public function edit(Reward $reward, VoucherStages $stages): Response
    {
        $reward = self::withCounts(Reward::query())->with('voucher')->findOrFail($reward->id);

        $tiers = self::tiers();

        return Inertia::render('Rewards/Edit', [
            'reward' => [...self::row($reward, $tiers, $stages->one($reward->voucher)), 'description' => $reward->description],
            'vouchers' => [],
            'tiers' => $tiers,
        ]);
    }

    public function update(SaveRewardRequest $request, Reward $reward, ChangeLog $log): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        CustomerDatabase::transaction(function () use ($request, $reward, $log, $user): void {
            $reward->update($request->rewardAttributes());
            $log->saved($user->id, ChangeArea::Rewards, 'reward.update', $reward, ['reward', $reward->id, $reward->name], self::LOGGED);
        });

        return to_route('rewards.edit', $reward)->with('status', __('Reward saved.'));
    }

    /**
     * The Vouchers staff can offer: they can still be issued. One may be a Reward already, at another price (D7).
     *
     * @return list<array{id: int, name: string, description: string|null, terms: array<string, mixed>}>
     */
    private static function offerable(): array
    {
        return Voucher::query()->live()->orderByRaw('lower(name)')->get()
            ->filter(fn (Voucher $voucher): bool => $voucher->isIssuable())
            ->map(fn (Voucher $voucher): array => ['id' => $voucher->id, 'name' => $voucher->name, 'description' => $voucher->description, 'terms' => $voucher->terms()->toArray()])
            ->values()->all();
    }

    /**
     * The loyalty programme's Tiers now, lowest first, which a Reward can be limited to.
     *
     * @return list<array{code: string, name: string}>
     */
    private static function tiers(): array
    {
        return array_map(fn (Tier $tier): array => ['code' => $tier->code, 'name' => $tier->name], ProgrammeVersion::current()->tierList());
    }

    /**
     * Each Reward's copies exchanged and used, from its Voucher Issue, and the points its exchanges spent: what each
     * Member paid, from the ledger, so a change of price leaves the exchanges before it at their own price. With a
     * period, only those in its days, Kuala Lumpur's: copies exchanged in them, how many of those were used (so the
     * Use Rate stays a share of them), and the points spent in them.
     *
     * @param  Builder<Reward>  $query
     * @return Builder<Reward>
     */
    private static function withCounts(Builder $query, ?Period $period = null): Builder
    {
        $issue = fn () => OfferIssue::query()->whereRaw("issue_key = 'reward:' || rewards.id");
        $copies = fn () => MemberVoucher::query()->whereIn('offer_issue_id', $issue()->select('id'));
        $spent = PointEntry::query()->where('kind', PointKind::Redeem)->whereIn('member_voucher_id', $copies()->select('id'))->selectRaw('coalesce(-sum(points), 0)');
        $used = $copies()->where('status', MemberVoucherStatus::Used)->selectRaw('count(*)');

        if ($period === null) {
            return $query->select('rewards.*')
                ->selectSub($issue()->select('issued'), 'exchanged_count')
                ->selectSub($used, 'used_count')
                ->selectSub($spent, 'spent_points');
        }

        $from = CarbonImmutable::parse($period->start()->toDateString(), BusinessDay::TIMEZONE)->utc();
        $to = CarbonImmutable::parse($period->end->toDateString(), BusinessDay::TIMEZONE)->addDay()->utc();

        return $query->select('rewards.*')
            ->selectSub($copies()->where('issued_at', '>=', $from)->where('issued_at', '<', $to)->selectRaw('count(*)'), 'exchanged_count')
            ->selectSub($used->where('issued_at', '>=', $from)->where('issued_at', '<', $to), 'used_count')
            ->selectSub($spent->where('recorded_at', '>=', $from)->where('recorded_at', '<', $to), 'spent_points');
    }

    /**
     * @param  list<array{code: string, name: string}>  $tiers  the programme's now
     * @param  VoucherStage  $stage  its Voucher's (VoucherStages)
     * @return array<string, mixed>
     */
    private static function row(Reward $reward, array $tiers, VoucherStage $stage): array
    {
        $names = array_column($tiers, 'name', 'code');

        return [
            'id' => $reward->id,
            'name' => $reward->name,
            'points' => $reward->points,
            'active' => $reward->active,
            'onSale' => $reward->onSale(),
            // HITL 45: null for no limit, and for its Voucher's last day.
            'redemptionsPerMember' => $reward->redemptions_per_member,
            'redeemUntil' => $reward->redeem_until?->toDateString(),
            // Null for every Member. A code the programme no longer has keeps no name, and matches no one (D9).
            'tiers' => $reward->tiers === null ? null : array_map(
                fn (string $code): array => ['code' => $code, 'name' => $names[$code] ?? null],
                $reward->tiers,
            ),
            'voucher' => [
                'id' => $reward->voucher->id,
                'name' => $reward->voucher->name,
                'kind' => $reward->voucher->kind->value,
                'terms' => $reward->voucher->terms()->toArray(),
                'validity' => ['mode' => $reward->voucher->validity->value, 'days' => $reward->voucher->validity_days],
                'ended' => $reward->voucher->isEnded(),
                'expired' => $reward->voucher->terms()->expiredAt(now()),
                'status' => $reward->voucher->isEnded() ? 'ended' : $reward->voucher->status->value,
                'stage' => $stage->key,
                'soldOut' => $reward->soldOut(),
            ],
            'counts' => [
                'exchanged' => (int) $reward->getAttribute('exchanged_count'),
                'used' => (int) $reward->getAttribute('used_count'),
                'spent' => (int) $reward->getAttribute('spent_points'),
            ],
        ];
    }
}
