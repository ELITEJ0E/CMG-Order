<?php

namespace App\Customer\Rewards;

use App\Customer\BusinessDay;
use App\Customer\CustomerModel;
use App\Customer\Loyalty\Tier;
use App\Customer\Offers\OfferIssue;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\Voucher;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A Reward (slice 13d, ADR-032): one of the Tenant's Vouchers offered for points in the mobile app's reward shop.
 * Exchanging it spends the points at once and puts a copy of the Voucher in the Member's Wallet, under the Reward's
 * own Voucher Issue. Several Rewards may sell one Voucher, at their own prices, each open to every Member or to some
 * Tiers (slice 13e). It may limit how many times one Member exchanges it, and its last day, before its Voucher's own
 * (HITL 45).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $voucher_id
 * @property string $name shown in the shop
 * @property string|null $description
 * @property int $points its price
 * @property bool $active in the shop
 * @property list<string>|null $tiers the Tier codes whose Members can exchange it; null for every Member
 * @property int|null $redemptions_per_member how many times one Member can exchange it; null for no limit
 * @property Carbon|null $redeem_until the last day it can be exchanged, in Malaysian time; null for its Voucher's last day
 * @property int $created_by the CDP user
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Voucher $voucher
 */
class Reward extends CustomerModel
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'active' => 'boolean',
            'tiers' => 'array',
            'redemptions_per_member' => 'integer',
            'redeem_until' => 'date',
        ];
    }

    /**
     * The key of its Voucher Issue, which every exchange adds a copy to. Campaign ROI reads only `campaign:` and
     * `automation-run:` keys, so an exchange is never credited to a Campaign (D5).
     */
    public function issueKey(): string
    {
        return 'reward:'.$this->id;
    }

    /**
     * Whether a Member can exchange it now: active, not past its last day, and its Voucher can still be issued.
     */
    public function onSale(): bool
    {
        return $this->active && ! $this->pastLastDay() && $this->voucher->isOpen();
    }

    /**
     * Its own last day to redeem has gone by, in Malaysian time (HITL 45).
     */
    public function pastLastDay(): bool
    {
        return $this->redeem_until !== null && BusinessDay::today()->toDateString() > $this->redeem_until->toDateString();
    }

    /**
     * How many more times the Member can exchange it under its limit per Member (HITL 45); null for no limit. Each
     * exchange is a copy under its Voucher Issue, used or not.
     */
    public function redemptionsLeftFor(string $memberId): ?int
    {
        if ($this->redemptions_per_member === null) {
            return null;
        }

        $made = MemberVoucher::query()
            ->where('member_id', $memberId)
            ->whereIn('offer_issue_id', OfferIssue::query()->where('issue_key', $this->issueKey())->select('id'))
            ->count();

        return max(0, $this->redemptions_per_member - $made);
    }

    /**
     * On sale, but its Voucher has no copies left under its cap (ADR-041): the shop shows it, and it cannot be
     * exchanged.
     */
    public function soldOut(): bool
    {
        return $this->voucher->copiesLeft() === 0;
    }

    /**
     * Whether a Member on the Tier can exchange it (D8). A code the programme no longer has matches no one (D9).
     */
    public function isFor(?Tier $tier): bool
    {
        return $this->tiers === null || ($tier !== null && in_array($tier->code, $this->tiers, true));
    }

    /**
     * @return BelongsTo<Voucher, $this>
     */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }
}
