<?php

namespace App\Customer\Push;

use App\Messaging\PushText;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Str;

/**
 * Stands in for FCM and APNs until the Mobile App Backend's team provides the credentials (slice 9c): every phone is
 * accepted, unless its token was rejected on the Fake phone screen to try the SMS fallback (D11), and the push is
 * kept for that screen. Never configured in production.
 */
final readonly class FakePushGateway implements PushGateway
{
    private const string KEY = 'fake-push:messages';

    private const string REJECTED_KEY = 'fake-push:rejected';

    /** The Fake phone shows the latest pushes only. */
    private const int KEEP = 200;

    public function __construct(private Repository $cache) {}

    public function name(): string
    {
        return 'fake';
    }

    public function send(PushText $push, array $data, array $targets): array
    {
        $tenantId = app(CurrentTenant::class)->has() ? app(CurrentTenant::class)->id() : null;
        $rejected = $this->rejected();
        $outcomes = [];
        $received = [];

        foreach ($targets as $key => $target) {
            if (in_array($target->token, $rejected, true)) {
                $outcomes[$key] = PushOutcome::rejected('The Fake phone rejected this token.');

                continue;
            }

            $id = 'fake-'.Str::uuid();
            $outcomes[$key] = PushOutcome::accepted($id);
            $received[] = [
                'id' => $id,
                'tenantId' => $tenantId,
                'token' => $target->token,
                'provider' => $target->provider->value,
                'platform' => $target->platform->value,
                'title' => $push->title,
                'body' => $push->body,
                'data' => $data,
                'at' => now()->toIso8601String(),
            ];
        }

        $this->cache->forever(self::KEY, array_slice([...array_reverse($received), ...$this->all()], 0, self::KEEP));

        return $outcomes;
    }

    /**
     * The pushes sent, newest first.
     *
     * @return list<array{id: string, tenantId: int|null, token: string, provider: string, platform: string, title: string, body: string, data: array<string, string>, at: string}>
     */
    public function all(): array
    {
        return $this->cache->get(self::KEY, []);
    }

    /**
     * The tokens the Fake phone rejected.
     *
     * @return list<string>
     */
    public function rejected(): array
    {
        return $this->cache->get(self::REJECTED_KEY, []);
    }

    /**
     * Makes every later push to this token come back rejected, as when the app is uninstalled.
     */
    public function reject(string $token): void
    {
        $this->cache->forever(self::REJECTED_KEY, array_values(array_unique([...$this->rejected(), $token])));
    }
}
