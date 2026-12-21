<?php

namespace App\Automations;

use App\Broadcasting\Broadcast;
use App\Campaigns\HasOffer;
use App\Models\InCdpDatabase;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One batch of an Automation's due Moments (slice 10; K8a), delivered together: the offer first, then the message
 * (D6). It keeps the offer and the message its Automation had when it ran, and how many Moments it skipped, by why.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $automation_id
 * @property int $moments considered in this batch, near-tier Members included
 * @property int $members fired for
 * @property int $stale Moments due more than 2 days ago, skipped (D14)
 * @property int $capped Moments of Members its once rule had already reached
 * @property int $changed Moments that no longer held when they fell due (K8a)
 * @property int $other_outlet Moments of Members not of its Preferred Outlets (K8a)
 * @property int|null $voucher_id
 * @property array<string, mixed>|null $message the Automation's message columns when it ran, null for the offer alone
 * @property int|null $offer_issue_id the Customer API's Offer Issue
 * @property string|null $failure
 * @property Carbon|null $delivered_at
 * @property Carbon $created_at
 * @property-read Automation $automation
 * @property-read Broadcast|null $broadcast
 */
class AutomationRun extends Model
{
    use BelongsToTenant;
    use HasOffer;
    use InCdpDatabase;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['delivered_at' => 'datetime', 'message' => 'array'];
    }

    public function isSettled(): bool
    {
        return $this->delivered_at !== null || $this->failure !== null;
    }

    /**
     * @return BelongsTo<Automation, $this>
     */
    public function automation(): BelongsTo
    {
        return $this->belongsTo(Automation::class);
    }

    /**
     * @return HasOne<Broadcast, $this>
     */
    public function broadcast(): HasOne
    {
        return $this->hasOne(Broadcast::class);
    }

    /**
     * @return HasMany<AutomationFiring, $this>
     */
    public function firings(): HasMany
    {
        return $this->hasMany(AutomationFiring::class);
    }
}
