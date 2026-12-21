<?php

namespace App\Customer\Members\Imports;

use App\Customer\CustomerModel;
use App\Models\User;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One file staff imported, or uploaded to import (HITL 60), with what became of its rows.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property ImportKind $kind
 * @property string $file_name
 * @property ImportStatus $status
 * @property string|null $file the file as uploaded (UTF-8), until its rows are read
 * @property list<string> $header
 * @property list<string> $sample
 * @property array<string, int>|null $mapping each field's column index
 * @property int|null $expected_points
 * @property int $rows
 * @property int $taken
 * @property int $held
 * @property int $created_members
 * @property int $matched_members
 * @property int $unknown_outlets rows whose join_outlet no outlet the CDP knows has (HITL 60)
 * @property int $points
 * @property int $cursor
 * @property string|null $failure
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $user
 */
class MemberImport extends CustomerModel
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    /** Personal data: it never goes to a page. */
    protected $hidden = ['file'];

    protected function casts(): array
    {
        return [
            'kind' => ImportKind::class,
            'status' => ImportStatus::class,
            'header' => 'array',
            'sample' => 'array',
            'mapping' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<MemberImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(MemberImportRow::class);
    }
}
