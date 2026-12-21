<?php

namespace App\Http\Admin;

use App\Models\Outlet;
use App\Models\TenderOption;
use App\Models\TenderOptionOutlet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class OutletTenderOptionController
{
    /**
     * An outlet's tender options.
     *
     * Every active tender option of the Tenant, in the till's order, with whether the outlet offers it: an outlet can
     * switch off a card type or an e-wallet it does not take (an outlet on another acquirer), never add one. An option
     * nobody has switched off is offered.
     */
    public function index(Outlet $outlet): AnonymousResourceCollection
    {
        $off = TenderOptionOutlet::offAt($outlet->id);

        return OutletTenderOptionResource::collection(TenderOption::query()
            ->where('active', true)
            ->inTillOrder()
            ->get()
            ->map(fn (TenderOption $option) => ['option' => $option, 'offered' => ! isset($off[$option->id])]));
    }

    /**
     * Switch a tender option on or off at an outlet.
     *
     * The outlet's devices see it at their next sync. A deactivated option can be switched too: it counts again once
     * activated.
     */
    public function update(Request $request, Outlet $outlet, TenderOption $option): OutletTenderOptionResource
    {
        $data = $request->validate([
            /** False: the outlet's till does not offer it. */
            'offered' => ['required', 'boolean'],
        ]);

        TenderOptionOutlet::set($outlet, $option, (bool) $data['offered']);

        return new OutletTenderOptionResource(['option' => $option, 'offered' => (bool) $data['offered']]);
    }
}
