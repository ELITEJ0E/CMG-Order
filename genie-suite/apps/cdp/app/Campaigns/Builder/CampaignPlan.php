<?php

namespace App\Campaigns\Builder;

use App\Broadcasting\Broadcast;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignGoal;
use App\Campaigns\PreferredOutlets;
use App\Campaigns\Repeat;
use App\Customer\BusinessDay;
use App\Messaging\Fill;
use App\Messaging\MessageChannel;
use App\Segments\Rules;
use Carbon\CarbonImmutable;

/**
 * A Campaign as the builder has it (CDP prototype v1.1 `campaign-builder.html`, K5): each step's choices, whole or not.
 * A draft keeps it as it is (`campaigns.draft`); a launch checks it (PlanCheck) and makes the Campaign and its first
 * send from it (CampaignBuilder). Staff's SMS is kept as they wrote it, `RM0` and the brand added as it is sent.
 */
final readonly class CampaignPlan
{
    /** The dayparts a quiet-time offer can work in, by their Malaysian hours (`campaigns-data.js` DAYPARTS). */
    public const array DAYPARTS = [
        'breakfast' => ['07:00', '11:00'],
        'lunch' => ['11:30', '15:00'],
        'tea' => ['15:00', '17:00'],
        'dinner' => ['17:00', '21:00'],
        'late' => ['21:00', '22:00'],
    ];

    public const array DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /** The festivals with their dates built in; any other is named and dated by staff. */
    public const array FESTIVALS = ['Hari Raya', 'Chinese New Year', 'Deepavali', 'Christmas'];

    /** A Campaign's optional Occasion tag, to compare it with the same one next year. */
    public const array OCCASIONS = ['Christmas', 'Chinese New Year', 'Hari Raya', 'Deepavali', 'School holidays'];

    /** Where a self-promote Campaign's code is shared. */
    public const array PLACES = ['instagram', 'facebook', 'tiktok', 'influencers', 'paid_ads', 'posters', 'other'];

    /**
     * A goal's details before any is chosen: every key there, so the builder always gets an object with each of them,
     * never PHP's empty array (a JSON list).
     */
    public const array NO_DETAILS = [
        'dayparts' => [],
        'days' => [],
        'hours_from' => null,
        'hours_to' => null,
        'outlet' => null,
        'festival' => null,
        'festival_other' => false,
        'festival_date' => null,
        'festival_last' => null,
        'occasion' => null,
    ];

    /**
     * @param  array{dayparts?: list<string>, days?: list<string>, hours_from?: string|null, hours_to?: string|null, outlet?: string|null, festival?: string|null, festival_other?: bool, festival_date?: string|null, festival_last?: string|null, occasion?: string|null}  $details
     * @param  list<string>|null  $outlets  the Preferred Outlet, null for All Outlets
     * @param  list<MessageChannel>  $channels
     * @param  array<string, Fill>  $fills
     * @param  'now'|'later'|'repeat'|null  $when
     * @param  list<string>  $places
     */
    public function __construct(
        public string $name = '',
        public CampaignGoal $goal = CampaignGoal::Scratch,
        public array $details = self::NO_DETAILS,
        public ?int $segmentId = null,
        public ?array $outlets = null,
        public ?int $voucherId = null,
        public array $channels = [],
        public ?int $whatsappTemplateId = null,
        public array $fills = [],
        public ?string $smsBody = null,
        public bool $smsOwn = false,
        public ?string $noAppBody = null,
        public ?string $pushTitle = null,
        public ?string $pushBody = null,
        public bool $pushOwn = false,
        public ?string $when = null,
        public ?string $sendOn = null,
        public ?string $sendTime = null,
        public ?Repeat $repeat = null,
        public ?string $startsOn = null,
        public ?string $endsOn = null,
        public bool $leaveOutRecent = true,
        public array $places = [],
        public ?string $promotionSpend = null,
        public int $step = 0,
    ) {}

    /**
     * From the builder's fields, or a draft as it was kept: what is not there is not set.
     *
     * @param  array<string, mixed>  $plan
     */
    public static function fromArray(array $plan): self
    {
        $string = fn (string $key): ?string => is_string($plan[$key] ?? null) && trim($plan[$key]) !== '' ? $plan[$key] : null;
        $int = fn (string $key): ?int => is_numeric($plan[$key] ?? null) ? (int) $plan[$key] : null;
        $list = fn (mixed $value): array => is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
        $details = is_array($plan['details'] ?? null) ? $plan['details'] : [];
        $message = PlanMessage::fromArray($plan);

        return new self(
            name: is_string($plan['name'] ?? null) ? trim($plan['name']) : '',
            goal: CampaignGoal::tryFrom((string) ($plan['goal'] ?? '')) ?? CampaignGoal::Scratch,
            details: [
                'dayparts' => $list($details['dayparts'] ?? []),
                'days' => $list($details['days'] ?? []),
                'hours_from' => $details['hours_from'] ?? null,
                'hours_to' => $details['hours_to'] ?? null,
                'outlet' => $details['outlet'] ?? null,
                'festival' => $details['festival'] ?? null,
                'festival_other' => (bool) ($details['festival_other'] ?? false),
                'festival_date' => $details['festival_date'] ?? null,
                'festival_last' => $details['festival_last'] ?? null,
                'occasion' => $details['occasion'] ?? null,
            ],
            segmentId: $int('segment_id'),
            outlets: is_array($plan['outlets'] ?? null) ? array_values(array_unique($list($plan['outlets']))) : null,
            voucherId: $message->voucherId,
            channels: $message->channels,
            whatsappTemplateId: $message->whatsappTemplateId,
            fills: $message->fills,
            smsBody: $message->smsBody,
            smsOwn: (bool) ($plan['sms_own'] ?? false),
            noAppBody: $message->noAppBody,
            pushTitle: $message->pushTitle,
            pushBody: $message->pushBody,
            pushOwn: (bool) ($plan['push_own'] ?? false),
            when: in_array($plan['when'] ?? null, ['now', 'later', 'repeat'], true) ? $plan['when'] : null,
            sendOn: $string('send_on'),
            sendTime: $string('send_time'),
            repeat: Repeat::tryFrom((string) ($plan['repeat'] ?? '')),
            startsOn: $string('starts_on'),
            endsOn: $string('ends_on'),
            leaveOutRecent: (bool) ($plan['leave_out_recent'] ?? true),
            places: $list($plan['places'] ?? []),
            promotionSpend: is_numeric($plan['promotion_spend'] ?? null) ? number_format((float) $plan['promotion_spend'], 2, '.', '') : null,
            step: max(0, $int('step') ?? 0),
        );
    }

    /**
     * The plan a Campaign was launched with, or its draft's (K5 keeps it). A Campaign made before the builder kept one
     * is rebuilt from its goal and choices and its latest send's Segment, channels and text.
     */
    public static function ofCampaign(Campaign $campaign): self
    {
        if ($campaign->draft !== null) {
            return self::fromArray($campaign->draft);
        }

        /** @var Broadcast|null $send */
        $send = $campaign->broadcasts()->whereNull('follow_up')->orderByDesc('send_at')->orderByDesc('id')->first();
        $details = $campaign->goal_details ?? [];

        return self::fromArray([
            'name' => $campaign->name,
            'goal' => $campaign->goal->value,
            'details' => [
                'dayparts' => $details['dayparts'] ?? [],
                'days' => $details['days'] ?? [],
                'hours_from' => $details['hours'][0] ?? null,
                'hours_to' => $details['hours'][1] ?? null,
                'outlet' => $details['outlet'] ?? null,
                'festival' => $details['festival'] ?? null,
                'festival_other' => isset($details['festival']) && ! in_array($details['festival'], self::FESTIVALS, true),
                'festival_date' => $details['festival_date'] ?? null,
                'festival_last' => $details['festival_last'] ?? null,
                'occasion' => $details['occasion'] ?? null,
            ],
            'outlets' => $campaign->outlets,
            'voucher_id' => $campaign->voucher_id,
            'segment_id' => $send?->segment_id,
            'channels' => $send?->channels?->map(fn (MessageChannel $channel): string => $channel->value)->all() ?? [],
            'whatsapp_template_id' => $send?->whatsapp_template_id,
            'fills' => $send?->fills ?? [],
            'sms_body' => $send?->body,
            'sms_own' => $send?->body !== null,
            'no_app_body' => $send?->no_app_body,
            'push_title' => $send?->push_title,
            'push_body' => $send?->push_body,
            'push_own' => $send?->push_title !== null,
            'leave_out_recent' => $send?->leave_out_recent ?? true,
            'places' => $campaign->places ?? [],
            'promotion_spend' => null,
        ]);
    }

    /**
     * As the builder posts it, and a draft keeps it.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'goal' => $this->goal->value,
            'details' => [...self::NO_DETAILS, ...$this->details],
            'segment_id' => $this->segmentId,
            'outlets' => $this->outlets,
            'voucher_id' => $this->voucherId,
            'channels' => array_map(fn (MessageChannel $channel): string => $channel->value, $this->channels),
            'whatsapp_template_id' => $this->whatsappTemplateId,
            'fills' => PlanMessage::fillsOut($this->fills),
            'sms_body' => $this->smsBody,
            'sms_own' => $this->smsOwn,
            'no_app_body' => $this->noAppBody,
            'push_title' => $this->pushTitle,
            'push_body' => $this->pushBody,
            'push_own' => $this->pushOwn,
            'when' => $this->when,
            'send_on' => $this->sendOn,
            'send_time' => $this->sendTime,
            'repeat' => $this->repeat?->value,
            'starts_on' => $this->startsOn,
            'ends_on' => $this->endsOn,
            'leave_out_recent' => $this->leaveOutRecent,
            'places' => $this->places,
            'promotion_spend' => $this->promotionSpend,
            'step' => $this->step,
        ];
    }

    /**
     * Its offer and message, as an Automation's plan has them too.
     */
    public function message(): PlanMessage
    {
        return new PlanMessage($this->voucherId, $this->channels, $this->whatsappTemplateId, $this->fills, $this->smsBody, $this->noAppBody, $this->pushTitle, $this->pushBody);
    }

    /**
     * Sign-ups: a code staff share themselves, so no Segment, message or time (`promo: true`).
     */
    public function isSelfPromote(): bool
    {
        return $this->goal->isSelfPromote();
    }

    /**
     * The Preferred Outlet that applies: the outlet goal's own, else staff's; null for every outlet.
     *
     * @return list<string>|null
     */
    public function preferredOutlets(): ?array
    {
        return PreferredOutlets::of($this->goal, $this->details['outlet'] ?? null, $this->outlets);
    }

    /**
     * Who of the Segment it messages: its rules, narrowed to the Preferred Outlet.
     */
    public function audience(Rules $segment): Rules
    {
        return PreferredOutlets::narrow($segment, $this->preferredOutlets());
    }

    /**
     * Whether it sends on a channel.
     */
    public function sends(MessageChannel $channel): bool
    {
        return $this->message()->sends($channel);
    }

    /**
     * The first send's time, or null to send now (or for none yet).
     */
    public function sendAt(): ?CarbonImmutable
    {
        if ($this->when === 'now' || $this->sendOn === null || $this->sendTime === null) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$this->sendOn} {$this->sendTime}", BusinessDay::TIMEZONE)?->utc();
    }

    /**
     * The goal's own choices as the Campaign keeps them: only those its goal has.
     *
     * @return array<string, mixed>|null
     */
    public function goalDetails(): ?array
    {
        $details = $this->details;
        $occasion = in_array($details['occasion'] ?? null, self::OCCASIONS, true) ? ['occasion' => $details['occasion']] : [];

        return match ($this->goal) {
            CampaignGoal::QuietTime => ($details['hours_from'] ?? null) !== null
                ? ['hours' => [$details['hours_from'], $details['hours_to']], 'days' => $details['days'] ?? [], ...$occasion]
                : ['dayparts' => $details['dayparts'] ?? [], 'days' => $details['days'] ?? [], ...$occasion],
            CampaignGoal::OneOutlet => ['outlet' => $details['outlet'] ?? null, ...$occasion],
            CampaignGoal::Festive => array_filter([
                'festival' => $details['festival'] ?? null,
                'festival_date' => ($details['festival_other'] ?? false) ? ($details['festival_date'] ?? null) : null,
                'festival_last' => ($details['festival_other'] ?? false) ? ($details['festival_last'] ?? null) : null,
            ]),
            default => $occasion === [] ? null : $occasion,
        };
    }
}
