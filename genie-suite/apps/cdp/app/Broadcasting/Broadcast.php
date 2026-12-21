<?php

namespace App\Broadcasting;

use App\Automations\AutomationRun;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Broadcasting\Whatsapp\WhatsappTemplateVersion;
use App\Campaigns\Campaign;
use App\Campaigns\FollowUp;
use App\Messaging\Fill;
use App\Messaging\MessageChannel;
use App\Messaging\PushText;
use App\Messaging\SmsEncoding;
use App\Messaging\SmsText;
use App\Models\InCdpDatabase;
use App\Models\User;
use App\Segments\Segment;
use App\Segments\SegmentVersion;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One send to Members (slice 9), each Member messaged on the first of its channels that reaches them (ADR-046): a
 * Campaign's, to its own Segment version, now or at a set time (slice 10b, D1), or an Automation run's (slice 10). A
 * Campaign's exists from when it is scheduled, with the message staff launched (D9), and goes from scheduled through sending to sent, or is cancelled or failed (D11). It also puts the Campaign's
 * Voucher in the Wallets of the Members new to the Campaign (D5), and may do only that (D6). It is never deleted, and
 * what it sends never changes once it is sending (`broadcasts_guard`). Its Deliveries, one per Member, are the
 * Customer API's (slice 9, D9), read through SmsDeliveries::summaries().
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $campaign_id
 * @property int|null $automation_run_id
 * @property int|null $segment_id null for an Automation run's
 * @property int|null $segment_version_id pinned at the review (D10)
 * @property int|null $sms_template_id the midfi SMS template its text started from, if any (D3); none since K10
 * @property string|null $body staff's text, before `RM0` and the brand
 * @property string|null $text the SMS as sent, `RM0` included
 * @property Collection<int, MessageChannel>|null $channels the channels it may use, tried in the Tenant's order (ADR-046);
 *                                                          none when only the offer goes out (slice 10b, D6)
 * @property string|null $push_title staff's, `{brand}` filled in when it is sent (slice 9c, D4)
 * @property string|null $push_body
 * @property int|null $whatsapp_template_id the WhatsApp template it sends (K2b)
 * @property int|null $whatsapp_template_version_id its approved version, pinned at the review as the text is
 * @property array<string, array<string, string>>|null $fills what fills each blank its WhatsApp and SMS hold (K2b, K2c)
 * @property string|null $no_app_body staff's SMS for Members without the Mobile App, when it gives a Voucher (K2c)
 * @property string|null $no_app_text that SMS as sent, `RM0` and the brand first
 * @property bool $leave_out_recent whether it leaves out Members a Campaign with the same goal messaged in the last 14
 *                                  days (K2d), ticked by default
 * @property int|null $left_out_recent how many it left out, once its Snapshot is taken
 * @property FollowUp|null $follow_up whom it follows up, for a Campaign's Follow Up (K2d)
 * @property SmsEncoding|null $encoding
 * @property Carbon $send_at
 * @property BroadcastStatus $status
 * @property string|null $failure
 * @property Carbon|null $facts_as_of
 * @property int|null $recipients the Audience Snapshot's Members
 * @property int|null $offer_issue_id the Customer API's Offer Issue of the Campaign's offer
 * @property int|null $scheduled_by null for an Automation run's
 * @property int|null $cancelled_by
 * @property Carbon|null $started_at
 * @property Carbon|null $sent_at when it went out
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Campaign|null $campaign
 * @property-read AutomationRun|null $automationRun
 * @property-read Segment|null $segment
 * @property-read SegmentVersion|null $segmentVersion
 * @property-read WhatsappTemplate|null $whatsappTemplate
 * @property-read WhatsappTemplateVersion|null $whatsappVersion
 * @property-read User|null $scheduler
 */
class Broadcast extends Model
{
    use BelongsToTenant;
    use InCdpDatabase;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'encoding' => SmsEncoding::class,
            'leave_out_recent' => 'boolean',
            'follow_up' => FollowUp::class,
            'channels' => AsEnumCollection::of(MessageChannel::class),
            'fills' => 'array',
            'status' => BroadcastStatus::class,
            'send_at' => 'datetime',
            'facts_as_of' => 'date',
            'started_at' => 'datetime',
            'sent_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * Whether it sends a push, on any of its channels.
     */
    public function sendsPush(): bool
    {
        return $this->channels?->contains(MessageChannel::Push) === true;
    }

    /**
     * The message as it goes out, or null when it only puts the Campaign's Voucher in Wallets (D6).
     */
    public function sms(): ?SmsText
    {
        return $this->text === null ? null : SmsText::of($this->text);
    }

    /**
     * The SMS for Members without the Mobile App, or null when they get the same as everyone (K2c).
     */
    public function noAppSms(): ?SmsText
    {
        return $this->no_app_text === null ? null : SmsText::of($this->no_app_text);
    }

    /**
     * What fills each blank, by blank.
     *
     * @return array<string, Fill>
     */
    public function blankFills(): array
    {
        return array_map(Fill::fromArray(...), $this->fills ?? []);
    }

    /**
     * The push as it goes out now, the brand filled in, or null when it sends none (slice 9c).
     */
    public function push(): ?PushText
    {
        return $this->sendsPush()
            ? BroadcastPush::compose((string) $this->push_title, (string) $this->push_body, BroadcastText::brand())
            : null;
    }

    /**
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * @return BelongsTo<AutomationRun, $this>
     */
    public function automationRun(): BelongsTo
    {
        return $this->belongsTo(AutomationRun::class);
    }

    /**
     * @return BelongsTo<Segment, $this>
     */
    public function segment(): BelongsTo
    {
        return $this->belongsTo(Segment::class);
    }

    /**
     * @return BelongsTo<SegmentVersion, $this>
     */
    public function segmentVersion(): BelongsTo
    {
        return $this->belongsTo(SegmentVersion::class);
    }

    /**
     * Whether it sends a WhatsApp, on any of its channels.
     */
    public function sendsWhatsapp(): bool
    {
        return $this->channels?->contains(MessageChannel::Whatsapp) === true;
    }

    /**
     * @return BelongsTo<WhatsappTemplate, $this>
     */
    public function whatsappTemplate(): BelongsTo
    {
        return $this->belongsTo(WhatsappTemplate::class);
    }

    /**
     * @return BelongsTo<WhatsappTemplateVersion, $this>
     */
    public function whatsappVersion(): BelongsTo
    {
        return $this->belongsTo(WhatsappTemplateVersion::class, 'whatsapp_template_version_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function scheduler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scheduled_by');
    }
}
