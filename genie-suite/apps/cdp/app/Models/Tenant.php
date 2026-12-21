<?php

namespace App\Models;

use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A Genie customer, as its Keycloak Organization describes it (ADR-047). The CDP keeps a copy: the ID is the
 * Organization's `tenant_id`, and the name, its `tenant_name`, is refreshed at each sign-in.
 *
 * @property int $id
 * @property string $name
 */
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    use InCdpDatabase;

    public $incrementing = false;

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
