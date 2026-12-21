<?php

namespace App\Customer\Members\Imports;

use App\Customer\CustomerModel;
use App\Tenancy\BelongsToTenant;

/**
 * One row of an imported file: its cells as in the file, the mobile read from them, the values read (`fields`), and whether it
 * was taken or held back, and why.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $member_import_id
 * @property int $line
 * @property list<string>|null $cells
 * @property string|null $phone
 * @property array<string, mixed>|null $fields the values read from the cells, until the row is applied
 * @property ImportRowStatus $status
 * @property string|null $reason
 */
class MemberImportRow extends CustomerModel
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cells' => 'array',
            'fields' => 'array',
            'status' => ImportRowStatus::class,
        ];
    }
}
