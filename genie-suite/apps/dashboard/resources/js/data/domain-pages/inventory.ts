import { TrendLineChart } from '@genie/ui/components/charts';
import InventoryTurnoverStat from '@/components/dashboard/InventoryTurnoverStat.vue';
import InventoryWasteStat from '@/components/dashboard/InventoryWasteStat.vue';
import SalesByChannelPanel from '@/components/dashboard/SalesByChannelPanel.vue';
import SearchableDataTable from '@/components/dashboard/SearchableDataTable.vue';
import { panel, row } from '@/data/panel-factories';
import { formatCurrency, formatNumber } from '@/lib/format';
import type { DomainPageConfig, InventoryStockRow } from '@/types/domain-pages';

/** Stock rows formatted for SearchableDataTable. */
export function inventoryStockRows(
    items: InventoryStockRow[],
): Record<string, string>[] {
    return items.map((row) => ({
        item: row.item,
        category: row.category,
        qty: formatNumber(row.qty, 1),
        value: formatCurrency(row.value),
        status: row.status,
        statusTone: row.statusTone,
    }));
}

export const inventoryStockColumns = [
    { key: 'item', label: 'Item' },
    { key: 'category', label: 'Category' },
    { key: 'qty', label: 'Qty', align: 'right' as const },
    { key: 'value', label: 'Value', align: 'right' as const },
    { key: 'status', label: 'Status', pill: true, sortable: false },
];

export const inventoryPage: DomainPageConfig = {
    title: 'Inventory',
    tabs: [
        {
            id: 'overview',
            label: 'Overview',
            kpis: [
                {
                    id: 'total-value',
                    label: 'Total inventory value',
                    tooltip: 'Total stock on hand value.',
                    source: 'inventoryOverview.totalValue',
                },
                {
                    id: 'saleable-stock',
                    label: 'Saleable stock',
                    tooltip: 'Saleable stock value.',
                    source: 'inventoryOverview.totalValue',
                },
                {
                    id: 'cogs-stock',
                    label: 'Cost of goods in stock',
                    tooltip: 'COGS represented by current stock.',
                    source: 'inventoryOverview.totalValue',
                },
                {
                    id: 'stock-on-hand',
                    label: 'Stock on hand',
                    tooltip: 'Units on hand.',
                    source: 'inventoryOverview.stockOnHand',
                },
                {
                    id: 'stockout-value',
                    label: 'Stock out value',
                    tooltip: 'Value at risk from stockouts.',
                    missingMart: 'mart_stockout_value',
                },
                {
                    id: 'low-stock',
                    label: 'Low stock items',
                    tooltip: 'Items below reorder threshold.',
                    missingMart: 'mart_low_stock_alerts',
                },
                {
                    id: 'out-of-stock',
                    label: 'Items out of stock',
                    tooltip: 'Items with zero stock.',
                    source: 'inventoryOverview.outOfStockCount',
                },
            ],
            rows: [
                row(1, [
                    panel(
                        'value-trend',
                        'Inventory value trend',
                        'Stock value over time.',
                        {
                            source: 'inventoryValueTrend',
                            render: {
                                component: TrendLineChart,
                                props: ({ pageData }) =>
                                    pageData.inventoryValueTrend?.labels?.length
                                        ? {
                                              series: pageData
                                                  .inventoryValueTrend.value,
                                              labels: pageData
                                                  .inventoryValueTrend.labels,
                                              primaryLabel: 'This period',
                                              comparisonLabel: 'Prev period',
                                          }
                                        : null,
                            },
                        },
                    ),
                ]),
                row(1, [
                    panel(
                        'value-category',
                        'Inventory value by category',
                        'Value by category.',
                        {
                            source: 'inventoryByCategory',
                            render: {
                                component: SalesByChannelPanel,
                                props: ({ pageData }) =>
                                    pageData.inventoryByCategory?.length
                                        ? {
                                              rows: pageData.inventoryByCategory,
                                              dimensionLabel: 'Category',
                                          }
                                        : null,
                            },
                        },
                    ),
                ]),
                row(1, [
                    panel(
                        'turnover',
                        'Inventory turnover',
                        'Inventory turnover rate.',
                        {
                            source: 'inventoryTurnover',
                            render: {
                                component: InventoryTurnoverStat,
                                props: ({ pageData }) =>
                                    pageData.inventoryTurnover
                                        ? { data: pageData.inventoryTurnover }
                                        : null,
                            },
                        },
                    ),
                ]),
                row(1, [
                    panel(
                        'po-summary',
                        'Purchase orders summary',
                        'Open and recent POs.',
                        { missingMart: 'mart_purchase_orders' },
                    ),
                ]),
                row(1, [
                    panel(
                        'top-stock',
                        'Top stock items by value',
                        'Highest value stock items.',
                        {
                            source: 'topStockItems',
                            render: {
                                component: SearchableDataTable,
                                props: ({ pageData }) =>
                                    pageData.topStockItems?.length
                                        ? {
                                              columns: inventoryStockColumns,
                                              rows: inventoryStockRows(
                                                  pageData.topStockItems,
                                              ),
                                              searchPlaceholder:
                                                  'Search items…',
                                              searchKeys: ['item', 'category'],
                                          }
                                        : null,
                            },
                        },
                    ),
                ]),
                row(1, [
                    panel(
                        'low-stock-alert',
                        'Low stock alert',
                        'Items needing restock.',
                        { missingMart: 'mart_low_stock_alerts' },
                    ),
                ]),
                row(1, [
                    panel('oos', 'Items out of stock', 'Zero-stock items.', {
                        source: 'outOfStockItems',
                        render: {
                            component: SearchableDataTable,
                            props: ({ pageData }) =>
                                pageData.outOfStockItems?.length
                                    ? {
                                          columns: inventoryStockColumns,
                                          rows: inventoryStockRows(
                                              pageData.outOfStockItems,
                                          ),
                                          searchPlaceholder: 'Search items…',
                                          searchKeys: ['item', 'category'],
                                      }
                                    : null,
                        },
                    }),
                ]),
                row(1, [
                    panel('aging', 'Inventory aging', 'Aging by value.', {
                        missingMart: 'mart_inventory_aging',
                    }),
                ]),
            ],
        },
        {
            id: 'stock-levels',
            label: 'Stock Levels',
            rows: [
                row(1, [
                    panel(
                        'all-stock',
                        'All stock items',
                        'Full stock levels table.',
                        {
                            source: 'allStockItems',
                            render: {
                                component: SearchableDataTable,
                                props: ({ pageData }) =>
                                    pageData.allStockItems?.length
                                        ? {
                                              columns: inventoryStockColumns,
                                              rows: inventoryStockRows(
                                                  pageData.allStockItems,
                                              ),
                                              searchPlaceholder:
                                                  'Search items…',
                                              searchKeys: ['item', 'category'],
                                          }
                                        : null,
                            },
                        },
                    ),
                ]),
            ],
        },
        {
            id: 'low-oos',
            label: 'Low & Out of Stock',
            rows: [
                row(1, [
                    panel(
                        'low-stock-alert',
                        'Low stock alert',
                        'Items needing restock.',
                        { missingMart: 'mart_low_stock_alerts' },
                    ),
                ]),
                row(1, [
                    panel('oos', 'Items out of stock', 'Zero-stock items.', {
                        source: 'outOfStockItems',
                        render: {
                            component: SearchableDataTable,
                            props: ({ pageData }) =>
                                pageData.outOfStockItems?.length
                                    ? {
                                          columns: inventoryStockColumns,
                                          rows: inventoryStockRows(
                                              pageData.outOfStockItems,
                                          ),
                                          searchPlaceholder: 'Search items…',
                                          searchKeys: ['item', 'category'],
                                      }
                                    : null,
                        },
                    }),
                ]),
            ],
        },
        {
            id: 'health',
            label: 'Health',
            rows: [
                row(2, [
                    panel(
                        'waste',
                        'Waste against stock held',
                        'Waste vs stock held.',
                        {
                            source: 'inventoryWaste',
                            render: {
                                component: InventoryWasteStat,
                                props: ({ pageData }) =>
                                    pageData.inventoryWaste
                                        ? { data: pageData.inventoryWaste }
                                        : null,
                            },
                        },
                    ),
                    panel(
                        'perishable',
                        'Perishable exposure',
                        'Perishable stock exposure.',
                        { missingMart: 'mart_inventory_aging' },
                    ),
                ]),
            ],
        },
        {
            id: 'purchase-orders',
            label: 'Purchase Orders',
            rows: [
                row(1, [
                    panel(
                        'all-pos',
                        'All purchase orders',
                        'Full purchase order list.',
                        { missingMart: 'mart_purchase_orders' },
                    ),
                ]),
            ],
        },
    ],
};
