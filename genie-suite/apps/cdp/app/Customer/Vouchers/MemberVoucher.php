<?php

namespace App\Customer\Vouchers;

use App\Customer\CustomerModel;
use App\Customer\Members\Member;
use App\Customer\Offers\OfferIssue;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A copy of a Voucher in a Member's Wallet (slice 7), used once (D7). The order whose `OrderCompleted` lists its
 * reservation uses it.
 *
 * @property string $id
 * @property int $tenant_id
 * @property int $voucher_id
 * @property string $member_id
 * @property int $offer_issue_id
 * @property MemberVoucherStatus $status
 * @property Carbon $issued_at
 * @property Carbon $valid_from the copy's first day, in Malaysian time (ADR-041)
 * @property Carbon $expires_on the copy's last day: the Voucher's, or counted from the issue
 * @property Carbon|null $used_at
 * @property string|null $reservation_id
 * @property bool $test put in a test Member's Wallet by Send to Test Members (HITL 63): counts in no figure or cap
 * @property-read Voucher $voucher
 * @property-read OfferIssue|null $offerIssue
 */
class MemberVoucher extends CustomerModel
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => MemberVoucherStatus::class,
            'issued_at' => 'datetime',
            'valid_from' => 'date',
            'expires_on' => 'date',
            'used_at' => 'datetime',
            'test' => 'boolean',
        ];
    }

    /**
     * The order a hold takes copies of one Voucher in (slice 13f, D4; ADR-034): a Campaign's or an Automation's
     * first, the newest issued first, so the latest outreach is credited; then the rest (a Reward's), the oldest
     * first. Copies of a Voucher share its terms and its last day, so the order costs the Member nothing. The source
     * is read by a subquery, so locking the copies locks no Voucher Issue.
     *
     * @param  Builder<MemberVoucher>  $query
     */
    public function scopeCreditOrder(Builder $query): void
    {
        $outreach = "(select source from offer_issues where offer_issues.id = member_vouchers.offer_issue_id) in ('campaign', 'automation')";

        $query->orderByRaw("case when {$outreach} then 0 else 1 end")
            ->orderByRaw("case when {$outreach} then issued_at end desc nulls last")
            ->orderBy('issued_at')
            ->orderBy('id');
    }

    /**
     * @return BelongsTo<Voucher, $this>
     */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * @return BelongsTo<OfferIssue, $this>
     */
    public function offerIssue(): BelongsTo
    {
        return $this->belongsTo(OfferIssue::class);
    }
}
