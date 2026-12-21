<?php

namespace App\Automations;

use App\Broadcasting\BroadcastPush;
use App\Broadcasting\BroadcastText;
use App\Campaigns\HasOffer;
use App\Messaging\MessageChannel;
use App\Messaging\PushText;
use App\Messaging\SmsEncoding;
use App\Models\InCdpDatabase;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Reaches each Member its trigger names (CDP prototype v1.1, K8a; slice 10, C6), one Automation a trigger per Tenant:
 * gives its offer (a Voucher or points, slice 13g, D8), then sends its message on the first of its channels in the
 * Tenant's channel order that reaches them (ADR-046). It goes out when its timing falls due after it was switched on
 * (D14), at its Send At time where the timing is in days, and reaches a Member as often as its trigger's once rule
 * allows; the Tenant-wide cap is the Customer API's (D10). Its message columns are a Campaign send's, as
 * `CampaignBuilder::send` writes them.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property AutomationTrigger $trigger one Automation a trigger per Tenant, never changed
 * @property AutomationTiming $timing
 * @property int|null $timing_value its days, or near tier's %
 * @property string|null $send_at `HH:MM` in Malaysia time, a half-hour from 09:00 to 20:30, for a timing in days; null
 *                                for the trigger's own time (a dated trigger's: when quiet hours end)
 * @property list<string>|null $outlets its Preferred Outlet, null for All Outlets
 * @property int|null $voucher_id the Customer API's Voucher, a Voucher offer's
 * @property Collection<int, MessageChannel>|null $channels none when only the offer goes out
 * @property string|null $body staff's SMS, before `RM0` and the brand
 * @property string|null $text the SMS as composed when it was saved
 * @property SmsEncoding|null $encoding
 * @property string|null $no_app_body staff's SMS for Members without the Mobile App, with a Voucher (K2c)
 * @property string|null $no_app_text
 * @property string|null $push_title
 * @property string|null $push_body
 * @property int|null $whatsapp_template_id
 * @property int|null $whatsapp_template_version_id its approved version, pinned when it is saved
 * @property array<string, array<string, string>>|null $fills what fills each blank its WhatsApp and SMS hold
 * @property array<string, mixed>|null $plan the builder's choices as it left them, for it to reopen (K8b)
 * @property Carbon|null $active_since null while off
 * @property Carbon|null $first_fired_at
 * @property int $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Automation extends Model
{
    use BelongsToTenant;
    use HasOffer;
    use InCdpDatabase;

    /** Its message, as a Campaign send keeps it (CampaignLifecycle::MESSAGE, less the midfi SMS template). */
    public const array MESSAGE = [
        'channels', 'body', 'text', 'encoding', 'no_app_body', 'no_app_text', 'push_title', 'push_body',
        'whatsapp_template_id', 'whatsapp_template_version_id', 'fills',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'trigger' => AutomationTrigger::class,
            'timing' => AutomationTiming::class,
            'timing_value' => 'integer',
            'outlets' => 'array',
            'channels' => AsEnumCollection::of(MessageChannel::class),
            'encoding' => SmsEncoding::class,
            'fills' => 'array',
            'plan' => 'array',
            'active_since' => 'datetime',
            'first_fired_at' => 'datetime',
        ];
    }

    /**
     * The triggers with no Automation yet (one a trigger per Tenant), in the prototype's order (BD's: joining, loyalty,
     * bringing people back): New Automation's choices and All Automations' Not Set Up (K8c).
     *
     * @return list<AutomationTrigger>
     */
    public static function freeTriggers(): array
    {
        $taken = self::query()->pluck('trigger')->all();

        return array_values(array_filter(AutomationTrigger::cases(), fn (AutomationTrigger $trigger): bool => ! in_array($trigger, $taken, true)));
    }

    public function isActive(): bool
    {
        return $this->active_since !== null;
    }

    public function hasFired(): bool
    {
        return $this->first_fired_at !== null;
    }

    /**
     * Its message as a run keeps it, or null when only the offer goes out.
     *
     * @return array<string, mixed>|null
     */
    public function message(): ?array
    {
        if ($this->channels === null || $this->channels->isEmpty()) {
            return null;
        }

        return [
            ...$this->only(self::MESSAGE),
            'channels' => $this->channels->map(fn (MessageChannel $channel): string => $channel->value)->values()->all(),
            'encoding' => $this->encoding?->value,
        ];
    }

    /**
     * The push as it would go out now, the brand filled in, or null when it sends none.
     */
    public function push(): ?PushText
    {
        return $this->channels?->contains(MessageChannel::Push) === true
            ? BroadcastPush::compose((string) $this->push_title, (string) $this->push_body, BroadcastText::brand())
            : null;
    }

    /**
     * @return HasMany<AutomationRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(AutomationRun::class);
    }

    /**
     * @return HasMany<AutomationFiring, $this>
     */
    public function firings(): HasMany
    {
        return $this->hasMany(AutomationFiring::class);
    }
}
