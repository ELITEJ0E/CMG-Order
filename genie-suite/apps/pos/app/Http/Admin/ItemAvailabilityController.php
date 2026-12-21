<?php

namespace App\Http\Admin;

use App\Domain\Menu\Channel;
use App\Models\Item;
use App\Models\ItemAvailability;
use App\Models\Outlet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ItemAvailabilityController
{
    /**
     * An outlet's item availability.
     *
     * Every item of the menu, deactivated ones too, with whether the outlet sells it now on each of its channels:
     * the 86 state. An item nobody has switched off is available everywhere.
     *
     * @response array{data: list<array{item_id: string, pos: bool, kiosk: bool, mini_program: bool, mobile_app: bool}>}
     */
    public function index(Outlet $outlet): JsonResponse
    {
        $availability = ItemAvailability::at($outlet);

        return response()->json(['data' => Item::query()->inMenuOrder()->pluck('items.id')
            ->map(fn (string $itemId): array => ['item_id' => $itemId, ...($availability[$itemId] ?? ItemAvailability::everywhere())])
            ->values()
            ->all()]);
    }

    /**
     * Switch an item on or off at an outlet.
     *
     * Per channel: only the channels sent change. The devices see it at their next sync.
     *
     * @response array{item_id: string, pos: bool, kiosk: bool, mini_program: bool, mobile_app: bool}
     */
    public function update(Request $request, Outlet $outlet, Item $item): JsonResponse
    {
        $data = $request->validate([
            /** The cashier's POS. */
            'pos' => ['sometimes', 'boolean'],
            'kiosk' => ['sometimes', 'boolean'],
            'mini_program' => ['sometimes', 'boolean'],
            'mobile_app' => ['sometimes', 'boolean'],
        ]);

        ItemAvailability::set($outlet, $item, array_map(boolval(...), $data));

        return response()->json(['item_id' => $item->id, ...(ItemAvailability::at($outlet)[$item->id] ?? ItemAvailability::everywhere())]);
    }
}
