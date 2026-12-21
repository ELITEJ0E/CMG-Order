<?php

namespace App\Customer\Push;

use App\Messaging\PushText;

/**
 * Genie's push providers (slice 9c, D21): each phone goes to its own provider's gateway, by its token. One provider
 * not answering leaves the other's phones to go out (D12).
 */
final readonly class PushGateways
{
    /** The most Members one job sends to: each may have several phones. */
    public const int BATCH = 100;

    /**
     * @param  array<string, PushGateway>  $gateways  by DeviceProvider value
     */
    public function __construct(private array $gateways) {}

    /**
     * @param  array<string, string>  $data
     * @param  array<string, PushTarget>  $targets  by the caller's key
     * @return array<string, PushOutcome> by the same keys
     */
    public function send(PushText $push, array $data, array $targets): array
    {
        $outcomes = [];

        foreach (collect($targets)->groupBy(fn (PushTarget $target): string => $target->provider->value, preserveKeys: true) as $provider => $byProvider) {
            $gateway = $this->gateways[$provider] ?? null;

            if ($gateway === null) {
                foreach ($byProvider->keys() as $key) {
                    $outcomes[$key] = PushOutcome::unavailable("No push gateway is set up for {$provider}.");
                }

                continue;
            }

            $sent = $gateway->send($push, $data, $byProvider->all());

            foreach ($byProvider->keys() as $key) {
                $outcomes[$key] = $sent[$key] ?? PushOutcome::refused("{$gateway->name()} returned nothing for this phone.");
            }
        }

        return $outcomes;
    }

    /**
     * The gateway each provider's phones go to, by provider.
     *
     * @return array<string, string>
     */
    public function names(): array
    {
        return array_map(fn (PushGateway $gateway): string => $gateway->name(), $this->gateways);
    }
}
