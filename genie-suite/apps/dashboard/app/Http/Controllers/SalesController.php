<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Sales\SalesKpis;
use App\Services\Sales\SalesMix;
use App\Services\Sales\SalesMixLens;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sales (IA v0.3, /sales): the four trading measures, then net sales by
 * channel, order type, daypart and payment method.
 */
class SalesController extends Controller
{
    use ProvidesDashboardPage;

    public function SalesView(Request $request, SalesKpis $salesKpis, SalesMix $salesMix): Response
    {
        $filters = DashboardFilters::fromRequest($request);

        return Inertia::render('Sales/SalesView', $this->dashboardPageProps($request, Coverage::LastSync, [
            'metrics' => Arr::only($salesKpis->for($filters), ['netSales', 'grossProfit', 'orders', 'aov']),
            'mixes' => collect(SalesMixLens::cases())
                ->mapWithKeys(fn (SalesMixLens $lens) => [$lens->value => $salesMix->for($filters, $lens)])
                ->all(),
        ]));
    }
}
