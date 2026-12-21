<?php

namespace App\Campaigns\Builder;

use App\Broadcasting\BroadcastText;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Messaging\Fill;
use App\Messaging\MessageChannel;
use stdClass;

/**
 * The offer and message a builder plan sends (K5; K8b): a Voucher or none, the channels, and each one's text, with what
 * fills the blanks they hold. A Campaign's plan and an Automation's share it, as their Offer and Message steps are the
 * same: MessageCheck checks it, and its columns are what a Campaign send and an Automation both keep.
 */
final readonly class PlanMessage
{
    /**
     * @param  list<MessageChannel>  $channels
     * @param  array<string, Fill>  $fills
     */
    public function __construct(
        public ?int $voucherId = null,
        public array $channels = [],
        public ?int $whatsappTemplateId = null,
        public array $fills = [],
        public ?string $smsBody = null,
        public ?string $noAppBody = null,
        public ?string $pushTitle = null,
        public ?string $pushBody = null,
    ) {}

    /**
     * From the builder's fields: what is not there is not set.
     *
     * @param  array<string, mixed>  $plan
     */
    public static function fromArray(array $plan): self
    {
        $string = fn (string $key): ?string => is_string($plan[$key] ?? null) && trim($plan[$key]) !== '' ? $plan[$key] : null;
        $int = fn (string $key): ?int => is_numeric($plan[$key] ?? null) ? (int) $plan[$key] : null;
        $fills = [];

        $given = $plan['fills'] ?? null;

        foreach (is_array($given) || $given instanceof stdClass ? (array) $given : [] as $blank => $fill) {
            if (is_string($blank) && is_array($fill) && is_string($fill['source'] ?? null)) {
                $fills[$blank] = Fill::fromArray($fill);
            }
        }

        return new self(
            voucherId: $int('voucher_id'),
            channels: array_values(array_filter(array_map(fn (mixed $channel): ?MessageChannel => is_string($channel) ? MessageChannel::tryFrom($channel) : null, is_array($plan['channels'] ?? null) ? $plan['channels'] : []))),
            whatsappTemplateId: $int('whatsapp_template_id'),
            fills: $fills,
            smsBody: $string('sms_body'),
            noAppBody: $string('no_app_body'),
            pushTitle: $string('push_title'),
            pushBody: $string('push_body'),
        );
    }

    /**
     * As the builder posts it.
     *
     * @return array{voucher_id: int|null, channels: list<string>, whatsapp_template_id: int|null, fills: stdClass, sms_body: string|null, no_app_body: string|null, push_title: string|null, push_body: string|null}
     */
    public function toArray(): array
    {
        return [
            'voucher_id' => $this->voucherId,
            'channels' => array_map(fn (MessageChannel $channel): string => $channel->value, $this->channels),
            'whatsapp_template_id' => $this->whatsappTemplateId,
            'fills' => self::fillsOut($this->fills),
            'sms_body' => $this->smsBody,
            'no_app_body' => $this->noAppBody,
            'push_title' => $this->pushTitle,
            'push_body' => $this->pushBody,
        ];
    }

    /**
     * Whether it sends on a channel.
     */
    public function sends(MessageChannel $channel): bool
    {
        return in_array($channel, $this->channels, true);
    }

    /**
     * The message columns from a message MessageCheck passed, as a Campaign send and an Automation keep them: the
     * WhatsApp template's approved version pinned, each text as it is sent now, and what fills each blank.
     *
     * @return array<string, mixed>
     */
    public function columns(): array
    {
        $whatsapp = $this->sends(MessageChannel::Whatsapp)
            ? WhatsappTemplate::query()->active()->with('sendable')->findOrFail($this->whatsappTemplateId)
            : null;
        $brand = BroadcastText::brand();
        $sms = $this->sends(MessageChannel::Sms) && $this->smsBody !== null ? BroadcastText::compose($this->smsBody, $brand) : null;
        $noApp = $sms !== null && $this->voucherId !== null && $this->noAppBody !== null ? BroadcastText::compose($this->noAppBody, $brand) : null;
        $push = $this->sends(MessageChannel::Push);

        return [
            'channels' => $this->channels,
            'body' => $sms === null ? null : BroadcastText::body((string) $this->smsBody, $brand),
            'text' => $sms?->text,
            'encoding' => $sms?->encoding->value,
            'no_app_body' => $noApp === null ? null : BroadcastText::body((string) $this->noAppBody, $brand),
            'no_app_text' => $noApp?->text,
            'push_title' => $push ? $this->pushTitle : null,
            'push_body' => $push ? $this->pushBody : null,
            'whatsapp_template_id' => $whatsapp?->id,
            'whatsapp_template_version_id' => $whatsapp?->sendable?->id,
            'fills' => $this->fills === [] ? null : array_map(fn (Fill $fill): array => $fill->toArray(), $this->fills),
        ];
    }

    /**
     * The fills by blank as the builder keeps them: a JSON object even when there are none, as an empty PHP array
     * would reach the page as `[]`, where the blanks the builder fills in are lost when it posts the plan.
     *
     * @param  array<string, Fill>  $fills
     */
    public static function fillsOut(array $fills): stdClass
    {
        return (object) array_map(fn (Fill $fill): array => $fill->toArray(), $fills);
    }
}
