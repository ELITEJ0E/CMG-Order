<?php

namespace Genie\Auth\Contracts;

use Genie\Auth\Identity;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Each app maps a signed-in Identity to its own user record, creating it on first sign-in.
 */
interface ProvisionsUsers
{
    public function provision(Identity $identity): Authenticatable;
}
