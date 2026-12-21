<?php

namespace Tests\Support;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * The CDP's POS API (apps/cdp's genie-pos-cdp contract) faked over Http::fake, and its Keycloak token: by default
 * d03's member is found, a sign-up is new (201), the programme is Hungry House's, and every event is accepted. Its
 * canned answers are checked against the CDP's openapi.json (CdpContractTest), so they cannot drift from it.
 */
final class FakeCdp
{
    public const URL = 'http://cdp.test/api/v1';

    /** Not under `*\/protocol/openid-connect/token`, FakeOrganizations' token: the CDP's is counted on its own. */
    public const TOKEN_URL = 'http://keycloak.test/cdp-token';

    public const MEMBER_ID = '0193a6f2-3c4d-7e8f-9a0b-1c2d3e4f5a6b';

    /** @var array{0: int, 1: array<string, mixed>, 2: array<string, string>} */
    private array $lookup;

    private int $signUpStatus = 201;

    /** @var list<string> */
    private array $eventResults = [];

    /** @var array{0: int, 1: string, 2: array<string, string>}|null */
    private ?array $refusal = null;

    private bool $unreachable = false;

    /** @var list<array{0: int, 1: array<string, mixed>, 2: array<string, string>}> */
    private array $queued = [];

    private int $tokens = 0;

    /** @var array<string, mixed> */
    private array $programme;

    public static function install(): self
    {
        config(['cdp.url' => self::URL, 'cdp.token_url' => self::TOKEN_URL]);

        $fake = new self;
        $fake->lookup = [200, self::member(), []];
        $fake->programme = self::programme();

        Http::fake(fn (Request $request) => $fake->answer($request));

        return $fake;
    }

    /**
     * d03's member, Farah, Gold with 2,480 points.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function member(array $overrides = []): array
    {
        return [
            'member_id' => self::MEMBER_ID,
            'first_name' => 'Farah',
            'tier' => ['code' => 'GOLD', 'name' => 'Gold', 'multiplier_bp' => 12500, 'perk' => 'Free upsize'],
            'points_balance' => 2480,
            'points_held' => 0,
            'points_available' => 2480,
            'points_expiring' => ['points' => 120, 'on' => '2027-03-31'],
            'points_name' => ['one' => 'point', 'many' => 'points'],
            'next_tier' => ['code' => 'PLATINUM', 'name' => 'Platinum', 'points_to_go' => 2520],
            ...$overrides,
        ];
    }

    /** @return array<string, mixed> */
    public static function programme(int $version = 3): array
    {
        return [
            'status' => 'active',
            'version' => $version,
            'earn' => ['points_per_ringgit' => 1, 'channels' => ['pos', 'mini_program']],
            'tiers' => [
                ['code' => 'SILVER', 'name' => 'Silver', 'rank' => 1, 'multiplier_bp' => 10000, 'qualifying_points_from' => 0, 'perk' => null],
                ['code' => 'GOLD', 'name' => 'Gold', 'rank' => 2, 'multiplier_bp' => 12500, 'qualifying_points_from' => 1000, 'perk' => 'Free upsize'],
                ['code' => 'PLATINUM', 'name' => 'Platinum', 'rank' => 3, 'multiplier_bp' => 15000, 'qualifying_points_from' => 5000, 'perk' => 'A free drink a month'],
            ],
            'tier_counting' => ['period' => 'rolling_12', 'review' => 'monthly', 'move_down' => 'one_tier'],
            'points_name' => ['one' => 'point', 'many' => 'points'],
            'expiry' => ['months' => 12],
        ];
    }

    /**
     * The CDP's problem body (its Problem schema).
     *
     * @param  array<string, list<string>>  $errors
     * @return array<string, mixed>
     */
    public static function problem(int $status, string $code, array $errors = []): array
    {
        return array_filter([
            'type' => 'about:blank',
            'title' => match ($status) {
                400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found', 409 => 'Conflict',
                422 => 'Unprocessable Content', 429 => 'Too Many Requests', 503 => 'Service Unavailable', default => 'Internal Server Error',
            },
            'status' => $status,
            'detail' => "The CDP answered {$code}.",
            'code' => $code,
            'request_id' => (string) Str::uuid(),
            'errors' => $errors === [] ? null : $errors,
        ], fn (mixed $value) => $value !== null);
    }

    /** No member has the number. */
    public function notFound(): self
    {
        $this->lookup = [404, self::problem(404, 'member_not_found'), []];

        return $this;
    }

    /** The number is not a Malaysian mobile. */
    public function invalidPhone(): self
    {
        $this->lookup = [422, self::problem(422, 'invalid_phone', ['phone' => ['The phone must be a Malaysian mobile number.']]), []];

        return $this;
    }

    /** A sign-up finds the member who has the number already. */
    public function existing(): self
    {
        $this->signUpStatus = 200;

        return $this;
    }

    /** Every call fails to connect. */
    public function unreachable(bool $unreachable = true): self
    {
        $this->unreachable = $unreachable;

        return $this;
    }

    /**
     * Every call answers the problem, until reachable().
     *
     * @param  array<string, string>  $headers
     */
    public function refuse(int $status, string $code, array $headers = []): self
    {
        $this->refusal = [$status, $code, $headers];

        return $this;
    }

    /** Answers again as by default. */
    public function reachable(): self
    {
        $this->refusal = null;
        $this->unreachable = false;

        return $this;
    }

    /**
     * The next CDP call answers this, before any other answer.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    public function then(int $status, array $body = [], array $headers = []): self
    {
        $this->queued[] = [$status, $body, $headers];

        return $this;
    }

    /**
     * The events' results by index, as `accepted`, `duplicate` or `rejected`; any beyond them is accepted.
     *
     * @param  list<string>  $statuses
     */
    public function results(array $statuses): self
    {
        $this->eventResults = $statuses;

        return $this;
    }

    /** The programme changes at the CDP: a new version and ETag. */
    public function programmeChanged(int $version): self
    {
        $this->programme = self::programme($version);

        return $this;
    }

    public function tokens(): int
    {
        return $this->tokens;
    }

    /** @return list<Request> */
    public function calls(string $route = ''): array
    {
        return Http::recorded(fn (Request $request) => str_starts_with($request->url(), self::URL.'/'.$route))
            ->map(fn (array $pair) => $pair[0])
            ->values()
            ->all();
    }

    /**
     * Every event sent, in order.
     *
     * @return list<array<string, mixed>>
     */
    public function events(): array
    {
        return array_merge([], ...array_map(fn (Request $request) => $request->data()['events'], $this->calls('events')));
    }

    private function answer(Request $request): ?PromiseInterface
    {
        if ($request->url() === self::TOKEN_URL) {
            $this->tokens++;

            return Http::response(['access_token' => "cdp-token-{$this->tokens}", 'expires_in' => 300, 'token_type' => 'Bearer']);
        }

        if (! str_starts_with($request->url(), self::URL.'/')) {
            return null;
        }

        if ($this->unreachable) {
            throw new ConnectionException('cURL error 7: Failed to connect to cdp.test');
        }

        if ($this->queued !== []) {
            [$status, $body, $headers] = array_shift($this->queued);

            return Http::response($body === [] && $status >= 400 ? self::problem($status, 'queued') : $body, $status, $headers);
        }

        if ($this->refusal !== null) {
            [$status, $code, $headers] = $this->refusal;

            return Http::response(self::problem($status, $code), $status, $headers);
        }

        $path = Str::after(parse_url($request->url(), PHP_URL_PATH) ?: '', '/api/v1/');

        return match ($path) {
            'members/lookup' => Http::response($this->lookup[1], $this->lookup[0], $this->lookup[2]),
            'members' => Http::response(self::member(['first_name' => $request->data()['first_name'] ?? null]), $this->signUpStatus),
            'loyalty/programme' => $request->header('If-None-Match') === [$this->etag()]
                ? Http::response('', 304, ['ETag' => $this->etag()])
                : Http::response($this->programme, 200, ['ETag' => $this->etag()]),
            'events' => Http::response(['results' => array_map(fn (int $index, array $event) => array_filter([
                'index' => $index,
                'event_id' => $event['event_id'],
                'status' => $this->eventResults[$index] ?? 'accepted',
                'code' => ($this->eventResults[$index] ?? null) === 'rejected' ? 'schema_invalid' : null,
                'errors' => ($this->eventResults[$index] ?? null) === 'rejected' ? ['data.lines' => ['The lines are wrong.']] : null,
            ], fn (mixed $value) => $value !== null), array_keys($request->data()['events']), $request->data()['events'])], 202),
            default => Http::response(self::problem(404, 'not_found'), 404),
        };
    }

    private function etag(): string
    {
        return '"programme-'.$this->programme['version'].'"';
    }
}
