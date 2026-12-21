<?php

namespace App\Customer\Push;

use App\Messaging\PushText;
use Firebase\JWT\JWT;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Apple's push service, APNs, for iPhones whose app registered a raw APNs token (slice 9c, D21): HTTP/2, to Apple's
 * production or sandbox servers as the phone's environment says, signed with the `.p8` key the Mobile App Backend's
 * team provides (D6). The signing JWT is reused for 50 minutes, as Apple asks (no more often than every 20, no longer
 * than an hour).
 *
 * Built from Apple's documentation only: there is no key yet (slice 9c, *Not in this slice*).
 */
final readonly class ApnsGateway implements PushGateway
{
    public const array HOSTS = [
        'production' => 'https://api.push.apple.com',
        'sandbox' => 'https://api.sandbox.push.apple.com',
    ];

    /** A push a phone could not get within a day is no longer worth showing. */
    public const int TIME_TO_LIVE_SECONDS = 86400;

    private const string JWT_CACHE_KEY = 'push:apns:jwt';

    /** The token is no longer valid for this app: the phone is set inactive. */
    private const array REJECTED = ['BadDeviceToken', 'DeviceTokenNotForTopic', 'Unregistered', 'ExpiredToken'];

    public function __construct(
        private Factory $http,
        private Repository $cache,
        private string $keyId,
        private string $teamId,
        private string $privateKey,
        private string $bundleId,
    ) {}

    public function name(): string
    {
        return 'apns';
    }

    public function send(PushText $push, array $data, array $targets): array
    {
        if ($targets === []) {
            return [];
        }

        try {
            $jwt = $this->jwt();
        } catch (Throwable $exception) {
            return array_map(fn (): PushOutcome => PushOutcome::unavailable("APNs signing failed: {$exception->getMessage()}"), $targets);
        }

        $payload = ['aps' => ['alert' => ['title' => $push->title, 'body' => $push->body], 'sound' => 'default'], ...$data];
        $keys = array_keys($targets);
        $responses = $this->http->pool(fn (Pool $pool): array => array_map(
            function (string $key) use ($pool, $targets, $jwt, $payload): mixed {
                $target = $targets[$key];
                $host = self::HOSTS[($target->environment ?? ApnsEnvironment::Production)->value];

                return $pool->as($key)->withOptions(['version' => 2.0])->timeout(10)
                    ->withHeaders([
                        'authorization' => "bearer {$jwt}",
                        'apns-topic' => $this->bundleId,
                        'apns-push-type' => 'alert',
                        'apns-priority' => '10',
                        'apns-expiration' => (string) (now()->getTimestamp() + self::TIME_TO_LIVE_SECONDS),
                    ])
                    ->post("{$host}/3/device/{$target->token}", $payload);
            },
            $keys,
        ));
        $outcomes = [];

        foreach ($keys as $key) {
            $outcomes[$key] = $this->outcome($responses[$key] ?? null);
        }

        return $outcomes;
    }

    private function outcome(mixed $response): PushOutcome
    {
        if (! $response instanceof Response) {
            $reason = $response instanceof Throwable ? $response->getMessage() : 'no response';

            return PushOutcome::unavailable("APNs is unreachable: {$reason}");
        }

        if ($response->successful()) {
            return PushOutcome::accepted((string) $response->header('apns-id'));
        }

        $reason = (string) $response->json('reason', '');
        $failure = mb_substr("APNs {$response->status()} {$reason}", 0, 200);

        if ($response->status() === 403) {
            // Our signing key or its JWT: nothing about this phone.
            $this->cache->forget(self::JWT_CACHE_KEY);

            return PushOutcome::unavailable($failure);
        }

        return match (true) {
            $response->status() === 410 || in_array($reason, self::REJECTED, true) => PushOutcome::rejected($failure),
            $response->serverError() => PushOutcome::unavailable($failure),
            // TooManyRequests is about this one phone: Apple limits pushes to a device.
            default => PushOutcome::refused($failure),
        };
    }

    private function jwt(): string
    {
        return $this->cache->remember(self::JWT_CACHE_KEY, 50 * 60, fn (): string => JWT::encode(
            ['iss' => $this->teamId, 'iat' => now()->getTimestamp()],
            $this->privateKey,
            'ES256',
            $this->keyId,
        ));
    }
}
