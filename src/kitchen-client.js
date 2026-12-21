export function demoId() {
  if (globalThis.crypto.randomUUID) return globalThis.crypto.randomUUID();
  const b = globalThis.crypto.getRandomValues(new Uint8Array(16));
  b[6] = (b[6] & 15) | 64;
  b[8] = (b[8] & 63) | 128;
  const s = Array.from(b, (x) => x.toString(16).padStart(2, "0")).join("");
  return [
    s.slice(0, 8),
    s.slice(8, 12),
    s.slice(12, 16),
    s.slice(16, 20),
    s.slice(20),
  ].join("-");
}
export async function kitchenRequest(
  route,
  { method = "GET", headers = {}, body } = {},
) {
  const response = await fetch("/api/demo/" + route, {
    method,
    headers: {
      ...headers,
      ...(body ? { "content-type": "application/json" } : {}),
    },
    body: body ? JSON.stringify(body) : undefined,
    signal: AbortSignal.timeout(6000),
  });
  let data;
  try {
    data = await response.json();
  } catch {
    throw new Error("The local kitchen server is unavailable.");
  }
  if (!response.ok)
    throw Object.assign(new Error(data.error || "Kitchen unavailable."), {
      status: response.status,
    });
  return data;
}
export const publishOrder = (order) =>
  kitchenRequest("orders", {
    method: "POST",
    headers: { "x-order-token": order.kitchenToken },
    body: {
      id: order.kitchenId,
      ref: order.id,
      revision: order.revision,
      subtotal: order.subtotal,
      coupon: order.coupon,
      orderNote: order.customer.orderNote,
      slot: order.customer.slot,
      brandId: order.brandId,
      outletId: order.outletId,
      orderType: order.orderType,
      table: order.table,
      items: order.items.map(({ productId, qty, options, note }) => ({
        productId,
        qty,
        options,
        note,
      })),
    },
  });
export const kitchenStatus = (order) =>
  kitchenRequest("orders/" + order.kitchenId, {
    headers: { "x-order-token": order.kitchenToken },
  });
