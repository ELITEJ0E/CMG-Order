<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Sales\SalesMixLens;
use App\Services\Sales\SalesMixPage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A mix's page (hi-fi v0.1 `channels`, `order-types`, `dayparts`,
 * `payment-methods`; /sales/{mix}): each segment's figures, its share over
 * the period, and the split by outlet or region.
 */
class SalesMixController extends Controller
{
    use ProvidesDashboardPage;

    public function show(Request $request, string $mix, SalesMixPage $page): Response
    {
        $lens = SalesMixLens::fromPath($mix) ?? abort(404);
        $filters = DashboardFilters::fromRequest($request);

        return Inertia::render('Sales/MixView', $this->dashboardPageProps($request, Coverage::LastSync, [
            'lens' => $lens->value,
            ...$page->for($filters, $lens),
        ]));
    }
}
