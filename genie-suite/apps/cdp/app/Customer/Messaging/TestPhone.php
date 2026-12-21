<?php

namespace App\Customer\Messaging;

use App\Customer\CustomerModel;
use App\Customer\Members\MalaysianPhone;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A phone staff list for tests (CDP prototype v1.1, K2e; was a test account, slice 9c, D16): typically their own. It
 * need not be a Member's: a push test reaches it only through the Member with the app who has it, found as it is sent.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $phone normalised (60123456789)
 * @property string|null $name
 * @property bool $preselected ticked in Send Test to begin with
 * @property int $added_by
 * @property Carbon $created_at
 * @property Carbon|null $deleted_at removed: kept so Undo puts the same phone back (CP-46)
 */
class TestPhone extends CustomerModel
{
    use BelongsToTenant;
    use SoftDeletes;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['preselected' => 'boolean'];
    }

    /**
     * How staff see it: its name, else its number.
     */
    public function label(): string
    {
        return $this->name ?? MalaysianPhone::display($this->phone);
    }
}
