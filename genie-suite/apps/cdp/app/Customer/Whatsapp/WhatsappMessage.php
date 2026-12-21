<?php

namespace App\Customer\Whatsapp;

use App\Customer\CustomerModel;
use App\Messaging\Fill;
use App\Messaging\MessageChannel;
use App\Messaging\Whatsapp\TemplateContent;
use App\Messaging\Whatsapp\TemplateLanguage;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A Broadcast's WhatsApp (K2b): the approved template version it sends, as it was approved, and what fills each blank.
 * It names the channel its unreachable Members are handed to next (ADR-046).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $broadcast_id
 * @property int|null $test_by the CDP user who sent it as a test (K2e)
 * @property int $template_version_id the CDP's
 * @property string $template_name Meta's
 * @property TemplateLanguage $language
 * @property array<string, mixed> $content
 * @property array<string, array<string, string>> $fills
 * @property int|null $offer_issue_id
 * @property MessageChannel|null $next_channel
 * @property Carbon|null $paused_at while its Campaign is paused: its queued Deliveries wait (K2e)
 * @property Carbon|null $cancelled_at once its Campaign ended: its queued Deliveries are skipped (K2e)
 * @property Carbon $created_at
 */
class WhatsappMessage extends CustomerModel
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['language' => TemplateLanguage::class, 'content' => 'array', 'fills' => 'array', 'next_channel' => MessageChannel::class, 'paused_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function templateContent(): TemplateContent
    {
        return TemplateContent::fromArray($this->content);
    }

    /**
     * @return array<string, Fill> by blank
     */
    public function blankFills(): array
    {
        return array_map(Fill::fromArray(...), $this->fills);
    }

    /**
     * @return HasMany<WhatsappDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WhatsappDelivery::class);
    }
}
