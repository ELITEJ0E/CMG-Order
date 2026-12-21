<?php

namespace App\Customer\Loyalty;

use App\Customer\CustomerModel;
use App\Customer\Offers\OfferIssue;
use App\Customer\Reservations\Reservation;
use App\Customer\Vouchers\MemberVoucher;
use App\Models\User;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of a Member's Points Ledger. Entries are only ever added, by PointsLedger (L5): the database refuses an
 * update or a delete. `balance_after` is the sum of the Member's entries up to and including this one.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $member_id
 * @property PointKind $kind
 * @property int $points signed
 * @property int $balance_after
 * @property string|null $pos_order_id
 * @property string|null $reservation_id
 * @property string|null $member_voucher_id on a Reward's exchange: the copy of the Voucher it bought
 * @property int|null $offer_issue_id on profile points: the offer that gave them
 * @property int|null $referral_id on referral points (D5): the referral they rewarded or took back
 * @property int|null $earn_rate points per RM1 in millionths, on an order's first earning
 * @property int|null $user_id the staff user, on an adjustment
 * @property string|null $note
 * @property Carbon $recorded_at
 * @property-read User|null $user
 * @property-read Reservation|null $reservation
 * @property-read OfferIssue|null $offerIssue
 * @property-read MemberVoucher|null $memberVoucher
 */
class PointEntry extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => PointKind::class,
            'points' => 'integer',
            'balance_after' => 'integer',
            'earn_rate' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<OfferIssue, $this>
     */
    public function offerIssue(): BelongsTo
    {
        return $this->belongsTo(OfferIssue::class);
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<MemberVoucher, $this>
     */
    public function memberVoucher(): BelongsTo
    {
        return $this->belongsTo(MemberVoucher::class);
    }
}
