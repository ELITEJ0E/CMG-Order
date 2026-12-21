<?php

namespace App\Http\Admin;

use App\Models\Counter;
use App\Models\Outlet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

final class CounterController
{
    /**
     * An outlet's counters.
     *
     * Every counter, deactivated ones too, by number.
     */
    public function index(Outlet $outlet): AnonymousResourceCollection
    {
        return CounterResource::collection($outlet->counters()->orderBy('number')->get());
    }

    /**
     * Create a counter.
     */
    public function store(Request $request, Outlet $outlet): JsonResponse
    {
        $data = $request->validate([
            /** @example Counter 1 */
            'name' => ['required', 'string', 'max:100'],
            /**
             * Unique in the outlet. The next after the highest when left out.
             *
             * @example 1
             */
            'number' => ['sometimes', 'integer', 'min:1', 'max:'.Counter::MAX_NUMBER, $this->uniqueNumber($outlet)],
        ]);

        $counter = $outlet->counters()->make($data);
        $counter->number ??= (int) $outlet->counters()->max('number') + 1;
        $counter->save();

        return (new CounterResource($counter->refresh()))->response()->setStatusCode(201);
    }

    /**
     * Change a counter.
     *
     * Only the fields sent change. `active: false` deactivates it as DELETE does; `active: true` brings it back,
     * though its devices must be paired again.
     */
    public function update(Request $request, Outlet $outlet, Counter $counter): CounterResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'number' => ['sometimes', 'integer', 'min:1', 'max:'.Counter::MAX_NUMBER, $this->uniqueNumber($outlet)->ignore($counter)],
            'active' => ['sometimes', 'boolean'],
        ]);

        $counter->fill(Arr::except($data, ['active']))->save();

        if (array_key_exists('active', $data) && (bool) $data['active'] !== $counter->active) {
            $data['active'] ? $counter->activate() : $counter->deactivate();
        }

        return new CounterResource($counter);
    }

    /**
     * Deactivate a counter.
     *
     * The counter stays, but its devices are revoked at once and none can pair to it.
     */
    public function destroy(Outlet $outlet, Counter $counter): CounterResource
    {
        if ($counter->active) {
            $counter->deactivate();
        }

        return new CounterResource($counter);
    }

    private function uniqueNumber(Outlet $outlet): Unique
    {
        return Rule::unique('counters', 'number')->where('outlet_id', $outlet->id);
    }
}
