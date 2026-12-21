<?php

namespace App\Customer\Offers;

use App\Customer\CustomerModel;
use App\Models\User;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One time an offer went out, with its terms and what came of it (slice 13g, D9): a Voucher issued by staff to a
 * Segment (slice 7, D12), by a Campaign's Broadcast or an Automation run (slice 10), or a Reward's running issue (slice
 * 13d); or points for a complete profile, from a Campaign or an Automation. A profile offer's terms are fixed when it
 * goes out (D10), and `offer_members` records whom it reached (D11).
 *
 * @property int $id
 * @property int $tenant_id
 * @property OfferKind $offer
 * @property int|null $voucher_id a Voucher offer's
 * @property int|null $points a profile offer's points
 * @property Carbon|null $starts_on a points offer's first day, in Malaysian time
 * @property Carbon|null $ends_on a points offer's last day
 * @property string $source segment, campaign, automation, reward, or test (Send to Test Members, HITL 63)
 * @property string|null $source_name the Segment's, Campaign's, Automation's or Reward's name as it was
 * @property string|null $issue_key
 * @property int|null $segment_id the CDP's Segment
 * @property int|null $segment_version_id
 * @property string|null $segment_name as it was at the issue
 * @property Carbon|null $facts_as_of
 * @property int|null $issued_by the CDP user
 * @property int $members the Members it was given to; a Reward's exchanges
 * @property int $issued the copies put in Wallets; the Members a points offer reached
 * @property int $already_held the Members skipped, as they still held an unused copy (D8); 0 since slice 13e (D2)
 * @property int $already_complete a profile offer's Members left out, as their profile was complete
 * @property int $capped an Automation run's Members left out once the Voucher's total cap was reached (ADR-041)
 * @property int $at_limit the Members left out as they had their per-Member limit of copies of the Voucher
 * @property int $not_eligible the Members left out as they are not among those who can use the Voucher (its tiers or
 *                             Segments)
 * @property Carbon $issued_at
 */
class OfferIssue extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'offer' => OfferKind::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'facts_as_of' => 'date',
            'members' => 'integer',
            'issued' => 'integer',
            'already_held' => 'integer',
            'already_complete' => 'integer',
            'capped' => 'integer',
            'at_limit' => 'integer',
            'not_eligible' => 'integer',
            'issued_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * @return HasMany<OfferMember, $this>
     */
    public function reached(): HasMany
    {
        return $this->hasMany(OfferMember::class);
    }
}
