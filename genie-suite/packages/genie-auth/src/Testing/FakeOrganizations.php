<?php

namespace Genie\Auth\Testing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use WeakMap;

/**
 * Keycloak's Admin API as TenantDirectory reads it, through Laravel's HTTP client: a service account token, then
 * Organizations by `tenant_id`, which Keycloak's search matches loosely (`tenant_id:3` finds Tenant 30 too). For tests.
 */
final class FakeOrganizations
{
    /**
     * The fake installed on each HTTP client: each test's app has its own.
     *
     * @var WeakMap<Factory, self>|null
     */
    private static ?WeakMap $installed = null;

    /**
     * @param  list<array<string, mixed>>  $organizations
     */
    private function __construct(private array $organizations) {}

    /**
     * Fake the token and Organizations endpoints. Called again in the same test, it replaces the Organizations
     * instead: Laravel's HTTP fake answers with the first stub that matches, so a second stub would never answer.
     *
     * @param  list<array<string, mixed>>  $organizations  from organization()
     */
    public static function install(array $organizations): self
    {
        $http = Http::getFacadeRoot();
        self::$installed ??= new WeakMap;

        if (isset(self::$installed[$http])) {
            self::$installed[$http]->replace($organizations);

            return self::$installed[$http];
        }

        $fake = self::$installed[$http] = new self($organizations);

        Http::fake([
            '*/protocol/openid-connect/token' => Http::response(['access_token' => 'admin-token', 'expires_in' => 300]),
            '*/organizations*' => fn (Request $request) => Http::response($fake->matching(Str::after((string) $request['q'], 'tenant_id:'))),
        ]);

        return $fake;
    }

    /**
     * @param  list<array<string, mixed>>  $organizations  from organization()
     */
    public function replace(array $organizations): void
    {
        $this->organizations = $organizations;
    }

    /**
     * From now on every request through Laravel's HTTP client fails to connect, Keycloak's included: Laravel runs
     * every stub, and this one throws. It also starts reads() again from 0.
     */
    public static function unreachable(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));
    }

    /**
     * A Tenant's Organization as the Admin API returns it with `briefRepresentation=false`.
     *
     * @param  list<string>  $entitlements
     * @return array<string, mixed>
     */
    public static function organization(int $tenantId, string $name, array $entitlements, bool $enabled = true): array
    {
        return [
            'id' => "org-{$tenantId}",
            'name' => Str::slug($name),
            'enabled' => $enabled,
            'attributes' => ['tenant_id' => [(string) $tenantId], 'tenant_name' => [$name], 'entitlements' => $entitlements],
        ];
    }

    /**
     * How many times Organizations were read: once per Tenant whose cached answer was missing or due.
     */
    public static function reads(): int
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/organizations'))->count();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function matching(string $tenantId): array
    {
        return array_values(array_filter(
            $this->organizations,
            fn (array $organization): bool => str_starts_with($organization['attributes']['tenant_id'][0], $tenantId),
        ));
    }
}
