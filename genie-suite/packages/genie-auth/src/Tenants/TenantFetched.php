<?php

namespace Genie\Auth\Tenants;

/**
 * TenantDirectory has just read a Tenant that exists from Keycloak: fired on each fresh read, never for an answer
 * from its cache, so at most once per Tenant every 5 minutes. An app listens to keep its own copy of the Tenant
 * current (the CDP upserts its `tenants` row). It runs inline, so a listener that fails fails the lookup.
 */
final readonly class TenantFetched
{
    public function __construct(public DirectoryTenant $tenant) {}
}
