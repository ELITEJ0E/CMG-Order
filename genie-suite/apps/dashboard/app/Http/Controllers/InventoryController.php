<?php

namespace App\Http\Controllers;

use App\Data\Shared\Coverage;
use App\Http\Controllers\Concerns\ProvidesDashboardPage;
use App\Http\Resources\InventoryValueTrendResource;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Inventory\InventoryMetricsQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;

class InventoryController extends Controller
{
    use ProvidesDashboardPage;

    public function inventoryView(Request $request, InventoryMetricsQuery $inventoryMetricsQuery)
    {
        $filters = DashboardFilters::fromRequest($request);

        return Inertia::render('Inventory/InventoryView', $this->dashboardPageProps($request, Coverage::Watermark, [
            'inventoryOverview' => $inventoryMetricsQuery->overview($filters),
            'inventoryByCategory' => $inventoryMetricsQuery->byCategory($filters),
            'inventoryValueTrend' => new InventoryValueTrendResource($inventoryMetricsQuery->valueTrend($filters)),
            'topStockItems' => $inventoryMetricsQuery->topStockItems($filters),
            'outOfStockItems' => $inventoryMetricsQuery->outOfStockItems($filters),
            'allStockItems' => $inventoryMetricsQuery->allStockItems($filters),
            'inventoryWaste' => $inventoryMetricsQuery->waste($filters),
            'inventoryTurnover' => $inventoryMetricsQuery->turnover($filters),
        ]));
    }
}
