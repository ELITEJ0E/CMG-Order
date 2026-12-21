/** An Operations measure, as its KPI card and outlet table name it. */
export type OperationsMeasure =
    | 'prepTime'
    | 'serveTime'
    | 'deliveryTime'
    | 'fulfillmentRate'
    | 'cancellationRate'
    | 'refundRate';

/** Which Operations page's outlet table: Performance's or Fulfilment's. */
export type OperationsTable = 'time' | 'rate';

/**
 * Each Operations page's outlet table (IA v0.3 Performance and Fulfilment):
 * its measures, each with its short tab label, its title and the title's
 * definition (hi-fi v1.2). Untranslated: `__()` them where drawn.
 */
export const OPERATIONS_TABLES: Record<
    OperationsTable,
    {
        measures: { id: OperationsMeasure; tab: string }[];
        title: string;
        tooltip: string;
    }
> = {
    time: {
        measures: [
            { id: 'prepTime', tab: 'Prep Time' },
            { id: 'serveTime', tab: 'Serve Time' },
            { id: 'deliveryTime', tab: 'Delivery Time' },
        ],
        title: 'Outlets by Time',
        tooltip: 'Every outlet in scope on the selected time, slowest first',
    },
    rate: {
        measures: [
            { id: 'fulfillmentRate', tab: 'Order Fulfilment Rate' },
            { id: 'cancellationRate', tab: 'Cancellation Rate' },
            { id: 'refundRate', tab: 'Refund Rate' },
        ],
        title: 'Outlets by Rate',
        tooltip: 'Every outlet in scope on the selected rate, worst first',
    },
};
