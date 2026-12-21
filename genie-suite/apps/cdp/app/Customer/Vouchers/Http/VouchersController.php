<?php

namespace App\Customer\Vouchers\Http;

use App\Analytics\Period;
use App\Campaigns\VoucherCarrier;
use App\Campaigns\VoucherCarriers;
use App\Customer\BusinessDay;
use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointKind;
use App\Customer\Loyalty\ProgrammeTiers;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Member;
use App\Customer\Messaging\TestSends;
use App\Customer\Offers\OfferIssue;
use App\Customer\Orders\KnownItems;
use App\Customer\Orders\KnownOutlets;
use App\Customer\Orders\OrderLedger;
use App\Customer\Orders\OrderNames;
use App\Customer\Rewards\Http\RewardsController;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\MemberVoucherStatus;
use App\Customer\Vouchers\PromoWho;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherCodes;
use App\Customer\Vouchers\VoucherEligibility;
use App\Customer\Vouchers\VoucherPerformance;
use App\Customer\Vouchers\VoucherReferences;
use App\Customer\Vouchers\VoucherRows;
use App\Customer\Vouchers\VoucherStage;
use App\Customer\Vouchers\VoucherStages;
use App\Customer\Vouchers\VoucherStatus;
use App\Http\BuilderHandoff;
use App\Models\User;
use App\Segments\SegmentMembers;
use Genie\Auth\Access\Permission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Vouchers (slice 7; ADR-041), for staff with `vouchers_rewards.manage`: create a discount, a cash or a bonus points
 * voucher, which is live once created (ADR-041 §3), saved to the catalogue or offered for points as a Reward; save an
 * unfinished one as a draft and come back to it; pause and resume it, copy it to change its terms once it has been
 * issued (D9), and end it. Campaigns, Automations and Rewards issue an active one (slice 10, D9), through
 * VoucherWallets. Each change is in the Change Log (HITL 64), with the record in the same transaction.
 */
final class VouchersController
{
    /** A Voucher's page lists this many of its latest issues. */
    private const int ISSUES_SHOWN = 20;

    /** The columns staff set, which the Change Log keeps before and after. */
    private const array LOGGED = ['name', ...Voucher::TERMS, ...Voucher::CAPS];

    /**
     * All Vouchers (CDP prototype v1.1 `vouchers.html`): each Voucher with its stage (VoucherStage, HITL 104), how it
     * is given (Direct to Wallet, the sources of its issues, the Campaigns and Automations that carry it, and a Reward in
     * the shop that offers it, at its points prices) and the Segments its issues went to, by their names at the issue; and its
     * figures in the chosen dates (`VoucherRows::figures`), none before the first POS Order.
     */
    public function index(Request $request, VoucherCarriers $carriers, VoucherStages $stages, OrderLedger $ledger, VoucherPerformance $performance, VoucherEligibility $eligibility): Response
    {
        $period = $ledger->period($request);
        $issues = OfferIssue::query()
            ->whereNotNull('voucher_id')
            // A test send is not how Members get it (HITL 63), as on the voucher page's Distribution.
            ->where('source', '<>', 'test')
            ->select(['voucher_id', 'source', 'segment_name'])
            ->distinct()
            ->get()
            ->groupBy('voucher_id');
        $inShop = Reward::query()->where('active', true)->get(['voucher_id', 'points'])->groupBy('voucher_id')
            ->map(fn (Collection $rewards): array => $rewards->pluck('points')->unique()->sort()->values()->all());
        $vouchers = VoucherRows::query()
            ->orderByRaw("status = 'ended' or ended_at is not null")->latest('created_at')->latest('id')
            ->get();
        $carried = $carriers->of($vouchers->modelKeys());
        $stageOf = $stages->of($vouchers, $carried);
        $figures = $period === null ? [] : VoucherRows::figures($vouchers, $period, $performance);
        $who = $eligibility->names($vouchers);

        return Inertia::render('Vouchers/Index', [
            'period' => $period?->toArray(),
            'firstOrderOn' => $period?->firstOrderOn->toDateString(),
            'asOf' => BusinessDay::today()->toDateString(),
            'vouchers' => $vouchers
                ->map(function (Voucher $voucher) use ($issues, $inShop, $carried, $stageOf, $figures, $who): array {
                    $mine = $issues->get($voucher->id, collect());
                    $sources = $mine->pluck('source')
                        ->concat(collect($carried[$voucher->id] ?? [])->filter(fn (VoucherCarrier $carrier): bool => $carrier->live)->pluck('kind'))
                        ->when($inShop->has($voucher->id), fn ($sources) => $sources->push('reward'))
                        ->when($voucher->isDirect(), fn ($sources) => $sources->push('wallet'))
                        ->when($voucher->isPromo(), fn ($sources) => $sources->push('promo_code'));

                    return [
                        ...VoucherRows::row($voucher, $stageOf[$voucher->id], $who[$voucher->id]),
                        'givenThrough' => $sources->unique()->sort()->values()->all(),
                        'segments' => $mine->pluck('segment_name')->filter()->unique()->sort()->values()->all(),
                        'pointsPrices' => $inShop->get($voucher->id, []),
                        'figures' => $figures[$voucher->id] ?? null,
                    ];
                })
                ->all(),
        ]);
    }

    public function create(Request $request, ProgrammeTiers $tiers, SegmentMembers $segments, KnownItems $items, KnownOutlets $outlets): Response
    {
        // Created in a tab a Campaign or an Automation builder opened: the done card (W8), the Voucher live to pick.
        $done = BuilderHandoff::done($request, 'voucher', function (int $id): ?array {
            $voucher = Voucher::query()->find($id);

            return $voucher === null ? null : ['name' => $voucher->name];
        });

        if ($done !== null) {
            return $done;
        }

        return Inertia::render('Vouchers/Edit', [
            'voucher' => null,
            'audience' => self::audience(null, $tiers, $segments),
            'choices' => self::choices(null, $items, $outlets),
            'pointsToVoucher' => ProgrammeVersion::current()->points_to_voucher,
        ]);
    }

    /**
     * Create Voucher (CDP prototype v1.1 `voucher-builder.html` `save`): live at once, Ready, Scheduled or Running as
     * VoucherStage reads it, with Redeem with Points, on sale as a Reward, and with Promo Code, its first batch of codes
     * made (VoucherCodes). Opened from a Campaign or an Automation builder, back to the done card (W8).
     */
    public function store(SaveVoucherRequest $request, ChangeLog $log, VoucherCodes $codes): RedirectResponse
    {
        $user = self::user($request);
        $voucher = CustomerDatabase::transaction(function () use ($request, $log, $user, $codes): Voucher {
            $voucher = Voucher::query()->create([...$request->voucherAttributes(), 'status' => VoucherStatus::Active, 'created_by' => $user->id]);
            $log->saved($user->id, ChangeArea::Vouchers, 'voucher.create', $voucher, self::subject($voucher), self::LOGGED);
            self::offerForPoints($request, $voucher, $log, $user);
            // A promo Voucher's codes are made as it goes live (ADR-050).
            $codes->firstBatch($voucher, $user->id);

            return $voucher;
        });

        return BuilderHandoff::made($request, 'vouchers.create', $voucher->id) ?? self::created($request, $voucher);
    }

    /**
     * Save as Draft (v1.1 `saveAsDraft`, ADR-041 §3): a new Voucher, or a draft, as it is so far, at its step. The
     * builder stays open on it, and a toast says where the draft is.
     */
    public function saveDraft(SaveVoucherRequest $request, ChangeLog $log, ?Voucher $voucher = null): RedirectResponse
    {
        if ($voucher !== null && ! $voucher->isDraft()) {
            return to_route('vouchers.show', $voucher)->withErrors(['status' => __('That Voucher has been created, so it is no longer a draft.')]);
        }

        $user = self::user($request);
        $draft = $request->draftState();
        $saved = CustomerDatabase::transaction(function () use ($request, $log, $user, $voucher, $draft): Voucher {
            $columns = [...$request->voucherAttributes(), 'draft' => $draft['state'], 'draft_step' => $draft['step']];

            if ($voucher === null) {
                $made = Voucher::query()->create([...$columns, 'status' => VoucherStatus::Draft, 'created_by' => $user->id]);
                $log->saved($user->id, ChangeArea::Vouchers, 'voucher.create', $made, self::subject($made), self::LOGGED);

                return $made;
            }

            $locked = Voucher::query()->lockForUpdate()->findOrFail($voucher->id);
            $locked->update($columns);
            $log->saved($user->id, ChangeArea::Vouchers, 'voucher.update', $locked, self::subject($locked), self::LOGGED);

            return $locked;
        });

        // Back on its saved step (`edit` reads `draft_step`); only the Draft page's Step N names one in the address.
        return to_route('vouchers.edit', [$saved, ...(BuilderHandoff::of($request->input('handoff')) ?? [])])
            // v1.1's toast, with View opening All Vouchers (the Campaigns' toast shape, nothing sent so no Fake phone).
            ->with('toast', [
                'id' => (string) Str::uuid(),
                'message' => __('Draft :name saved to All Vouchers', ['name' => $saved->name === '' ? __('Untitled draft') : $saved->name]),
                'description' => null,
                'fakePhone' => false,
                'undo' => null,
                'view' => ['href' => route('vouchers.index', absolute: false), 'label' => __('View')],
            ]);
    }

    /**
     * Where Create Voucher lands (v1.1 `save`): the Voucher's page, saying it was created, and for one saved to the
     * catalogue, where to give it out; for a direct one, when Members have it.
     */
    private static function created(SaveVoucherRequest $request, Voucher $voucher): RedirectResponse
    {
        return to_route('vouchers.show', $voucher)->with('status', match ($request->input('distribution')) {
            'catalogue' => __('Voucher :name created; send it in a campaign or set it as a reward.', ['name' => $voucher->name]),
            'wallet' => __('Voucher :name created; it shows in every eligible member\'s Wallet from its first day.', ['name' => $voucher->name]),
            default => __('Voucher :name created.', ['name' => $voucher->name]),
        });
    }

    /**
     * Redeem with Points (v1.1's step 5): the Reward that puts the Voucher just created on sale in Points-to-voucher,
     * in the Change Log as Points-to-voucher logs one (RewardsController).
     */
    private static function offerForPoints(SaveVoucherRequest $request, Voucher $voucher, ChangeLog $log, User $user): void
    {
        $attributes = $request->rewardAttributes($voucher);

        if ($attributes === null) {
            return;
        }

        $reward = Reward::query()->create([...$attributes, 'created_by' => $user->id]);
        $log->saved($user->id, ChangeArea::Rewards, 'reward.create', $reward, ['reward', $reward->id, $reward->name], RewardsController::LOGGED);
    }

    /**
     * A Voucher (CDP prototype v1.1 `voucher.html`): its name, stage and actions over the links naming what it is (its
     * offer, type, distribution, the Campaign or Automation that gives it, and its days), then its tabs. Performance
     * follows the period, live from the POS Orders that used it; Terms reads its terms and how it is given; a promo
     * Voucher's Codes lists its code batches (ADR-050); Campaigns lists the Campaigns and Automations that give it
     * (Campaigns Sending It); Issues lists its latest Offer Issues.
     * Before its first issue, Performance says so instead.
     *
     * Compare vouchers (HITL 30) puts up to four other Vouchers on Voucher Trend, picked in `with` (their IDs, comma
     * separated; an older link's `compare`, see Period::picks). A pick reloads `compared` only, so every other prop is
     * read lazily.
     */
    public function show(Request $request, Voucher $voucher, OrderLedger $ledger, VoucherPerformance $performance, OrderNames $names, TestSends $tests, VoucherCarriers $carriers, VoucherStages $stages, VoucherCodes $codes): Response
    {
        if ($voucher->isDraft()) {
            return $this->draft($voucher, $stages);
        }

        // Codes only for a promo Voucher (v1.1 `voucher.html` TABS), and Campaigns for every other: nothing carries a promo
        // Voucher (ADR-050 §5).
        $tab = in_array($request->query('tab'), ['terms', 'issues', ...($voucher->isPromo() ? ['codes'] : ['campaigns'])], true) ? $request->query('tab') : 'performance';
        $voucher = VoucherRows::query()->findOrFail($voucher->id);
        $carried = $carriers->of([$voucher->id])[$voucher->id] ?? [];
        $period = $tab === 'performance' && $voucher->first_issued_at !== null ? $ledger->period($request) : null;
        $reading = null;
        $read = function () use (&$reading, $performance, $voucher, $period): ?array {
            return $period === null ? null : ($reading ??= $performance->read($voucher, $period));
        };
        $issued = (int) $voucher->getAttribute('issued_count');
        $used = (int) $voucher->getAttribute('used_count');
        $distribution = null;
        $distributionOf = function () use (&$distribution, $voucher, $carried): array {
            return $distribution ??= self::distribution($voucher, $carried);
        };

        return Inertia::render('Vouchers/Show', [
            'voucher' => [
                ...self::details($voucher, $stages->one($voucher, $carried)),
                // The header's Distribution: how Members get it, each way once.
                'givenThrough' => array_values(array_unique(array_column($distributionOf(), 'source'))),
            ],
            'tab' => $tab,
            'period' => $period?->toArray(),
            'firstOrderOn' => $period?->firstOrderOn->toDateString(),
            'asOf' => BusinessDay::today()->toDateString(),
            'performance' => $read,
            'outletNames' => fn (): array => $read() === null ? [] : $names->of(array_column($read()['breakdown']['outlet'], 'key'))['outlets'],
            'compareWith' => fn (): array => $period === null ? [] : VoucherRows::compareWith($stages, $voucher),
            'compared' => fn (): array => $period === null ? [] : VoucherRows::compared(Period::picks($request), $voucher, $period, $performance),
            'profile' => fn (): array => [
                // A Direct to Wallet Voucher starts on its first day in Wallets (ADR-049), any other at its first issue.
                'startedOn' => match (true) {
                    $voucher->isDirect() => ! $voucher->isDraft() && $voucher->valid_from !== null && $voucher->valid_from->toDateString() <= BusinessDay::on($voucher->ended_at ?? now())->toDateString()
                        ? $voucher->valid_from->toDateString()
                        : null,
                    $voucher->first_issued_at !== null => BusinessDay::on($voucher->first_issued_at)->toDateString(),
                    default => null,
                },
                'issued' => $issued,
                'used' => $used,
                // Neither for a Direct to Wallet Voucher (ADR-049): every eligible Member has it, and its copies are
                // made only as orders use it.
                'useRate' => $issued === 0 || $voucher->isDirect() ? null : $used / $issued,
                'outstanding' => match (true) {
                    $voucher->isDirect() => null,
                    $voucher->isEnded() => 0,
                    default => $voucher->copies()->where('status', MemberVoucherStatus::Unused)->whereDate('expires_on', '>=', BusinessDay::today())->count(),
                },
                'redeemed' => self::redeemed($voucher),
                // A promo Voucher's uses on a Member's first order (v1.1's New Members).
                'newMembers' => $voucher->isPromo() ? $codes->newMembers($voucher) : null,
            ],
            'distribution' => $distributionOf,
            // The header's links and the Campaigns tab.
            'carriers' => self::carriers($voucher, $carried),
            'issues' => fn (): array => $tab === 'issues' ? self::issues($voucher) : [],
            // A promo Voucher's Code Batches (v1.1's Codes tab).
            'codes' => fn (): array => $tab === 'codes' ? $codes->rows($voucher) : [],
            // Send to Test Members (HITL 63): the Tenant's Test Phones (K2e), those Preselected in Send Test ticked to
            // begin with (HITL 73), and whether this user may add one.
            'testPhones' => fn (): array => Gate::allows(Permission::ManageVouchersAndRewards->value) ? array_map(
                fn (array $phone): array => ['id' => $phone['id'], 'name' => $phone['name'], 'phone' => $phone['phone'], 'member' => $phone['member'], 'preselected' => $phone['preselected']],
                $tests->phones(),
            ) : [],
            'canAddTestPhone' => fn (): bool => Gate::allows(Permission::ManageCampaigns->value),
        ]);
    }

    /**
     * A Draft's page (CDP prototype v1.1 `voucher-draft.html`): what is set so far, as the builder's Review lists it,
     * with Continue Editing at the first step left to set, and Delete Draft for one nothing names. A draft is not
     * finished, so it has no Performance, Send to Test Members or Activate.
     */
    private function draft(Voucher $voucher, VoucherStages $stages): Response
    {
        $voucher = VoucherRows::query()->findOrFail($voucher->id);

        return Inertia::render('Vouchers/Draft', [
            'voucher' => [
                ...self::details($voucher, $stages->one($voucher, [])),
                'savedAt' => $voucher->updated_at->toIso8601String(),
                // Delete Draft: only a Draft never issued that nothing names.
                'deletable' => app(VoucherReferences::class)->deletable($voucher),
            ],
            'draft' => self::draftState($voucher),
        ]);
    }

    /**
     * The new Voucher's builder again, on a draft (v1.1 `voucher-builder.html?draft=`), at its saved step or the one the
     * address names (`?step=`, from the Draft page's Step N); or Edit Terms (CDP hi-fi v1.0 `voucher-terms.html`) on
     * the form kit: every term before the first issue, or a Direct to Wallet one's first day (Voucher::termsFixed);
     * after it, only the name and the caps (D9), with the fixed terms beside them. How Members get a created Voucher shows, read only: a Reward that offers it changes in
     * Points-to-voucher.
     */
    public function edit(Request $request, Voucher $voucher, VoucherStages $stages, ProgrammeTiers $tiers, SegmentMembers $segments, KnownItems $items, KnownOutlets $outlets): Response
    {
        $voucher = VoucherRows::query()->findOrFail($voucher->id);
        $step = $request->query('step');

        return Inertia::render('Vouchers/Edit', [
            'voucher' => self::details($voucher, $stages->one($voucher)),
            'draft' => $voucher->isDraft() ? self::draftState($voucher) : null,
            'step' => is_string($step) && preg_match('/^[0-5]$/', $step) === 1 ? (int) $step : ($voucher->isDraft() ? $voucher->draft_step : null),
            'rewards' => $voucher->isDraft() ? [] : Reward::query()->where('voucher_id', $voucher->id)->orderBy('id')->get(['id', 'name', 'points', 'active'])
                ->map(fn (Reward $reward): array => ['id' => $reward->id, 'name' => $reward->name, 'points' => $reward->points, 'active' => $reward->active])->all(),
            'pointsToVoucher' => ProgrammeVersion::current()->points_to_voucher,
            // The stage a paused Voucher goes back to once resumed, which the wallet card shows as the Pause switch is
            // turned off.
            'resumesAs' => $voucher->status === VoucherStatus::Paused && ! $voucher->isEnded()
                ? $stages->one((clone $voucher)->forceFill(['status' => VoucherStatus::Active]))->key
                : null,
            // Its terms are fixed once issued (D9), or a direct one is in Wallets, so there is nothing to choose.
            'audience' => $voucher->termsFixed() ? null : self::audience($voucher, $tiers, $segments),
            'choices' => $voucher->termsFixed() ? null : self::choices($voucher, $items, $outlets),
        ]);
    }

    /**
     * Save Changes, or on a draft Create Voucher: the draft goes live with every term, as `store` makes one, and its
     * Change Log row says Status Draft to Active. Save Changes on a promo Voucher no Member has collected yet makes its
     * first batch of codes again when its Promo Code changed. The Voucher is locked and read again first, as a collect
     * locks it: a Member's first collect lands wholly before the save, which then keeps the terms it fixed (and its
     * codes), or wholly after, under the saved terms.
     */
    public function update(SaveVoucherRequest $request, Voucher $voucher, ChangeLog $log, VoucherCodes $codes): RedirectResponse
    {
        $user = self::user($request);

        if ($voucher->isDraft()) {
            $created = CustomerDatabase::transaction(function () use ($request, $voucher, $log, $user, $codes): ?Voucher {
                $locked = Voucher::query()->lockForUpdate()->findOrFail($voucher->id);

                // Created meanwhile, in another tab.
                if (! $locked->isDraft()) {
                    return null;
                }

                $locked->update([...$request->voucherAttributes(), 'status' => VoucherStatus::Active, 'draft' => null, 'draft_step' => null]);
                $log->saved($user->id, ChangeArea::Vouchers, 'voucher.update', $locked, self::subject($locked), [...self::LOGGED, 'status']);
                self::offerForPoints($request, $locked, $log, $user);
                $codes->firstBatch($locked, $user->id);

                return $locked;
            });

            return $created === null
                ? to_route('vouchers.show', $voucher)->withErrors(['status' => __('That Voucher has been created, so it is no longer a draft.')])
                : BuilderHandoff::made($request, 'vouchers.create', $created->id) ?? self::created($request, $created);
        }

        $fixedMeanwhile = CustomerDatabase::transaction(function () use ($request, $voucher, $log, $user, $codes): bool {
            $locked = Voucher::query()->lockForUpdate()->findOrFail($voucher->id);
            // As the row stands now, not as the form was checked against: fixed meanwhile, only the name and caps save.
            $fixedMeanwhile = $locked->termsFixed() && ! $voucher->termsFixed();
            $locked->update($request->voucherAttributes($locked));
            // Saving can pause or resume it too (`paused`).
            $log->saved($user->id, ChangeArea::Vouchers, 'voucher.update', $locked, self::subject($locked), [...self::LOGGED, 'status']);
            // Before its first copy, a promo Voucher's changed Promo Code makes its first batch again.
            $codes->remakeFirstBatch($locked, $user->id);

            return $fixedMeanwhile;
        });

        return to_route('vouchers.show', [$voucher, 'tab' => 'terms'])->with('status', $fixedMeanwhile
            ? __('Voucher saved. A Member got it while you edited, so its terms stay as they were.')
            : __('Voucher saved.'));
    }

    /**
     * A new Voucher with the same terms, not yet issued, to change them (D9). A shared promo code is the first
     * Voucher's forever, so the copy's starts blank (v1.1 `voucher-builder.html` Duplicate).
     */
    public function copy(Request $request, Voucher $voucher, ChangeLog $log): RedirectResponse
    {
        $user = self::user($request);
        $copy = CustomerDatabase::transaction(function () use ($voucher, $log, $user): Voucher {
            $copy = Voucher::query()->create([
                ...$voucher->only(['description', ...Voucher::TERMS, ...Voucher::CAPS]),
                'promo_code' => null,
                'status' => VoucherStatus::Draft,
                'name' => mb_substr(__(':name (copy)', ['name' => $voucher->name]), 0, 100),
                'created_by' => $user->id,
            ]);
            // The copy is the record: its terms are the Voucher's it was copied from, which the row names.
            $log->record($user->id, ChangeArea::Vouchers, 'voucher.copy', self::subject($copy), [
                'copy_of' => [null, $voucher->name],
            ]);

            return $copy;
        });

        return to_route('vouchers.edit', $copy)->with('status', __('Voucher copied as a draft. Change its terms, then create it.'));
    }

    /**
     * No more issues for now; the copies Members hold can still be used. A Direct to Wallet Voucher leaves Wallets
     * until resumed (ADR-049).
     */
    public function pause(Request $request, Voucher $voucher, ChangeLog $log): RedirectResponse
    {
        return $this->move($request, $log, 'voucher.pause', $voucher, [VoucherStatus::Active], VoucherStatus::Paused, $voucher->isDirect()
            ? __('Voucher paused. It is out of Wallets until you resume it.')
            : __('Voucher paused. Members can still use the copies they hold.'));
    }

    public function resume(Request $request, Voucher $voucher, ChangeLog $log): RedirectResponse
    {
        return $this->move($request, $log, 'voucher.resume', $voucher, [VoucherStatus::Paused], VoucherStatus::Active, __('Voucher resumed.'));
    }

    /**
     * No more issues, and its unused copies can no longer be held. Copies already held on an order can still be used.
     * Final. A draft was never live: it is deleted instead.
     */
    public function end(Request $request, Voucher $voucher, ChangeLog $log): RedirectResponse
    {
        if ($voucher->isDraft()) {
            return to_route('vouchers.show', $voucher)->withErrors(['status' => __('A draft is not live, so it cannot be ended. Delete it instead.')]);
        }

        $user = self::user($request);
        CustomerDatabase::transaction(function () use ($voucher, $log, $user): void {
            $voucher->forceFill(['status' => VoucherStatus::Ended, 'ended_at' => $voucher->ended_at ?? now()])->save();
            $log->saved($user->id, ChangeArea::Vouchers, 'voucher.end', $voucher, self::subject($voucher), ['status']);
        });

        return to_route('vouchers.show', $voucher)->with('status', __('Voucher ended.'));
    }

    /**
     * Delete Draft (prototype v1.1 `voucher-draft.html`): a Draft nothing has used, so nothing is lost. It was never
     * issued, not even to Test Members, and no Campaign (its drafts too), Automation, Reward, Content item or push names
     * it; else it stays, and End Voucher is the way.
     */
    public function destroy(Request $request, Voucher $voucher, ChangeLog $log, VoucherReferences $references): RedirectResponse
    {
        $user = self::user($request);
        $deleted = CustomerDatabase::transaction(function () use ($voucher, $log, $user, $references): bool {
            $locked = Voucher::query()->lockForUpdate()->findOrFail($voucher->id);

            if (! $references->deletable($locked)) {
                return false;
            }

            $locked->delete();
            $log->record($user->id, ChangeArea::Vouchers, 'voucher.delete', self::subject($locked), []);

            return true;
        });

        return $deleted
            ? to_route('vouchers.index')->with('status', __(':name deleted.', ['name' => self::subject($voucher)[2]]))
            : to_route('vouchers.show', $voucher)->withErrors(['status' => __('Only a draft nothing has issued or uses can be deleted. End the Voucher instead.')]);
    }

    /**
     * A draft's builder choices that have no column (Voucher::$draft), for its page's Distribution row and the builder.
     * Direct to Wallet and Promo Code have their columns, so a copy of such a Voucher, which has no builder choices, still says it. An
     * unfinished When It Can Be Used (times that overlap or end before they start), as staff left it
     * (SaveVoucherRequest::unfinishedWhen), in place of its columns'; Choose Outlets and Order Types with none ticked yet; and a Buy X Get
     * Y left At a Discount with no percent yet.
     *
     * @return array{distribution: string|null, points: int|null, redemptions_per_member: int|null, redeem_until: string|null, when: array{days: list<int>, times: list<array{starts_at: string, ends_at: string}>}|null, choose_outlets: bool, no_order_types: bool, promo: array{kind: string, code: string|null, count: int|null, prefix: string|null, suffix: string|null, who: string}|null, get_kind: 'percent'|null}
     */
    private static function draftState(Voucher $voucher): array
    {
        $state = $voucher->draft ?? [];

        return [
            'distribution' => $state['distribution'] ?? match (true) {
                $voucher->isDirect() => 'wallet',
                $voucher->isPromo() => 'promo_code',
                default => null,
            },
            // Promo Code as typed; a copy of a promo Voucher, which has no builder choices, from its columns.
            'promo' => $state['promo'] ?? self::promo($voucher),
            'points' => $state['points'] ?? null,
            'redemptions_per_member' => $state['redemptions_per_member'] ?? null,
            'redeem_until' => $state['redeem_until'] ?? null,
            'when' => $state['when'] ?? null,
            'choose_outlets' => $state['choose_outlets'] ?? false,
            'no_order_types' => $state['no_order_types'] ?? false,
            'get_kind' => $state['get_kind'] ?? null,
        ];
    }

    /**
     * A Voucher Rewards give (v1.1's Claim with points): the Rewards, each with its price; the copies exchanged for
     * points; and the points those exchanges spent, from the ledger, as Points-to-voucher counts them
     * (RewardsController::withCounts). Null when no Reward gives it.
     *
     * @return array{rewards: list<array{id: int, name: string, points: int}>, redemptions: int, pointsSpent: int}|null
     */
    private static function redeemed(Voucher $voucher): ?array
    {
        $rewards = Reward::query()->where('voucher_id', $voucher->id)->orderBy('id')->get(['id', 'name', 'points']);

        if ($rewards->isEmpty()) {
            return null;
        }

        $issues = OfferIssue::query()->where('voucher_id', $voucher->id)->whereIn('issue_key', $rewards->map(fn (Reward $reward): string => 'reward:'.$reward->id));

        return [
            'rewards' => $rewards->map(fn (Reward $reward): array => ['id' => $reward->id, 'name' => $reward->name, 'points' => $reward->points])->all(),
            'redemptions' => (int) (clone $issues)->sum('issued'),
            'pointsSpent' => (int) -PointEntry::query()->where('kind', PointKind::Redeem)
                ->whereIn('member_voucher_id', MemberVoucher::query()->whereIn('offer_issue_id', (clone $issues)->select('id'))->select('id'))
                ->sum('points'),
        ];
    }

    /**
     * @param  list<VoucherStatus>  $from
     */
    private function move(Request $request, ChangeLog $log, string $action, Voucher $voucher, array $from, VoucherStatus $to, string $message): RedirectResponse
    {
        if (! in_array($voucher->status, $from, true) || $voucher->isEnded()) {
            return to_route('vouchers.show', $voucher)->withErrors(['status' => __('That Voucher cannot be :action now.', ['action' => strtolower($to->name)])]);
        }

        $user = self::user($request);
        CustomerDatabase::transaction(function () use ($voucher, $to, $action, $log, $user): void {
            $voucher->forceFill(['status' => $to])->save();
            $log->saved($user->id, ChangeArea::Vouchers, $action, $voucher, self::subject($voucher), ['status']);
        });

        return to_route('vouchers.show', $voucher)->with('status', $message);
    }

    /**
     * Who Can Use It's choices (v1.1 `voucher-builder.html:265-269`), each with its Members now for the hint "N members
     * can use it today": the Tenant's Members; the programme's tiers, as ProgrammeTiers counts them; and the Segments
     * not archived, with their last run's Members (null for one that hasn't run), and any the Voucher names that were
     * archived since, marked so.
     *
     * @return array{members: int, tiers: list<array{code: string, name: string, members: int}>, segments: list<array{id: int, name: string, members: int|null, archived: bool}>}
     */
    private static function audience(?Voucher $voucher, ProgrammeTiers $tiers, SegmentMembers $segments): array
    {
        $counts = $tiers->members();

        return [
            'members' => Member::query()->count(),
            'tiers' => array_map(fn (array $tier): array => [...$tier, 'members' => $counts[$tier['code']] ?? 0], $tiers->current()),
            'segments' => $segments->counted(array_map(intval(...), $voucher?->segment_ids ?? [])),
        ];
    }

    /**
     * Eligible Items' and Outlets' choices (v1.1 `renderItemPicker`, `renderOutletPicker`): the items and outlets the
     * Tenant's orders carry (an outlet a Member joined at too), each by name, or by its ID until the POS sends names;
     * and any the Voucher names that no order carries, to show and be taken off.
     *
     * @return array{items: list<array{id: string, name: string, category: string|null}>, outlets: list<array{id: string, name: string}>}
     */
    private static function choices(?Voucher $voucher, KnownItems $items, KnownOutlets $outlets): array
    {
        $known = $items->all();
        $named = $outlets->all();
        $offered = array_map(fn (string $id): array => ['id' => $id, 'name' => $named[$id] ?? $id], array_keys($named));

        foreach (array_diff($voucher?->menu_item_ids ?? [], array_column($known, 'id')) as $id) {
            $known[] = ['id' => $id, 'name' => $id, 'category' => null];
        }

        foreach (array_diff($voucher?->outlet_ids ?? [], array_column($offered, 'id')) as $id) {
            $offered[] = ['id' => $id, 'name' => $id];
        }

        return ['items' => array_values($known), 'outlets' => array_values($offered)];
    }

    /**
     * @return array<string, mixed>
     */
    private static function details(Voucher $voucher, VoucherStage $stage): array
    {
        $who = app(VoucherEligibility::class)->names([$voucher])[$voucher->id];

        return [...VoucherRows::row($voucher, $stage, $who), 'description' => $voucher->description, 'issuable' => $voucher->isIssuable(), 'promo' => self::promo($voucher)];
    }

    /**
     * A promo Voucher's Promo Code (ADR-050), null for any other.
     *
     * @return array{kind: string, code: string|null, count: int|null, prefix: string|null, suffix: string|null, who: string}|null
     */
    private static function promo(Voucher $voucher): ?array
    {
        return $voucher->isPromo() && $voucher->promo_kind !== null ? [
            'kind' => $voucher->promo_kind->value,
            'code' => $voucher->promo_code,
            'count' => $voucher->promo_count,
            'prefix' => $voucher->promo_prefix,
            'suffix' => $voucher->promo_suffix,
            'who' => ($voucher->promo_who ?? PromoWho::Any)->value,
        ] : null;
    }

    /**
     * How the Voucher is given: Direct to Wallet first, for a direct one (ADR-049), or Promo code, for a promo one
     * (ADR-050), whose copies come from no issue the row would name; each Campaign, Automation and Reward that issued it, and staff issuing it to a Segment,
     * by the name at the issue, the latest first; then each Campaign and Automation that gives it now or will and has
     * not issued it yet (VoucherCarriers), and a Reward in the shop that offers it, issued or not. Each Campaign,
     * Automation and Reward carries its ID, for v1.1's links to it, and a Reward its price.
     *
     * @param  list<VoucherCarrier>  $carriers
     * @return list<array{source: string, name: string|null, id: int|null, points: int|null}>
     */
    private static function distribution(Voucher $voucher, array $carriers): array
    {
        $carrierOf = [];

        foreach ($carriers as $carrier) {
            foreach ($carrier->issueIds as $issueId) {
                $carrierOf[$issueId] = $carrier;
            }
        }

        $rewards = Reward::query()->where('voucher_id', $voucher->id)->get(['id', 'name', 'points', 'active'])->keyBy('id');
        $rewardOf = fn (?string $issueKey): ?Reward => $issueKey !== null && str_starts_with($issueKey, 'reward:') ? $rewards->get((int) substr($issueKey, 7)) : null;
        $issued = $voucher->issues()
            // A test send is not how Members get it (HITL 63); the Issues tab lists it. A direct Voucher's copies are
            // its Direct to Wallet row, and a promo Voucher's its Promo code row.
            ->whereNotIn('source', ['test', 'wallet', 'promo_code'])
            ->get(['id', 'source', 'source_name', 'issue_key', 'issued_at'])
            ->groupBy(fn (OfferIssue $issue): string => $issue->source.'|'.$issue->source_name)
            ->map(function (Collection $issues) use ($carrierOf, $rewardOf): array {
                /** @var OfferIssue $first */
                $first = $issues->first();
                $carrier = $issues->map(fn (OfferIssue $issue): ?VoucherCarrier => $carrierOf[$issue->id] ?? null)->filter()->first();
                $reward = $first->source === 'reward' ? $rewardOf($first->issue_key) : null;

                return [
                    'row' => ['source' => $first->source, 'name' => $first->source_name, 'id' => $carrier?->id ?? $reward?->id, 'points' => $reward?->points],
                    'last' => $issues->max('issued_at'),
                ];
            })
            ->sortByDesc('last')
            ->pluck('row');
        $carrying = collect($carriers)->filter(fn (VoucherCarrier $carrier): bool => $carrier->live)
            ->map(fn (VoucherCarrier $carrier): array => ['source' => $carrier->kind, 'name' => $carrier->name, 'id' => $carrier->id, 'points' => null]);
        $shop = $rewards->filter(fn (Reward $reward): bool => $reward->active)->sortBy('id')
            ->map(fn (Reward $reward): array => ['source' => 'reward', 'name' => $reward->name, 'id' => $reward->id, 'points' => $reward->points]);

        $wallet = match (true) {
            $voucher->isDirect() => [['source' => 'wallet', 'name' => null, 'id' => null, 'points' => null]],
            // Its shared code by name; unique codes are counted on the page (`promo`).
            $voucher->isPromo() => [['source' => 'promo_code', 'name' => $voucher->promo_code, 'id' => null, 'points' => null]],
            default => [],
        };

        return collect($wallet)->concat($issued)->concat($carrying)->concat($shop)->unique(fn (array $row): string => $row['source'].'|'.$row['name'])->values()->all();
    }

    /**
     * Campaigns Sending It (`voucher.html`'s Campaigns tab): each Campaign launched with it and each Automation that
     * gives it, with the copies they issued and those used. Test copies are no Campaign's.
     *
     * @param  list<VoucherCarrier>  $carriers
     * @return list<array{kind: string, id: int, name: string, status: string, timing: string|null, repeat: string|null, issued: int, used: int}>
     */
    private static function carriers(Voucher $voucher, array $carriers): array
    {
        $issueIds = collect($carriers)->flatMap(fn (VoucherCarrier $carrier): array => $carrier->issueIds)->unique()->values()->all();
        $copies = $issueIds === [] ? collect() : $voucher->copies()->whereIn('offer_issue_id', $issueIds)
            ->groupBy('offer_issue_id')
            ->selectRaw('offer_issue_id, count(*) as issued, count(*) filter (where status = ?) as used', [MemberVoucherStatus::Used->value])
            ->get()
            ->keyBy('offer_issue_id');
        $sum = fn (VoucherCarrier $carrier, string $count): int => (int) collect($carrier->issueIds)->sum(fn (int $id): int => (int) $copies->get($id)?->getAttribute($count));

        return array_map(fn (VoucherCarrier $carrier): array => [
            'kind' => $carrier->kind,
            'id' => $carrier->id,
            'name' => $carrier->name,
            'status' => $carrier->status,
            'timing' => $carrier->timing,
            'repeat' => $carrier->repeat,
            'issued' => $sum($carrier, 'issued'),
            'used' => $sum($carrier, 'used'),
        ], $carriers);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function issues(Voucher $voucher): array
    {
        return $voucher->issues()->with('issuer')->latest('issued_at')->latest('id')->limit(self::ISSUES_SHOWN)->get()
            ->map(fn (OfferIssue $issue): array => [
                'id' => $issue->id,
                'source' => $issue->source,
                'sourceName' => $issue->source_name,
                'members' => $issue->members,
                'issued' => $issue->issued,
                'alreadyHeld' => $issue->already_held,
                'capped' => $issue->capped,
                'atLimit' => $issue->at_limit,
                'notEligible' => $issue->not_eligible,
                'by' => $issue->issuer?->name,
                'at' => $issue->issued_at->toIso8601String(),
            ])->all();
    }

    /**
     * The Voucher as the Change Log names it: a draft with no name yet, as its page does.
     *
     * @return array{0: string, 1: int, 2: string}
     */
    private static function subject(Voucher $voucher): array
    {
        return ['voucher', $voucher->id, $voucher->name === '' ? __('Untitled draft') : $voucher->name];
    }

    private static function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
