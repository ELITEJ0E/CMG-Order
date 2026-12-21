<?php

namespace App\Customer\Referrals;

use App\Customer\CustomerModel;
use App\Customer\Members\Member;
use App\Customer\Vouchers\MemberVoucher;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A Member who joined with another's referral code (D5): who referred them, the rules as they were then, and how far
 * it got. The one row a referral has: All Referrals lists them, and the referrer's profile shows theirs.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $referrer_id
 * @property string $member_id the friend who joined
 * @property string $code the code they joined with
 * @property array{min_order: int, within_days: int|null, referrer_reward: array{kind: string, voucher_id: int|null, points: int|null}|null, member_reward: array{kind: string, voucher_id: int|null, points: int|null}|null, yearly_cap: int} $rules
 * @property ReferralStatus $status
 * @property string|null $blocked_reason `same_device` or `same_phone`
 * @property string|null $device_hash
 * @property Carbon $joined_on
 * @property Carbon|null $expires_on the last day a first order can qualify; null: no limit
 * @property string|null $pos_order_id the first order that qualified
 * @property int|null $first_order_amount what it came to then, after refunds, in sen
 * @property Carbon|null $qualified_on its business day
 * @property Carbon|null $qualified_at
 * @property RewardOutcome|null $referrer_outcome
 * @property string|null $referrer_member_voucher_id
 * @property int|null $referrer_points
 * @property string|null $referrer_note why it was not given
 * @property RewardOutcome|null $member_outcome
 * @property string|null $member_member_voucher_id
 * @property int|null $member_points
 * @property string|null $member_note
 * @property Carbon|null $taken_back_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Member $referrer
 * @property-read Member $member
 */
class Referral extends CustomerModel
{
    use BelongsToTenant;

    protected $table = 'referrals';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'rules' => 'array',
            'status' => ReferralStatus::class,
            'joined_on' => 'date',
            'expires_on' => 'date',
            'first_order_amount' => 'integer',
            'qualified_on' => 'date',
            'qualified_at' => 'datetime',
            'referrer_outcome' => RewardOutcome::class,
            'referrer_points' => 'integer',
            'member_outcome' => RewardOutcome::class,
            'member_points' => 'integer',
            'taken_back_at' => 'datetime',
        ];
    }

    /**
     * Pending, with its last day for a first order passed.
     */
    public function expiredOn(CarbonImmutable $today): bool
    {
        return $this->status === ReferralStatus::Pending && $this->expires_on !== null && $this->expires_on->toDateString() < $today->toDateString();
    }

    /**
     * What the page shows it as: one of All Referrals' detailed states.
     */
    public function state(CarbonImmutable $today): string
    {
        return match ($this->status) {
            ReferralStatus::Pending => $this->expiredOn($today) ? 'expired' : 'waiting',
            ReferralStatus::Blocked => 'blocked',
            ReferralStatus::Rewarded => 'rewarded',
            ReferralStatus::TakenBack => 'taken_back',
        };
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'referrer_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id')->withTrashed();
    }

    /**
     * @return BelongsTo<MemberVoucher, $this>
     */
    public function referrerCopy(): BelongsTo
    {
        return $this->belongsTo(MemberVoucher::class, 'referrer_member_voucher_id');
    }

    /**
     * @return BelongsTo<MemberVoucher, $this>
     */
    public function memberCopy(): BelongsTo
    {
        return $this->belongsTo(MemberVoucher::class, 'member_member_voucher_id');
    }
}
