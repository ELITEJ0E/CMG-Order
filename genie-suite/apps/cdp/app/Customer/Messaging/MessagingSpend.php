<?php

namespace App\Customer\Messaging;

use App\Customer\BusinessDay;
use App\Customer\Push\PushDelivery;
use App\Customer\Whatsapp\WhatsappDelivery;
use App\Messaging\MessageChannel;
use Carbon\CarbonImmutable;

/**
 * What the current Tenant's messages cost this month, by channel (Message Credits, K4; HITL 3 of the Campaign plan: no
 * prepaid balance yet, so the tab shows the spend). Counted as each Delivery is billed: an SMS when a gateway takes it
 * (its parts × the rate), a WhatsApp once Meta delivers it (the rate), a push never. Tests are billed too, so they
 * count. The month is Malaysia's; the pace is the month's spend so far, spread over the whole month.
 */
final readonly class MessagingSpend
{
    /**
     * @return array{from: string, until: string, channels: list<array{channel: string, messages: int, parts: int|null, sen: float, pace: float}>}
     */
    public function thisMonth(?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(BusinessDay::TIMEZONE);
        $from = $now->startOfMonth();
        $until = $now->endOfMonth();
        // The share of the month gone, from its first moment to now: the pace spreads the spend over the rest.
        $gone = max($from->diffInSeconds($now), 1) / $from->diffInSeconds($until);

        $sms = SmsDelivery::query()->whereNotNull('sent_at')->whereBetween('sent_at', [$from, $now])
            ->selectRaw('count(*) as messages, coalesce(sum(parts), 0) as parts, coalesce(sum(parts * rate), 0) as sen')->first();
        $whatsapp = WhatsappDelivery::query()->whereNotNull('delivered_at')->whereBetween('delivered_at', [$from, $now])
            ->selectRaw('count(*) as messages, coalesce(sum(rate), 0) as sen')->first();
        $push = PushDelivery::query()->whereNotNull('sent_at')->whereBetween('sent_at', [$from, $now])->count();

        $row = fn (MessageChannel $channel, int $messages, ?int $parts, float $sen): array => [
            'channel' => $channel->value, 'messages' => $messages, 'parts' => $parts, 'sen' => $sen, 'pace' => round($sen / $gone, 2),
        ];

        return [
            'from' => $from->toDateString(),
            'until' => $until->toDateString(),
            'channels' => [
                $row(MessageChannel::Whatsapp, (int) $whatsapp?->getAttribute('messages'), null, (float) $whatsapp?->getAttribute('sen')),
                $row(MessageChannel::Sms, (int) $sms?->getAttribute('messages'), (int) $sms?->getAttribute('parts'), (float) $sms?->getAttribute('sen')),
                $row(MessageChannel::Push, $push, null, 0.0),
            ],
        ];
    }
}
