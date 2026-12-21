<?php

namespace App\Customer\Members;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One of a Member's delivery addresses (HITL 11), in Malaysia, which they keep in the app. Their primary one gives the
 * profile's City and State. Personal data: never in the warehouse, and moved to `anonymised_members` when they are
 * anonymised.
 *
 * @property string $id
 * @property int $tenant_id
 * @property string $member_id
 * @property AddressLabel $label
 * @property string $line1
 * @property string|null $line2
 * @property string $postcode
 * @property string $city
 * @property MalaysianState $state
 * @property bool $is_primary
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class MemberAddress extends CustomerModel
{
    use BelongsToTenant;
    use HasUuids;

    /** The fields a Member gives, in the order an address reads. */
    public const array FIELDS = ['label', 'line1', 'line2', 'postcode', 'city', 'state'];

    protected $table = 'member_addresses';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'label' => AddressLabel::class,
            'state' => MalaysianState::class,
            'is_primary' => 'boolean',
        ];
    }

    /**
     * @return array{id: string, label: string, line1: string, line2: string|null, postcode: string, city: string, state: string, primary: bool}
     */
    public function toRecord(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label->value,
            'line1' => $this->line1,
            'line2' => $this->line2,
            'postcode' => $this->postcode,
            'city' => $this->city,
            'state' => $this->state->value,
            'primary' => $this->is_primary,
        ];
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
