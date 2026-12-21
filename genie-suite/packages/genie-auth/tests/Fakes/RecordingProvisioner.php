<?php

namespace Genie\Auth\Tests\Fakes;

use Genie\Auth\Contracts\ProvisionsUsers;
use Genie\Auth\Identity;
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Auth\Authenticatable;

final class RecordingProvisioner implements ProvisionsUsers
{
    /** @var list<Identity> */
    public array $provisioned = [];

    public function provision(Identity $identity): Authenticatable
    {
        $this->provisioned[] = $identity;

        return new GenericUser(['id' => 42, 'name' => $identity->name, 'remember_token' => null]);
    }
}
