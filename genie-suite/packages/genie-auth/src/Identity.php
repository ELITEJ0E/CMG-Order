<?php

namespace Genie\Auth;

use Genie\Auth\Access\Entitlement;
use Genie\Auth\Access\Permission;
use Genie\Auth\Access\Product;
use Genie\Auth\Access\Role;
use Genie\Auth\Exceptions\InvalidIdentity;
use Genie\Auth\Http\SsoController;
use Illuminate\Http\Request;

/**
 * A signed-in staff user as Genie's Keycloak describes them.
 * One user belongs to exactly one Tenant (ADR-021).
 */
final readonly class Identity
{
    /**
     * @param  list<string>  $entitlements
     * @param  list<string>  $roles
     */
    public function __construct(
        public string $subject,
        public string $email,
        public bool $emailVerified,
        public string $name,
        public int $tenantId,
        public string $tenantName,
        public array $entitlements,
        public array $roles,
    ) {}

    /**
     * Build from userinfo merged over the access token's claims.
     *
     * The Tenant comes from the `genie_organization` claim: one entry per Keycloak Organization,
     * keyed by alias, carrying the `tenant_id`, `tenant_name` and `entitlements` attributes.
     *
     * @param  array<string, mixed>  $claims
     */
    public static function fromClaims(array $claims, string $clientId): self
    {
        $subject = self::string($claims, 'sub');
        $email = self::string($claims, 'email');
        $organizations = $claims['genie_organization'] ?? null;

        if (! is_array($organizations) || count($organizations) !== 1) {
            throw new InvalidIdentity('The user must belong to exactly one Tenant organization.');
        }

        $organization = array_values($organizations)[0];

        if (! is_array($organization)) {
            throw new InvalidIdentity('The Tenant organization claim is malformed.');
        }

        $tenantId = filter_var(self::first($organization, 'tenant_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($tenantId === false) {
            throw new InvalidIdentity('The Tenant organization has no valid tenant_id attribute.');
        }

        $roles = $claims['resource_access'][$clientId]['roles'] ?? [];

        return new self(
            subject: $subject,
            email: mb_strtolower($email),
            emailVerified: ($claims['email_verified'] ?? false) === true,
            name: is_string($claims['name'] ?? null) && $claims['name'] !== '' ? $claims['name'] : $email,
            tenantId: $tenantId,
            tenantName: (string) (self::first($organization, 'tenant_name') ?? ''),
            entitlements: self::strings($organization['entitlements'] ?? []),
            roles: self::strings($roles),
        );
    }

    /**
     * The identity stored at sign-in, or null when the session was not started through SSO.
     */
    public static function current(Request $request): ?self
    {
        $data = $request->hasSession() ? $request->session()->get(SsoController::SESSION_IDENTITY) : null;

        return is_array($data) ? self::fromArray($data) : null;
    }

    public function isEntitledTo(string|Entitlement $entitlement): bool
    {
        return in_array($entitlement instanceof Entitlement ? $entitlement->value : $entitlement, $this->entitlements, true);
    }

    /**
     * The catalogue roles this user holds in this app. The token carries only this app's client roles.
     *
     * @return list<Role>
     */
    public function catalogueRoles(): array
    {
        return Role::fromClientRoles(Product::current(), $this->roles);
    }

    public function can(Permission $permission): bool
    {
        foreach ($this->catalogueRoles() as $role) {
            if ($role->grants($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(...$data);
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private static function string(array $claims, string $key): string
    {
        $value = $claims[$key] ?? null;

        if (! is_string($value) || $value === '') {
            throw new InvalidIdentity("The {$key} claim is missing.");
        }

        return $value;
    }

    /**
     * Keycloak sends Organization attributes as lists.
     *
     * @param  array<string, mixed>  $organization
     */
    private static function first(array $organization, string $key): mixed
    {
        $value = $organization[$key] ?? null;

        return is_array($value) ? ($value[0] ?? null) : $value;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter($values, 'is_string')) : [];
    }
}
