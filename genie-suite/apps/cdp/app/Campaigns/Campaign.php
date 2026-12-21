<?php

namespace App\Campaigns;

use App\Broadcasting\Broadcast;
use App\Broadcasting\BroadcastStatus;
use App\Models\InCdpDatabase;
use App\Models\User;
use App\Segments\Rules;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * An offer and the Broadcasts that carry it (slice 10b, D1): a name staff report on, and an optional offer, a Voucher
 * or points (slice 13g, D4), which each Broadcast gives the Members new to the Campaign (D5). Its results are its
 * Broadcasts' summed (D12). Since prototype v1.1 (K1) it has a goal, a timing and a state of its own, kept by
 * CampaignLifecycle.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property int|null $voucher_id the Customer API's Voucher, a Voucher offer's; the offer is fixed once a Broadcast
 *                                starts sending (D7)
 * @property CampaignGoal $goal
 * @property array<string, mixed>|null $goal_details the goal's own choices
 * @property CampaignTiming|null $timing null in a draft until chosen
 * @property Repeat|null $repeat a repeating Campaign's
 * @property Carbon|null $starts_on a self-promote Campaign's first day
 * @property Carbon|null $ends_on a repeating Campaign's last day of sends; a self-promote Campaign's last day
 * @property list<string>|null $outlets its Preferred Outlet (PreferredOutlets), null for All Outlets
 * @property list<string>|null $places where a self-promote Campaign's code is shared
 * @property string|null $promotion_spend RM, what promoting a self-promote Campaign cost
 * @property CampaignStatus $status
 * @property int|null $draft_step the builder step a draft was left at
 * @property array<string, mixed>|null $draft a draft's plan as the builder left it (K5), kept at launch so a Campaign whose
 *                                            first send fails is a draft again as it was launched
 * @property Carbon|null $ended_at
 * @property Carbon|null $deleted_at a draft's, once deleted (K6c); only a draft is
 * @property int $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User $creator
 */
class Campaign extends Model
{
    use BelongsToTenant;
    use HasOffer;
    use InCdpDatabase;
    use SoftDeletes;

    /** Once a Broadcast has reached any of these, the Campaign has given its offer (D7). */
    public const array OFFER_FIXING = [BroadcastStatus::Sending, BroadcastStatus::Sent, BroadcastStatus::Failed];

    protected $guarded = ['id'];

    /** A new Campaign is a draft until it is launched, its goal from scratch until one is picked. */
    protected $attributes = ['status' => 'draft', 'goal' => 'scratch'];

    protected function casts(): array
    {
        return [
            'goal' => CampaignGoal::class,
            'goal_details' => 'array',
            'timing' => CampaignTiming::class,
            'repeat' => Repeat::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'outlets' => 'array',
            'places' => 'array',
            'promotion_spend' => 'decimal:2',
            'status' => CampaignStatus::class,
            'draft_step' => 'integer',
            'draft' => 'array',
            'ended_at' => 'datetime',
        ];
    }

    public function isOfferFixed(): bool
    {
        return $this->broadcasts()->whereIn('status', self::OFFER_FIXING)->exists();
    }

    /**
     * @return HasMany<Broadcast, $this>
     */
    public function broadcasts(): HasMany
    {
        return $this->hasMany(Broadcast::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Who of its Segment a send messages: the Segment's rules, narrowed to its Preferred Outlet.
     */
    public function audience(Rules $segment): Rules
    {
        return PreferredOutlets::narrow($segment, PreferredOutlets::of($this->goal, $this->goal_details['outlet'] ?? null, $this->outlets));
    }
}
