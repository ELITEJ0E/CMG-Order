<?php

namespace App\Customer\Referrals\Http;

use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Loyalty\Tier;
use App\Customer\Referrals\ReferralReward;
use App\Customer\Referrals\ReferralRules;
use App\Customer\Referrals\Referrals;
use App\Customer\Referrals\ReferralTerms;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherWallets;
use App\Models\User;
use Genie\Auth\Access\Permission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Referral Rules (CDP prototype v1.1 `referral-rules.html`; D5), a Mobile App page: the rules read as they are, with
 * What Members See made from them, for everyone who sees the CDP. For staff who configure loyalty, the programme's
 * switch acts at once, and Who Qualifies, Rewards and Limits each save from their own dialog, in place, with Undo
 * (Settings Rules S2, S4, S14); the one-page form is retired, and an old link to it lands here. A change applies to
 * friends who join after it: each referral keeps the rules it joined under.
 */
final class ReferralRulesController
{
    public function show(Referrals $referrals, VoucherWallets $wallets): Response
    {
        $terms = $referrals->terms();
        $canEdit = Gate::allows(Permission::ConfigureLoyalty->value);

        return Inertia::render('Referrals/Rules', [
            ...$this->shared($terms),
            'saved' => ReferralRules::query()->exists(),
            'canEdit' => $canEdit,
            // The dialogs' choices, for those who edit.
            'vouchers' => $canEdit ? $this->rewardVouchers($terms, $wallets) : [],
            'limits' => [
                'minOrder' => SaveReferralRulesRequest::MAX_MIN_ORDER,
                'withinDays' => SaveReferralRulesRequest::MAX_WITHIN_DAYS,
                'points' => SaveReferralRulesRequest::MAX_POINTS,
                'yearlyCap' => SaveReferralRulesRequest::MAX_YEARLY_CAP,
            ],
        ]);
    }

    /**
     * The programme's switch (Members Can Refer Friends): it saves at once, keeping every other rule, and the page
     * toasts it with an Undo that turns it back.
     */
    public function programme(Request $request, Referrals $referrals): RedirectResponse
    {
        $enabled = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $referrals->save(ReferralTerms::fromArray([...$referrals->terms()->toArray(), 'enabled' => (bool) $enabled]), $this->user($request)->id);

        return back();
    }

    /**
     * One section from its dialog, saved in place; the toast's Undo puts back what it changed.
     */
    public function update(SaveReferralRulesRequest $request, Referrals $referrals): RedirectResponse
    {
        // A first save has no rules to go back to, so it offers no Undo.
        $first = ! ReferralRules::query()->exists();
        $entry = $referrals->save($request->terms(), $this->user($request)->id);

        return back()->with('toast', [
            'id' => (string) Str::uuid(),
            'message' => __('Referral rules saved; they apply to friends who join from now'),
            'description' => null,
            'fakePhone' => false,
            'undo' => $entry === null || $first ? null : route('referrals.rules.undo', $entry->id, false),
        ]);
    }

    public function undo(Request $request, int $entry, Referrals $referrals): RedirectResponse
    {
        return $referrals->undo($entry, $this->user($request)->id)
            ? back()
            : back()->with('error', __('The referral rules have changed since that save, so it was not undone.'));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    /**
     * The rules, the programme's tiers and points names, whether it is on (a points reward waits while it is off), and
     * the names of the Vouchers chosen.
     *
     * @return array<string, mixed>
     */
    private function shared(ReferralTerms $terms): array
    {
        $programme = ProgrammeVersion::current();
        $ids = array_filter([$terms->referrerReward?->voucherId, $terms->memberReward?->voucherId]);

        return [
            'rules' => $terms->toArray(),
            'tiers' => array_map(fn (Tier $tier): array => ['code' => $tier->code, 'name' => $tier->name], $programme->tierList()),
            'pointsName' => ['one' => $programme->points_name_one, 'many' => $programme->points_name_many],
            'loyaltyOn' => $programme->enabled,
            'pointsWaitDays' => Referrals::RETRY_DAYS,
            'voucherNames' => $ids === [] ? (object) [] : Voucher::query()->whereKey($ids)->pluck('name', 'id')
                ->mapWithKeys(fn (string $name, int $id): array => [(string) $id => $name])->all(),
        ];
    }

    /**
     * The Vouchers a reward may be: those that can be given now, and any chosen already, with why one of those can't
     * be given now, so staff see it.
     *
     * @return list<array{id: int, name: string, problem: string|null}>
     */
    private function rewardVouchers(ReferralTerms $terms, VoucherWallets $wallets): array
    {
        $chosen = array_values(array_filter(array_map(fn (?ReferralReward $reward): ?int => $reward?->voucherId, [$terms->referrerReward, $terms->memberReward])));
        $issuable = collect($wallets->issuable())->map(fn (array $voucher): array => ['id' => $voucher['id'], 'name' => $voucher['name'], 'problem' => null])->keyBy('id');
        $others = Voucher::query()->whereKey($chosen)->whereKeyNot($issuable->keys()->all())->get()
            ->map(fn (Voucher $voucher): array => ['id' => $voucher->id, 'name' => $voucher->name, 'problem' => $voucher->notIssuableReason() ?? __('That Voucher can\'t be given now.')]);

        return $issuable->values()->concat($others)->values()->all();
    }
}
