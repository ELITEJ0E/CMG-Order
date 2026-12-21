<?php

namespace App\Tenancy;

use LogicException;

/**
 * A Tenant-scoped model was queried or created with no current Tenant. Scoping fails closed: without a Tenant
 * there is no query to run, rather than one over every Tenant's rows.
 */
final class TenantNotSet extends LogicException
{
    public function __construct()
    {
        parent::__construct('No current Tenant. Tenant-scoped models need one: set it with CurrentTenant::run() outside a request.');
    }
}
