<?php

namespace App\Http\Terminal;

use App\Catalog\CatalogRevision;
use App\Catalog\TerminalCatalog;
use App\Devices\CurrentDevice;
use App\Domain\Menu\Channel;
use App\Http\Api\ApiProblem;
use App\Http\Api\RespondsWithProblem;
use App\Models\Item;
use App\Models\ItemAvailability;
use App\Models\Staff;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 86 from the till (B12a, the prototype's f14): an item switched off or back on at the device's outlet, per channel.
 * Availability is catalogue data, not a record on the outlet's feed, so this is an online call, not a sync command:
 * offline the till cannot tell the other channels anyway, and the app disables the screen.
 */
final class AvailabilityController
{
    /**
     * Switch an item on or off.
     *
     * Sets the item's availability at the device's outlet on each channel sent (at least one); the others keep
     * theirs. Mark sold out sends all four as false. Any staff member signed in may do it (no PIN); the server records
     * who. The catalogue's version rises and every device at the outlet is nudged (`feed.advanced` with the new
     * `catalog_version`) to read it again: `GET /catalog`'s `availability` shows the change. Needs no
     * `Idempotency-Key`: sending it twice is the same.
     *
     * @response array{item_id: string, pos: bool, kiosk: bool, mini_program: bool, mobile_app: bool, catalog_version: string}
     */
    #[RespondsWithProblem(404, 'not_found', 'The Tenant has no item with the ID.')]
    #[RespondsWithProblem(422, 'staff_not_found', '`staff_id` is not one of the outlet\'s active staff.')]
    #[RespondsWithProblem(409, 'training_mode', 'The counter is in training mode: end training first.')]
    public function update(Request $request, CurrentDevice $device, Item $item, CatalogRevision $revision, TerminalCatalog $catalog): JsonResponse
    {
        $channels = Channel::values();
        $data = $request->validate([
            /**
             * The staff member signed in on the device, who switches it.
             *
             * @format uuid
             */
            'staff_id' => ['required', 'uuid'],
            /** Sold on the POS: the till's own menu. */
            'pos' => ['required_without_all:kiosk,mini_program,mobile_app', 'boolean:strict'],
            'kiosk' => ['required_without_all:pos,mini_program,mobile_app', 'boolean:strict'],
            'mini_program' => ['required_without_all:pos,kiosk,mobile_app', 'boolean:strict'],
            'mobile_app' => ['required_without_all:pos,kiosk,mini_program', 'boolean:strict'],
        ]);
        $outlet = $device->get()->outlet;

        $works = Staff::query()->whereKey($data['staff_id'])->where('active', true)
            ->whereHas('outlets', fn (Builder $outlets) => $outlets->whereKey($outlet->id))
            ->exists();
        if (! $works) {
            throw new ApiProblem(422, 'staff_not_found', 'The staff member is not one of the outlet\'s active staff.');
        }

        $changes = array_intersect_key($data, array_flip($channels));
        DB::transaction(fn () => $revision->batch(fn () => ItemAvailability::set($outlet, $item, $changes, $data['staff_id'])));

        return new JsonResponse([
            'item_id' => $item->id,
            ...(ItemAvailability::at($outlet)[$item->id] ?? ItemAvailability::everywhere()),
            'catalog_version' => $catalog->of($outlet)['version'],
        ]);
    }
}
