<?php

namespace App\Models;

use App\Sync\CommandStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A command a device sent that took its sequence number, accepted or rejected, kept as sent (`envelope`): the sync's
 * audit log, and the answer to a retry of the same command. Named by its `command_id`. Not pruned.
 *
 * @property string $id the command_id
 * @property int $tenant_id
 * @property string $device_id
 * @property string $outlet_id
 * @property int $sequence
 * @property string|null $type null when the envelope was malformed
 * @property string|null $staff_id
 * @property Carbon|null $occurred_at
 * @property array<string, mixed> $envelope
 * @property CommandStatus $status accepted or rejected
 * @property string|null $code why it was rejected
 * @property string|null $message
 * @property array<string, string>|null $problems a malformed command's problems by JSON path
 * @property string|null $order_id
 * @property int|null $order_revision the order's revision it made, when accepted: its place in the order's ledger
 * @property string|null $source_order_id a merge's order merged away (OrdersMerged)
 * @property int|null $source_order_revision that order's revision the merge made, when accepted
 * @property Carbon $received_at
 */
final class DeviceCommand extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'commands';

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'tenant_id' => 'integer',
            'sequence' => 'integer',
            'occurred_at' => 'datetime',
            'envelope' => 'array',
            'status' => CommandStatus::class,
            'problems' => 'array',
            'order_revision' => 'integer',
            'source_order_revision' => 'integer',
            'received_at' => 'datetime',
        ];
    }
}
