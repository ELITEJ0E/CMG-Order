---
name: sales summary resource
overview: "Wire real backend metrics into Sales/SalesView's 6 overview cards: aggregate the monthly-sales view into a single summary, format to 2 decimals via JsonResource (string output), and render the strings directly in the cards. Charts/table stay on numeric mock data (out of scope)."
todos:
  - id: query
    content: Implement MonthlySalesMetricsQuery::summary() with DB aggregation (gross/collected/net/orders/discounts/aov)
    status: pending
  - id: resource
    content: Rename resource to SalesMetricsSummaryResource, output frontend keys with number_format strings
    status: pending
  - id: controller
    content: Update SalesController to inject query service and return single resource; drop getSalesMetrics()
    status: pending
  - id: view
    content: Wire props.metrics into SalesView.vue cards, remove undefined metricsSummary and toLocaleString()
    status: pending
  - id: types
    content: Clean up types/sales.ts (remove commented numeric summary); confirm data/sales.ts string usage, keep chart fields numeric
    status: pending
  - id: test
    content: Add/extend unit test for summary() aggregation and run pint
    status: pending
isProject: false
---

# Sales Summary Resource + String Metrics

Display aggregated sales metrics on the 6 overview cards. Backend owns formatting (`number_format` -> string), frontend dumb-renders. Decisions locked: single aggregated summary across all outlets/months; resource keys renamed to frontend names (`gross, collected, net, orders, aov, discounts`).

## Tradeoff (the "why not")
String metrics are display-only. Acceptable here because the cards never sort/chart/re-aggregate these values. Charts + performance table (`PerformanceCell.value`, `SalesTrendSeries`) MUST stay numeric — still fed by mock `salesData`, untouched.

## Data flow
```mermaid
flowchart LR
  view["monthly_sales_by_outlet (matview)"] --> q["MonthlySalesMetricsQuery::summary()"]
  q -->|"floats"| ctrl["SalesController"]
  ctrl --> res["SalesMetricsSummaryResource (number_format -> strings)"]
  res -->|"Inertia prop metrics"| vue["SalesView.vue -> SalesMetricCard"]
```

## 1. Aggregation query — [MonthlySalesMetricsQuery.php](backend-laravel/app/Services/Sales/MonthlySalesMetricsQuery.php)
Fill the empty stub. Aggregate in DB (one query), return numeric array. `aov` recomputed from totals (cannot SUM per-row `avg_order_value`).

```php
public function summary(): array
{
    $row = MonthlySalesByOutlet::query()
        ->selectRaw('
            COALESCE(SUM(gross_sales), 0) as gross,
            COALESCE(SUM(amount_collected), 0) as collected,
            COALESCE(SUM(net_sales), 0) as net,
            COALESCE(SUM(total_orders), 0) as orders,
            COALESCE(SUM(total_discounts), 0) as discounts
        ')
        ->first();

    $orders = (int) $row->orders;

    return [
        'gross' => (float) $row->gross,
        'collected' => (float) $row->collected,
        'net' => (float) $row->net,
        'orders' => $orders,
        'discounts' => (float) $row->discounts,
        'aov' => $orders > 0 ? (float) $row->net / $orders : 0.0,
    ];
}
```
Note: no `tenant_id` filter — column does not exist on the view yet. When the WIP `2026_06_16` migration adds it, add `->where('tenant_id', $tenant->id)` and pass the tenant in.

## 2. Resource — rename [MonthlySalesByOutletResource.php](backend-laravel/app/Http/Resources/MonthlySalesByOutletResource.php) -> `SalesMetricsSummaryResource`
Single object (not collection). Frontend key names. `number_format(..., 2)` -> string; `orders` integer string.

```php
public function toArray(Request $request): array
{
    return [
        'gross' => number_format($this->resource['gross'], 2, '.', ','),
        'collected' => number_format($this->resource['collected'], 2, '.', ','),
        'net' => number_format($this->resource['net'], 2, '.', ','),
        'orders' => number_format($this->resource['orders'], 0, '.', ','),
        'aov' => number_format($this->resource['aov'], 2, '.', ','),
        'discounts' => number_format($this->resource['discounts'], 2, '.', ','),
    ];
}
```
Decision (default chosen): thousands separator `,` ON for nicer card display (e.g. `124,500.00`). Flip last arg to `''` if you want raw `124500.00`. Cards show the string as-is (no `RM` prefix injected unless added in template).

## 3. Controller — [SalesController.php](backend-laravel/app/Http/Controllers/SalesController.php)
Replace per-outlet collection + the `getSalesMetrics()` map with the service + single resource.

```php
public function SalesView(MonthlySalesMetricsQuery $metricsQuery)
{
    return Inertia::render('Sales/SalesView', [
        'metrics' => new SalesMetricsSummaryResource($metricsQuery->summary()),
    ]);
}
```
Drop the now-unused `getSalesMetrics()` method, `Tenant::find(1)`, and the old import.

## 4. View — [SalesView.vue](backend-laravel/resources/js/pages/Sales/SalesView.vue)
Fix the broken `metricsSummary` ref (currently undefined). Use `props.metrics` directly; drop `.toLocaleString()` since values arrive pre-formatted as strings. `salesData.metrics[].key` already matches `SalesMetricsSummary` keys.

```ts
const metrics = computed(() =>
  salesData.metrics.map((metric) => ({
    ...metric,
    value: props.metrics[metric.key as keyof SalesMetricsSummary],
  })),
)
```
Card label/description/tooltip/trend/trendLabel keep coming from `salesData` mock for now (only `value` is real backend data).

## 5. Types / data — [types/sales.ts](backend-laravel/resources/js/types/sales.ts), [data/sales.ts](backend-laravel/resources/js/data/sales.ts)
- `SalesMetricsSummary` already string-typed (done by you). Remove the commented-out numeric version.
- `data/sales.ts`: `metrics[].value` is already typed `string` (`SalesMetricCardData.value: string`); its hardcoded values become runtime-overridden by `props.metrics`, so no type change needed. Leave them as static fallback OR blank them — your call. Chart/table numeric fields (`SalesTrendSeries`, `PerformanceCell.value`) stay `number`.

## 6. Test — [MonthlySalesMetricsQueryTest.php](backend-laravel/tests/Unit/MonthlySalesMetricsQueryTest.php)
Extend existing test: seed orders/outlets, refresh matview, assert `summary()` returns correct aggregated floats + `aov = net / orders`. Run `php artisan test --compact --filter=MonthlySalesMetricsQuery`. Run `vendor/bin/pint --dirty --format agent` after PHP edits.

## Out of scope
Charts, performance table, trend panel, tenant/channel filtering (pending matview migration).