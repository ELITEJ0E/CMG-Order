<?php

namespace App\Customer\Messaging;

use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Str;

/**
 * Stands in for a real gateway until Genie has an account (slice 9, D14): every number is accepted, and the message
 * is kept for the dev-only Fake phone screen, with the replies typed there. Never configured in production.
 */
final readonly class FakeSmsGateway implements SmsGateway
{
    private const string KEY = 'fake-sms:messages';

    /** The Fake phone shows the latest messages only. */
    private const int KEEP = 200;

    public function __construct(private Repository $cache, private string $rate = '0') {}

    public function name(): string
    {
        return 'fake';
    }

    public function ratePerPart(): string
    {
        return $this->rate;
    }

    public function send(array $messages): array
    {
        $tenantId = app(CurrentTenant::class)->has() ? app(CurrentTenant::class)->id() : null;
        $outcomes = [];
        $received = [];

        foreach ($messages as $key => $message) {
            $id = 'fake-'.Str::uuid();
            $outcomes[$key] = SmsOutcome::accepted($id);
            $received[] = ['id' => $id, 'tenantId' => $tenantId, 'phone' => $message->phone, 'text' => $message->text->text, 'at' => now()->toIso8601String()];
        }

        $this->keep($received);

        return $outcomes;
    }

    /**
     * The messages sent, newest first.
     *
     * @return list<array{id: string, tenantId: int|null, phone: string, text: string, at: string}>
     */
    public function all(): array
    {
        return $this->cache->get(self::KEY, []);
    }

    /**
     * @param  list<array<string, mixed>>  $messages  newest first
     */
    private function keep(array $messages): void
    {
        $this->cache->forever(self::KEY, array_slice([...$messages, ...$this->all()], 0, self::KEEP));
    }
}
