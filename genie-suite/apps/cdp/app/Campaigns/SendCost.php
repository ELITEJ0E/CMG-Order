<?php

namespace App\Campaigns;

use App\Broadcasting\Broadcast;
use App\Customer\Messaging\SmsDeliveries;
use App\Messaging\MessageChannel;
use App\Messaging\Whatsapp\WhatsappGateway;
use Illuminate\Contracts\Container\Container;
use LogicException;

/**
 * What a send costs at most, in sen, before it goes out (K2e): each Member gets one message (ADR-046), so the most is
 * the Members times the dearest of its channels. An SMS costs its parts at the rate of the gateway tried first, the
 * longer text where Members without the app get their own; a WhatsApp the gateway's rate (paid once delivered); a
 * push nothing. A channel with no gateway counts nothing: the send cannot go out on it.
 */
final readonly class SendCost
{
    public function __construct(private SmsDeliveries $sms, private Container $container) {}

    public function atMost(Broadcast $broadcast, int $members): int
    {
        return (int) ceil($members * $this->perMember($broadcast));
    }

    /**
     * The dearest of the send's channels, in sen.
     */
    public function perMember(Broadcast $broadcast): float
    {
        $dearest = 0.0;

        foreach ($broadcast->channels ?? [] as $channel) {
            $dearest = max($dearest, match ($channel) {
                MessageChannel::Sms => $this->sms($broadcast),
                MessageChannel::Whatsapp => $this->whatsapp(),
                MessageChannel::Push => 0.0,
            });
        }

        return $dearest;
    }

    private function whatsapp(): float
    {
        try {
            return (float) $this->container->make(WhatsappGateway::class)->ratePerMessage();
        } catch (LogicException) {
            return 0.0;
        }
    }

    private function sms(Broadcast $broadcast): float
    {
        $rate = $this->sms->ratePerPart();
        $parts = max($broadcast->sms()?->parts() ?? 0, $broadcast->noAppSms()?->parts() ?? 0);

        return $rate === null ? 0.0 : $parts * $rate;
    }
}
