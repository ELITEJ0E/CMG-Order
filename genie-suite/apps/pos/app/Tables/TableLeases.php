<?php

namespace App\Tables;

use App\Events\TableLeasesChanged;
use App\Http\Api\ApiProblem;
use App\Http\Api\Timestamp;
use App\Models\Device;
use App\Models\Table;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Table leases (B9): a device's short hold on a table it is serving online, so a second device on the floor sees the
 * table taken and stays out of its unsent lines (ADR-050). Advisory only: a command is never refused or flagged for
 * a lease, as commands from offline devices arrive late. A lease lasts `pos.table_lease_seconds`; the device renews
 * it while the ticket is open and releases it on leaving, and an expired one is anyone's to take. Each change nudges
 * the outlet's devices (TableLeasesChanged).
 */
final class TableLeases
{
    /**
     * Takes the table's lease for the device, or renews the device's own, in one statement: a lease another device
     * holds and has not let expire stays its.
     *
     * @return array<string, mixed> the lease
     *
     * @throws ApiProblem 409 `table_leased`, with the holder's lease
     */
    public function take(Device $device, Table $table, ?string $staffId): array
    {
        $now = CarbonImmutable::now();
        $taken = DB::selectOne(<<<'SQL'
            INSERT INTO table_leases (table_id, tenant_id, outlet_id, device_id, staff_id, acquired_at, expires_at)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT (table_id) DO UPDATE SET
                acquired_at = CASE WHEN table_leases.device_id = excluded.device_id AND table_leases.expires_at > excluded.acquired_at
                    THEN table_leases.acquired_at ELSE excluded.acquired_at END,
                device_id = excluded.device_id,
                staff_id = excluded.staff_id,
                expires_at = excluded.expires_at
            WHERE table_leases.device_id = excluded.device_id OR table_leases.expires_at <= excluded.acquired_at
            RETURNING table_id
            SQL, [$table->id, $table->tenant_id, $table->outlet_id, $device->id, $staffId, self::moment($now), self::moment($now->addSeconds(self::seconds()))]);

        $lease = $this->lease($table->id) ?? throw new LogicException("Table {$table->id}'s lease was just written.");
        if ($taken === null) {
            throw new ApiProblem(409, 'table_leased', "Table {$table->name} is being served on {$lease['counter_name']}.", $lease);
        }

        event(new TableLeasesChanged($table->outlet_id));

        return $lease;
    }

    /** Releases the device's lease of the table; another device's lease stays. */
    public function release(Device $device, Table $table): void
    {
        $released = DB::table('table_leases')->where(['table_id' => $table->id, 'device_id' => $device->id])->delete();

        if ($released > 0) {
            event(new TableLeasesChanged($table->outlet_id));
        }
    }

    /**
     * The outlet's live leases, by table name.
     *
     * @return list<array<string, mixed>>
     */
    public function of(string $outletId): array
    {
        return $this->query()
            ->where('table_leases.outlet_id', $outletId)
            ->where('table_leases.expires_at', '>', self::moment(CarbonImmutable::now()))
            ->orderBy('tables.name')
            ->get()
            ->map(self::row(...))
            ->all();
    }

    /** How long a lease lasts, in seconds. */
    public static function seconds(): int
    {
        return (int) config('pos.table_lease_seconds');
    }

    /** A moment as Postgres takes it, to the millisecond, with its offset. */
    private static function moment(CarbonImmutable $moment): string
    {
        return $moment->utc()->format('Y-m-d H:i:s.vP');
    }

    /** @return array<string, mixed>|null */
    private function lease(string $tableId): ?array
    {
        $row = $this->query()->where('table_leases.table_id', $tableId)->first();

        return $row === null ? null : self::row($row);
    }

    private function query(): Builder
    {
        return DB::table('table_leases')
            ->join('tables', 'tables.id', '=', 'table_leases.table_id')
            ->join('devices', 'devices.id', '=', 'table_leases.device_id')
            ->join('counters', 'counters.id', '=', 'devices.counter_id')
            ->leftJoin('staff', 'staff.id', '=', 'table_leases.staff_id')
            ->select([
                'table_leases.table_id',
                'table_leases.device_id',
                'counters.name as counter_name',
                'table_leases.staff_id',
                'staff.name as staff_name',
                'table_leases.expires_at',
            ]);
    }

    /** @return array{table_id: string, device_id: string, counter_name: string, staff_id: string|null, staff_name: string|null, expires_at: string} */
    private static function row(object $row): array
    {
        return [
            'table_id' => $row->table_id,
            'device_id' => $row->device_id,
            'counter_name' => $row->counter_name,
            'staff_id' => $row->staff_id,
            'staff_name' => $row->staff_name,
            'expires_at' => Timestamp::format(CarbonImmutable::parse($row->expires_at)),
        ];
    }
}
