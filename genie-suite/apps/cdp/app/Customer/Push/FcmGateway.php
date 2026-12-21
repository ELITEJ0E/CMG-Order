<?php

namespace App\Customer\Push;

use App\Messaging\PushText;
use Firebase\JWT\JWT;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use LogicException;
use Throwable;

/**
 * Firebase Cloud Messaging's HTTP v1 API (slice 9c, D1, D21): Android phones, and iPhones whose app uses Firebase's
 * SDK, which FCM hands on to APNs. One request per phone, sent together. The access token comes from the service
 * account the Mobile App Backend's team provides (D6), through Google's OAuth token endpoint, and is cached until
 * shortly before it expires.
 *
 * Built from Firebase's documentation only: there is no project yet (slice 9c, *Not in this slice*).
 */
final readonly class FcmGateway implements PushGateway
{
    public const string SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /** A push a phone could not get within a day is no longer worth showing. */
    public const int TIME_TO_LIVE_SECONDS = 86400;

    private const string TOKEN_CACHE_KEY = 'push:fcm:access-token';

    /**
     * @param  array{client_email?: string, private_key?: string, token_uri?: string}  $serviceAccount
     */
    public function __construct(
        private Factory $http,
        private Repository $cache,
        private string $projectId,
        private array $serviceAccount,
    ) {}

    public function name(): string
    {
        return 'fcm';
    }

    public function send(PushText $push, array $data, array $targets): array
    {
        if ($targets === []) {
            return [];
        }

        try {
            $accessToken = $this->accessToken();
        } catch (Throwable $exception) {
            return array_map(fn (): PushOutcome => PushOutcome::unavailable("FCM sign-in failed: {$exception->getMessage()}"), $targets);
        }

        $url = "https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send";
        $keys = array_keys($targets);
        $responses = $this->http->pool(fn (Pool $pool): array => array_map(
            fn (string $key): mixed => $pool->as($key)->withToken($accessToken)->timeout(10)->acceptJson()
                ->post($url, ['message' => $this->message($push, $data, $targets[$key])]),
            $keys,
        ));
        $outcomes = [];

        foreach ($keys as $key) {
            $outcomes[$key] = $this->outcome($responses[$key] ?? null);
        }

        return $outcomes;
    }

    /**
     * @param  array<string, string>  $data
     * @return array<string, mixed>
     */
    private function message(PushText $push, array $data, PushTarget $target): array
    {
        return [
            'token' => $target->token,
            'notification' => ['title' => $push->title, 'body' => $push->body],
            'data' => (object) $data,
            ...($target->platform === DevicePlatform::Android
                ? ['android' => ['priority' => 'high', 'ttl' => self::TIME_TO_LIVE_SECONDS.'s']]
                : ['apns' => [
                    'headers' => [
                        'apns-priority' => '10',
                        'apns-push-type' => 'alert',
                        'apns-expiration' => (string) (now()->getTimestamp() + self::TIME_TO_LIVE_SECONDS),
                    ],
                    'payload' => ['aps' => ['sound' => 'default']],
                ]]),
        ];
    }

    private function outcome(mixed $response): PushOutcome
    {
        if (! $response instanceof Response) {
            $reason = $response instanceof Throwable ? $response->getMessage() : 'no response';

            return PushOutcome::unavailable("FCM is unreachable: {$reason}");
        }

        if ($response->successful()) {
            return PushOutcome::accepted((string) ($response->json('name') ?? ''));
        }

        $status = (string) $response->json('error.status', '');
        $message = (string) $response->json('error.message', '');
        $errorCode = (string) (collect($response->json('error.details', []))->firstWhere('errorCode')['errorCode'] ?? $status);
        $failure = mb_substr("FCM {$response->status()} {$errorCode}: {$message}", 0, 200);

        if ($response->status() === 401) {
            // Our access token, or the APNs key in the Firebase project: nothing about this phone.
            $this->cache->forget(self::TOKEN_CACHE_KEY);

            return PushOutcome::unavailable($failure);
        }

        return match (true) {
            in_array($errorCode, ['UNREGISTERED', 'SENDER_ID_MISMATCH'], true) => PushOutcome::rejected($failure),
            $errorCode === 'INVALID_ARGUMENT' && str_contains(strtolower($message), 'registration token') => PushOutcome::rejected($failure),
            $response->status() === 429 || $response->serverError() => PushOutcome::unavailable($failure),
            default => PushOutcome::refused($failure),
        };
    }

    /**
     * @throws ConnectionException
     */
    private function accessToken(): string
    {
        $cached = $this->cache->get(self::TOKEN_CACHE_KEY);

        if (is_string($cached)) {
            return $cached;
        }

        $email = $this->serviceAccount['client_email'] ?? throw new LogicException('The FCM service account has no client_email.');
        $key = $this->serviceAccount['private_key'] ?? throw new LogicException('The FCM service account has no private_key.');
        $tokenUri = $this->serviceAccount['token_uri'] ?? 'https://oauth2.googleapis.com/token';
        $now = now()->getTimestamp();
        $assertion = JWT::encode(['iss' => $email, 'scope' => self::SCOPE, 'aud' => $tokenUri, 'iat' => $now, 'exp' => $now + 3600], $key, 'RS256');

        $response = $this->http->asForm()->timeout(10)->post($tokenUri, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $assertion,
        ])->throw();
        $token = (string) $response->json('access_token');
        $this->cache->put(self::TOKEN_CACHE_KEY, $token, max(60, (int) $response->json('expires_in', 3600) - 300));

        return $token;
    }
}
