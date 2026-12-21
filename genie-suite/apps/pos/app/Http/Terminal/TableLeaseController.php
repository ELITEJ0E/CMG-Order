<?php

namespace App\Http\Terminal;

use App\Devices\CurrentDevice;
use App\Http\Api\ApiProblem;
use App\Http\Api\RespondsWithProblem;
use App\Models\Staff;
use App\Models\Table;
use App\Tables\TableLeases;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Table leases (B9): a device's short hold on a table it serves online, so another device on the floor sees it
 * taken. Advisory: a command is never refused for a lease. The outlet's devices hear of each change through Reverb
 * (`tables.leases` on `private-outlet.{outletId}`) and read the list again.
 */
final class TableLeaseController
{
    /**
     * The outlet's table leases.
     *
     * The leases live now, by table name: which device (and its counter) is serving each table, and who.
     *
     * @response array{leases: list<array{table_id: string, device_id: string, counter_name: string, staff_id: string|null, staff_name: string|null, expires_at: string}>}
     */
    public function index(CurrentDevice $device, TableLeases $leases): JsonResponse
    {
        return new JsonResponse(['leases' => $leases->of($device->get()->outlet_id)]);
    }

    /**
     * Take or renew a table's lease.
     *
     * Takes the table for this device, or renews its own lease, for `pos.table_lease_seconds` (120 s) from now:
     * renew it every 30 s while the ticket is open. A lease another device holds and has not let expire is
     * `table_leased`, with the holder's lease. Needs no `Idempotency-Key`: taking it twice is the same.
     *
     * @response array{table_id: string, device_id: string, counter_name: string, staff_id: string|null, staff_name: string|null, expires_at: string}
     */
    #[RespondsWithProblem(404, 'table_not_found', 'The outlet has no table with the ID.')]
    #[RespondsWithProblem(409, 'table_leased', 'Another device holds the table\'s lease: the answer is its lease (`device_id`, `counter_name`, `staff_name`, `expires_at`).')]
    #[RespondsWithProblem(409, 'training_mode', 'The counter is in training mode: end training first.')]
    public function update(Request $request, CurrentDevice $device, string $table, TableLeases $leases): JsonResponse
    {
        $data = $request->validate([
            /**
             * The staff member serving the table, signed in on the device.
             *
             * @format uuid
             */
            'staff_id' => ['present', 'nullable', 'uuid'],
        ]);
        $found = $this->table($device, $table);

        if ($data['staff_id'] !== null && Staff::query()->find($data['staff_id']) === null) {
            throw ValidationException::withMessages(['staff_id' => 'The staff member is not the Tenant\'s.']);
        }

        return new JsonResponse($leases->take($device->get(), $found, $data['staff_id']));
    }

    /**
     * Release a table's lease.
     *
     * Releases this device's lease of the table. Another device's lease is left as it is; the answer is the same.
     */
    #[RespondsWithProblem(404, 'table_not_found', 'The outlet has no table with the ID.')]
    public function destroy(CurrentDevice $device, string $table, TableLeases $leases): Response
    {
        $leases->release($device->get(), $this->table($device, $table));

        return response()->noContent();
    }

    /** @throws ApiProblem 404 `table_not_found` */
    private function table(CurrentDevice $device, string $id): Table
    {
        return Table::query()->where('outlet_id', $device->get()->outlet_id)->find($id)
            ?? throw new ApiProblem(404, 'table_not_found', 'The outlet has no table with the ID.');
    }
}
