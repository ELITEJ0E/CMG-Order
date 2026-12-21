<?php

namespace Genie\Auth\Tenants;

use RuntimeException;

/**
 * Keycloak could not say whether a Tenant exists or what it is entitled to, and there was no recent answer to fall
 * back on. An API answers 503; a job is tried again.
 */
final class TenantDirectoryUnavailable extends RuntimeException {}
