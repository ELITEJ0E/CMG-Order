<?php

namespace App\Customer\Members;

use App\Customer\CustomerModel;
use App\Models\User;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Something a staff user did with a Member's personal data: an edit (which fields, and the old and new phone when
 * it changed), an export, or the deletion (with its reason). Or the Member's own edit in the mini program or the app
 * (slice 13c, R5): which fields, and the channel as `source`, with no user. Rows are only ever added.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $member_id
 * @property int|null $user_id null for the Member's own edit
 * @property AuditAction $action
 * @property array{fields: list<string>, phone?: array{from: string, to: string}, source?: string}|array{reason: string}|null $changes
 * @property Carbon $recorded_at
 * @property-read User|null $user
 */
class MemberAudit extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'changes' => 'array',
            'recorded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
