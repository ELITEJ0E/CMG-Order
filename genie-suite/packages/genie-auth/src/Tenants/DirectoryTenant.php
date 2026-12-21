<?php

namespace Genie\Auth\Tenants;

use Genie\Auth\Access\Entitlement;

/**
 * A Tenant as its Keycloak Organization describes it: the Tenant's name, whether it is active, and its entitlements
 * (ADR-021, ADR-047).
 */
final readonly class DirectoryTenant
{
    /**
     * @param  list<string>  $entitlements
     */
    public function __construct(
        public int $id,
        public string $name,
        public bool $enabled,
        public array $entitlements,
    ) {}

    /**
     * An active Tenant with the entitlement: the CDP's APIs serve a Tenant with `cdp`, the mobile app's calls and its
     * Vouchers and Rewards need `mobile_app` (R9), and the POS serves a Tenant with `pos`. A disabled Tenant is
     * entitled to nothing.
     */
    public function isEntitledTo(Entitlement $entitlement): bool
    {
        return $this->enabled && in_array($entitlement->value, $this->entitlements, true);
    }

    /**
     * @param  array<string, mixed>  $organization  an Organization representation, with its attributes
     */
    public static function fromOrganization(int $id, array $organization): self
    {
        $attributes = is_array($organization['attributes'] ?? null) ? $organization['attributes'] : [];
        $name = $attributes['tenant_name'][0] ?? $organization['name'] ?? null;

        return new self(
            id: $id,
            name: is_string($name) && $name !== '' ? $name : "Tenant {$id}",
            enabled: ($organization['enabled'] ?? false) === true,
            entitlements: array_values(array_filter((array) ($attributes['entitlements'] ?? []), is_string(...))),
        );
    }

    /**
     * @return array{id: int, name: string, enabled: bool, entitlements: list<string>}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'enabled' => $this->enabled, 'entitlements' => $this->entitlements];
    }

    /**
     * @param  array{id: int, name: string, enabled: bool, entitlements: list<string>}  $row
     */
    public static function fromArray(array $row): self
    {
        return new self($row['id'], $row['name'], $row['enabled'], $row['entitlements']);
    }
}
