<?php

namespace App\Customer\Messaging;

use App\Messaging\GatewayUnavailable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * Genie's gateways in order of preference, with failover (slice 9, D2 and D11): a request goes to the first that
 * takes it. A gateway that failed three times in a row is skipped for five minutes, so a dead one does not slow
 * every send down. Failover happens only when a gateway took nothing: once one accepts a number, that number is
 * never sent again elsewhere.
 */
final readonly class SmsGateways
{
    /** The most messages in one request: iSMS's limit, so a request is all or nothing on any gateway. */
    public const int BATCH = 50;

    private const int FAILURES_TO_OPEN = 3;

    private const int OPEN_SECONDS = 300;

    /**
     * @param  list<SmsGateway>  $gateways
     */
    public function __construct(private array $gateways, private Repository $cache) {}

    /**
     * @param  array<string, OutgoingSms>  $messages  by the caller's key
     *
     * @throws NoGatewayAvailable when every gateway failed or is skipped
     */
    public function send(array $messages): SmsSent
    {
        if (count($messages) > self::BATCH) {
            throw new LogicException('Send at most '.self::BATCH.' numbers at a time, so failover never resends an accepted one.');
        }

        foreach ($this->gateways as $gateway) {
            if ($this->isOpen($gateway)) {
                continue;
            }

            try {
                $outcomes = $gateway->send($messages);
            } catch (GatewayUnavailable $exception) {
                $this->recordFailure($gateway);
                Log::warning("SMS gateway {$gateway->name()} failed; trying the next one.", ['error' => $exception->getMessage()]);

                continue;
            }

            $this->cache->forget($this->failuresKey($gateway));

            return new SmsSent($gateway->name(), $gateway->ratePerPart(), $outcomes);
        }

        throw new NoGatewayAvailable('No SMS gateway took the request.');
    }

    /**
     * The first gateway's rate per part, in sen: what an SMS costs when nothing fails over (slice 10b, D8).
     */
    public function ratePerPart(): ?string
    {
        return ($this->gateways[0] ?? null)?->ratePerPart();
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_map(fn (SmsGateway $gateway): string => $gateway->name(), $this->gateways);
    }

    private function isOpen(SmsGateway $gateway): bool
    {
        return $this->cache->has($this->openKey($gateway));
    }

    private function recordFailure(SmsGateway $gateway): void
    {
        $failures = (int) $this->cache->increment($this->failuresKey($gateway));

        if ($failures >= self::FAILURES_TO_OPEN) {
            $this->cache->put($this->openKey($gateway), true, self::OPEN_SECONDS);
            $this->cache->forget($this->failuresKey($gateway));
        }
    }

    private function failuresKey(SmsGateway $gateway): string
    {
        return "sms-gateway:{$gateway->name()}:failures";
    }

    private function openKey(SmsGateway $gateway): string
    {
        return "sms-gateway:{$gateway->name()}:open";
    }
}
