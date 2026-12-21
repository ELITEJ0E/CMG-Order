import { randomUUID } from 'node:crypto';

/**
 * The OrderCompleted the Mini Program Backend sends once an order is paid (consumer contract §3.4, in POS's envelope and
 * schema: apps/cdp/resources/contracts/genie-pos-cdp/events/). Amounts are in sen. The customer earns on `collected`:
 * the bill less the points' discount. `order` is { id, outletId, memberId, lines: [{ code, qty, unitPrice }],
 * reservation, orderType }.
 */
export function orderCompleted(order, { tenantId, now = new Date() }) {
    const gross = billOf(order.lines);
    const discount = order.reservation?.discount ?? 0;

    return {
        event_id: randomUUID(),
        event_type: 'OrderCompleted',
        event_version: 1,
        tenant_id: String(tenantId),
        occurred_at: now.toISOString(),
        producer: 'genie-mini-program',
        data: {
            pos_order_id: order.id,
            order_version: 1,
            outlet_id: order.outletId,
            business_date: new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kuala_Lumpur' }).format(now),
            completed_at: now.toISOString(),
            captured_offline: false,
            channel: 'mini_program',
            order_type: order.orderType ?? 'takeaway',
            member: order.memberId ? { member_id: order.memberId } : null,
            lines: order.lines.map((line, index) => ({
                line_id: String(index + 1),
                item_id: line.code,
                qty: line.qty,
                unit_price: line.unitPrice,
                net: line.unitPrice * line.qty,
            })),
            totals: { gross, collected: gross - discount, currency: 'MYR' },
            reservations: order.reservation ? [order.reservation.reservation_id] : [],
        },
    };
}

export function billOf(lines) {
    return lines.reduce((sum, line) => sum + line.unitPrice * line.qty, 0);
}
