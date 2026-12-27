<?php

namespace App\Tenancy;

use LogicException;

/**
 * Thrown when tenant-owned data is touched without a current tenant, so a missing scope fails loudly instead of leaking rows.
 */
class MissingTenantException extends LogicException
{
    public function __construct()
    {
        parent::__construct('No current tenant is set for a tenant-owned query.');
    }
}
