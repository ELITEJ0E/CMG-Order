<?php

namespace App\Customer\Push;

use App\Customer\CustomerModel;
use App\Messaging\Fill;
use App\Messaging\MessageChannel;
use App\Messaging\PushText;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One push sent to many Members (a Broadcast), or to a Test Phone's Member (a test), with where tapping it leads
 * (slice 9c, D10, D15). A Broadcast's names the channel its unreachable Members are handed to next (ADR-046).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $broadcast_id
 * @property int|null $test_by
 * @property string $title
 * @property string $body
 * @property PushOpens $opens
 * @property int|null $voucher_id
 * @property array<string, array{source: string, fallback: string, text?: string}>|null $fills by blank (K2c)
 * @property int|null $offer_issue_id whose Voucher the voucher blanks name
 * @property MessageChannel|null $next_channel
 * @property Carbon|null $paused_at while its Campaign is paused: its queued Deliveries wait (K2e)
 * @property Carbon|null $cancelled_at once its Campaign ended: its queued Deliveries are skipped (K2e)
 * @property Carbon $created_at
 */
class PushMessage extends CustomerModel
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['opens' => PushOpens::class, 'next_channel' => MessageChannel::class, 'paused_at' => 'datetime', 'cancelled_at' => 'datetime', 'fills' => 'array'];
    }

    /**
     * @return array<string, Fill> by blank
     */
    public function blankFills(): array
    {
        return array_map(Fill::fromArray(...), $this->fills ?? []);
    }

    public function push(): PushText
    {
        return new PushText($this->title, $this->body);
    }

    public function link(): PushLink
    {
        return new PushLink($this->opens, $this->voucher_id);
    }

    /**
     * @return HasMany<PushDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(PushDelivery::class);
    }
}
