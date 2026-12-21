<?php

namespace App\Customer\Loyalty\Http;

use App\Automations\RewardAutomations;
use App\Customer\BusinessDay;
use App\Customer\Loyalty\ProgrammeTiers;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Loyalty\SaveProgramme;
use App\Customer\Loyalty\Tier;
use App\Customer\Loyalty\TierRewardKind;
use App\Customer\Loyalty\WhoWouldMove;
use App\Customer\Referrals\ReferralRules;
use App\Customer\Referrals\Referrals;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherWallets;
use App\Models\User;
use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Tenant's loyalty programme (D9; CDP hi-fi `loyalty-settings.html`, Loyalty Rules): its settings read as rules,
 * with each tier's Members, the change waiting to start (HITL 39) and every version, with who saved it; and its edit
 * pages, one for the points and one for the tiers, each saving the whole programme as its next version, to start on
 * the day chosen.
 */
final class LoyaltySettingsController
{
    /** The history lists this many of the latest versions. */
    private const VERSIONS_SHOWN = 20;

    public function show(ProgrammeTiers $tiers, Referrals $referrals, RewardAutomations $automations): Response
    {
        $current = ProgrammeVersion::current();
        $waiting = ProgrammeVersion::waiting();
        $related = self::mobileApp() ? self::related($referrals, $automations) : null;

        return Inertia::render('Loyalty/Settings', [
            'programme' => $current->settings(),
            'waiting' => $waiting === null ? null : [
                'version' => $waiting->version,
                'startsOn' => $waiting->startsOn()->toDateString(),
                'programme' => $waiting->settings(),
                'changed' => $this->changed($current, $waiting),
                'by' => $waiting->user?->name,
                'at' => $waiting->created_at->toIso8601String(),
            ],
            'tierMembers' => $tiers->members(),
            'history' => $this->history(),
            'mobileApp' => self::mobileApp(),
            // The names of the Vouchers the tiers give (HITL 40), now, for the rows and What Members See.
            // And the Vouchers Related Reward Pages and What Members See name: the referral rewards, the Automations'.
            'voucherNames' => self::mobileApp() ? self::voucherNames($current, $waiting) + self::namesOf($related['voucherIds'] ?? []) : (object) [],
            'related' => $related === null ? null : array_diff_key($related, ['voucherIds' => true]),
        ]);
    }

    /**
     * Related Reward Pages (CDP prototype v1.1 `loyalty-settings.html`, a Mobile App's): what each side of a referral
     * gets, and the Automations on a birthday and on completing the profile, with where each opens. An Automation not
     * set up yet opens New Automation on its trigger for staff who manage campaigns, or All Automations.
     *
     * @return array{referrals: array{saved: bool, enabled: bool, referrerReward: array<string, mixed>|null, memberReward: array<string, mixed>|null, checks: list<string>}, birthday: array<string, mixed>, profile: array<string, mixed>, voucherIds: list<int>}
     */
    private static function related(Referrals $referrals, RewardAutomations $automations): array
    {
        $terms = $referrals->terms();
        $rows = $automations->all();
        $manage = Gate::allows(Permission::ManageCampaigns->value);
        $row = fn (string $key): array => $rows[$key] === null
            ? ['id' => null, 'name' => null, 'voucherId' => null, 'on' => false, 'href' => $manage ? '/automations/build?trigger='.RewardAutomations::ROWS[$key]->value : '/automations']
            : [...$rows[$key], 'href' => "/automations/{$rows[$key]['id']}"];

        return [
            'referrals' => [
                'saved' => ReferralRules::query()->exists(),
                'enabled' => $terms->enabled,
                'referrerReward' => $terms->referrerReward?->toArray(),
                'memberReward' => $terms->memberReward?->toArray(),
                'checks' => $terms->toArray()['checks'],
            ],
            'birthday' => $row('birthday'),
            'profile' => $row('profile'),
            'voucherIds' => array_values(array_filter([$terms->referrerReward?->voucherId, $terms->memberReward?->voucherId, $rows['birthday']['voucherId'] ?? null, $rows['profile']['voucherId'] ?? null])),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array<string, string>
     */
    private static function namesOf(array $ids): array
    {
        return Voucher::query()->whereKey($ids)->pluck('name', 'id')->mapWithKeys(fn (string $name, int $id): array => [(string) $id => $name])->all();
    }

    /**
     * @param  'points'|'tiers'  $part
     */
    public function edit(Request $request, string $part, VoucherWallets $wallets): Response
    {
        $current = ProgrammeVersion::current();
        $waiting = ProgrammeVersion::waiting();
        $today = BusinessDay::today();
        $programme = $waiting ?? $current;

        return Inertia::render('Loyalty/Edit', [
            'part' => $part,
            // A change waiting to start is where the next one starts from: saving takes its place.
            'programme' => $programme->settings(),
            'waitingOn' => $waiting?->startsOn()->toDateString(),
            // The first of next month, as the prototype, so Members' rules change on a day they can be told of; today
            // while loyalty is off, as turning it on changes nothing Members had.
            'startsOn' => $waiting?->startsOn()->toDateString() ?? ($current->enabled ? $today->addMonthNoOverflow()->startOfMonth() : $today)->toDateString(),
            'today' => $today->toDateString(),
            'lastDay' => $today->addDays(ProgrammeVersion::MAX_DAYS_AHEAD)->toDateString(),
            'maxTiers' => SaveProgrammeRequest::MAX_TIERS,
            'maxPerk' => SaveProgrammeRequest::MAX_PERK,
            'mobileApp' => self::mobileApp(),
            // The tier editor's rewards (HITL 40): only with the Mobile App, whose Wallet they go in.
            'vouchers' => $part === 'tiers' && self::mobileApp() ? $this->rewardVouchers($programme, $wallets) : [],
            // A cold link to one tier's editor: `/loyalty/edit/tiers?tier=GOLD`, or `?tier=new` to add one.
            'openTier' => $part === 'tiers' && is_string($request->query('tier')) ? $request->query('tier') : null,
        ]);
    }

    /**
     * Who Would Move (HITL 40): how today's Members would sit on the tiers being drafted, in counts only. From where
     * they are now, under the version in force, even while a change waits and the form starts from it: a waiting
     * change moves no one until it starts, and the draft replaces it.
     */
    public function preview(PreviewTiersRequest $request, WhoWouldMove $who): JsonResponse
    {
        return response()->json([
            'tiers' => $who->counts(ProgrammeVersion::current(), $request->draft(), $request->period(), BusinessDay::today()),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private static function voucherNames(?ProgrammeVersion ...$programmes): array
    {
        $ids = collect($programmes)->filter()->flatMap(fn (ProgrammeVersion $programme): array => self::rewardIds($programme))->unique()->values()->all();

        return Voucher::query()->whereKey($ids)->pluck('name', 'id')->mapWithKeys(fn (string $name, int $id): array => [(string) $id => $name])->all();
    }

    /**
     * @return list<int>
     */
    private static function rewardIds(ProgrammeVersion $programme): array
    {
        return collect($programme->tierList())
            ->flatMap(fn (Tier $tier): array => array_map(fn (TierRewardKind $kind): ?int => $tier->reward($kind), TierRewardKind::cases()))
            ->filter()->unique()->values()->all();
    }

    /**
     * The Vouchers a tier may give: those that can be issued now, and any the tiers give already, with why one of
     * those can't be given now, so staff see it.
     *
     * @return list<array{id: int, name: string, problem: string|null}>
     */
    private function rewardVouchers(ProgrammeVersion $programme, VoucherWallets $wallets): array
    {
        $chosen = self::rewardIds($programme);
        $issuable = collect($wallets->issuable())->map(fn (array $voucher): array => ['id' => $voucher['id'], 'name' => $voucher['name'], 'problem' => null])->keyBy('id');
        $others = Voucher::query()->whereKey($chosen)->whereKeyNot($issuable->keys()->all())->get()
            ->map(fn (Voucher $voucher): array => ['id' => $voucher->id, 'name' => $voucher->name, 'problem' => $voucher->notIssuableReason() ?? __('That Voucher can\'t be given now.')]);

        return $issuable->values()->concat($others)->values()->all();
    }

    /**
     * Whether the Tenant has the Mobile App: without it, its order channel and claiming vouchers with points are not
     * offered (HITL 37), but what was saved for them stays.
     */
    private static function mobileApp(): bool
    {
        return Gate::allows(Entitlement::MobileApp->value);
    }

    public function update(SaveProgrammeRequest $request, SaveProgramme $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $version = $save->handle($request->settings(), $user, $request->startsOn());

        return to_route('loyalty.show')->with('status', $version->starts_at->isFuture()
            ? __('Loyalty settings saved. They start on :day.', ['day' => $version->startsOn()->format('j M Y')])
            : __('Loyalty settings saved.'));
    }

    /**
     * Cancels the change waiting to start: the rules stay as they are.
     */
    public function cancel(Request $request, SaveProgramme $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $save->cancel($user);

        return to_route('loyalty.show')->with('status', __('The change waiting to start is cancelled. The rules stay as they are.'));
    }

    /**
     * The latest versions, newest first, each with the settings it changed from the version before it that was not
     * cancelled (the defaults, for the first), when it starts, and whether it waits or was cancelled.
     *
     * @return list<array<string, mixed>>
     */
    private function history(): array
    {
        $versions = ProgrammeVersion::query()->with(['user', 'cancellation'])->orderBy('version')->get();
        $before = ProgrammeVersion::defaults();
        $now = now();
        $rows = [];

        foreach ($versions as $version) {
            $rows[] = [
                'version' => $version->version,
                'enabled' => $version->enabled,
                'changed' => $this->changed($before, $version),
                'by' => $version->user?->name,
                'at' => $version->created_at->toIso8601String(),
                'startsOn' => $version->startsOn()->toDateString(),
                'status' => match (true) {
                    $version->cancellation !== null => 'cancelled',
                    $version->starts_at->greaterThan($now) => 'waiting',
                    default => 'started',
                },
            ];

            if ($version->cancellation === null) {
                $before = $version;
            }
        }

        return array_slice(array_reverse($rows), 0, self::VERSIONS_SHOWN);
    }

    /**
     * @return list<string>
     */
    private function changed(ProgrammeVersion $before, ProgrammeVersion $after): array
    {
        return array_values(array_filter(
            ProgrammeVersion::SETTINGS,
            fn (string $setting): bool => $before->settings()[$setting] != $after->settings()[$setting],
        ));
    }
}
