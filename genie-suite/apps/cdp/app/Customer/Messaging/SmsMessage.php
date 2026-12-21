<?php

namespace App\Customer\Messaging;

use App\Customer\CustomerModel;
use App\Messaging\Fill;
use App\Messaging\MessageChannel;
use App\Messaging\SmsEncoding;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One text sent to many Members (a Broadcast), or to a staff phone (a test). A Broadcast's names the channel its
 * unreachable Members are handed to next (ADR-046).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $broadcast_id
 * @property int|null $test_by
 * @property string $text
 * @property SmsEncoding $encoding
 * @property string|null $no_app_text for Members without the Mobile App (K2c)
 * @property array<string, array{source: string, fallback: string, text?: string}>|null $fills by blank
 * @property int|null $offer_issue_id whose Voucher the voucher blanks name
 * @property MessageChannel|null $next_channel
 * @property Carbon|null $paused_at while its Campaign is paused: its queued Deliveries wait (K2e)
 * @property Carbon|null $cancelled_at once its Campaign ended: its queued Deliveries are skipped (K2e)
 * @property Carbon $created_at
 */
class SmsMessage extends CustomerModel
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['encoding' => SmsEncoding::class, 'next_channel' => MessageChannel::class, 'paused_at' => 'datetime', 'cancelled_at' => 'datetime', 'fills' => 'array'];
    }

    /**
     * @return array<string, Fill> by blank
     */
    public function blankFills(): array
    {
        return array_map(Fill::fromArray(...), $this->fills ?? []);
    }

    /**
     * @return HasMany<SmsDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(SmsDelivery::class);
    }
}
