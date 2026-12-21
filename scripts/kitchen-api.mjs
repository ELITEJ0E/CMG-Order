import { canSchedule } from "../src/schedule.js";
import { mkdirSync, readFileSync, writeFileSync, renameSync } from "node:fs";
import {
  settings,
  normalize,
  dealReason,
  availableAt,
  orderTime,
} from "../src/catalog.js";
const folder = new URL("../.cmg/", import.meta.url);
const file = new URL("settings.json", folder);
try {
  const saved = JSON.parse(readFileSync(file, "utf8"));
  for (const [id, v] of Object.entries(saved))
    if (Object.hasOwn(settings, id)) {
      const safe = normalize(id, v);
      settings[id] = {
        ...safe,
        revision: Number.isSafeInteger(v.revision) ? v.revision : 1,
      };
    }
} catch (err) {
  if (err.code !== "ENOENT") throw err;
}
function commit(id, value) {
  mkdirSync(folder, { recursive: true });
  const tmp = new URL("next.json", folder);
  writeFileSync(tmp, JSON.stringify({ ...settings, [id]: value }));
  renameSync(tmp, file);
  settings[id] = value;
}
import { randomBytes, timingSafeEqual } from "node:crypto";
import { brands } from "../src/data.js";

const flow = ["received", "confirmed", "preparing", "ready", "completed"];
const uuid = /^[\da-f]{8}-[\da-f]{4}-[\da-f]{4}-[\da-f]{4}-[\da-f]{12}$/i;
const orders = new Map();
export const kitchenPin =
  process.env.CMG_KITCHEN_PIN || randomBytes(6).toString("hex");
const eq = (a, b) => {
  const x = Buffer.from(String(a ?? "")),
    y = Buffer.from(String(b ?? ""));
  return x.length === y.length && timingSafeEqual(x, y);
};
const send = (res, status, data) => {
  res.writeHead(status, {
    "Content-Type": "application/json; charset=utf-8",
    "Cache-Control": "no-store",
    "X-Content-Type-Options": "nosniff",
  });
  res.end(JSON.stringify(data));
};
async function input(req) {
  if (!req.headers["content-type"]?.startsWith("application/json"))
    throw new Error("Expected JSON.");
  const chunks = [];
  let size = 0;
  for await (const chunk of req) {
    size += chunk.length;
    if (size > 32768) throw new Error("Order payload is too large.");
    chunks.push(chunk);
  }
  return JSON.parse(Buffer.concat(chunks));
}
function sanitize(o) {
  const brand = brands.find((b) => b.id === o.brandId),
    outlet = brand?.outlets.find((x) => x.id === o.outletId);
  if (
    !outlet ||
    !["dinein", "pickup", "delivery"].includes(o.orderType) ||
    !Array.isArray(o.items) ||
    !o.items.length ||
    o.items.length > 30
  )
    throw new Error("Invalid brand, outlet, or basket.");
  if (
    o.orderType === "dinein" &&
    (!Number.isInteger(o.table) || o.table < 1 || o.table > 9999)
  )
    throw new Error("Invalid table number.");
  const cfg = settings[outlet.id];
  if (!cfg.open || !cfg.methods.includes(o.orderType))
    throw Error(
      "Ordering is paused for this method. Please review your basket.",
    );
  if (o.revision != null && o.revision !== cfg.revision)
    throw Error(
      "The menu changed. Review the current prices and availability.",
    );
  if (
    o.orderType !== "dinein" &&
    !canSchedule({ ...outlet, prep: cfg.prep }, o.orderType, o.slot)
  )
    throw Error("That order time is no longer available.");
  const requested = orderTime(o.orderType === "dinein" ? "asap" : o.slot);
  let subtotal = 0;
  const items = o.items.map((line) => {
    const product = brand.products.find(
      (p) => p.id === line.productId && p.available !== false,
    );
    if (
      !product ||
      !availableAt(cfg.items[product.id], requested) ||
      !Number.isInteger(line.qty) ||
      line.qty < 1 ||
      line.qty > 99
    )
      throw new Error("Invalid item or quantity.");
    let unit = cfg.items[product.id].price;
    const choices = (product.options || []).flatMap((group) => {
      const ids = line.options?.[group.id] ?? [];
      if (
        !Array.isArray(ids) ||
        ids.length < (group.min || (group.required ? 1 : 0)) ||
        ids.length > (group.max ?? group.choices.length) ||
        new Set(ids).size !== ids.length
      )
        throw new Error("Invalid item choices.");
      return ids.map((id) => {
        const choice = group.choices.find((x) => x.id === id);
        if (!choice) throw new Error("Unknown item choice.");
        unit += choice.price || 0;
        return choice.name;
      });
    });
    subtotal += Math.round(unit * 100) * line.qty;
    return {
      name: product.name,
      qty: line.qty,
      choices,
      note: String(line.note || "")
        .trim()
        .slice(0, 180),
    };
  });
  if (o.coupon) {
    const reason = dealReason(o.coupon, subtotal / 100, o.orderType, cfg);
    if (reason) throw Error(reason);
  }
  if (o.subtotal != null && Math.round(o.subtotal * 100) !== subtotal)
    throw Error("Prices changed. Check the updated total.");
  const now = new Date().toISOString();
  return {
    id: o.id,
    ref:
      typeof o.ref === "string" && /^CMG-\d{6}$/.test(o.ref)
        ? o.ref
        : "CMG-" + randomBytes(3).toString("hex").toUpperCase(),
    brandId: brand.id,
    brandName: brand.name,
    outletId: outlet.id,
    outletName: outlet.name,
    orderType: o.orderType,
    orderNote: String(o.orderNote || "").slice(0, 180),
    slot:
      o.orderType !== "dinein" && typeof o.slot === "string" ? o.slot : "asap",
    table: o.orderType === "dinein" ? o.table : null,
    items,
    createdAt: now,
    updatedAt: now,
    status: "received",
  };
}
const statusOnly = (record) => ({
  status: record.order.status,
  updatedAt: record.order.updatedAt,
});
export async function kitchenApi(req, res, url) {
  if (
    req.headers.origin &&
    req.headers.origin !== (process.env.CMG_PUBLIC_ORIGIN || url.origin)
  )
    return send(res, 403, { error: "Use the same app origin." });
  const { pathname } = url;
  const match = pathname.match(/^\/api\/demo\/orders\/([^/]+)(\/status)?$/);
  const staff = eq(req.headers["x-kitchen-pin"], kitchenPin);
  try {
    if (pathname === "/api/demo/catalog" && req.method === "GET")
      return send(res, 200, { settings });
    if (pathname === "/api/demo/office") {
      if (!staff)
        return send(res, 401, {
          error: "Enter the staff code from the server terminal.",
        });
      if (req.method === "GET") return send(res, 200, { settings });
      if (req.method === "PATCH") {
        const { outletId: id, config } = await input(req);
        if (!Object.hasOwn(settings, id))
          return send(res, 400, { error: "Unknown outlet." });
        if (config.revision !== settings[id].revision)
          return send(res, 409, {
            error:
              "A teammate saved changes. Reload the outlet before editing again.",
          });
        const next = normalize(id, config);
        commit(id, next);
        return send(res, 200, { settings });
      }
    }
    if (req.method === "POST" && pathname === "/api/demo/orders") {
      const payload = await input(req),
        token = req.headers["x-order-token"];
      if (!uuid.test(payload?.id ?? "") || !uuid.test(token ?? ""))
        return send(res, 400, { error: "Invalid order identifier." });
      const existing = orders.get(payload.id);
      if (existing)
        return eq(token, existing.token)
          ? send(res, 200, statusOnly(existing))
          : send(res, 404, { error: "Order not found." });
      if (orders.size >= 500)
        return send(res, 503, {
          error: "Demo queue is full. Restart the local server to reset it.",
        });
      const record = { token, order: sanitize(payload) };
      orders.set(payload.id, record);
      return send(res, 201, statusOnly(record));
    }
    if (req.method === "GET" && pathname === "/api/demo/kitchen") {
      if (!staff)
        return send(res, 401, {
          error: "Enter the staff code printed by the local server.",
        });
      return send(res, 200, {
        orders: [...orders.values()].map((x) => x.order).reverse(),
      });
    }
    if (match) {
      const record = orders.get(match[1]);
      if (req.method === "GET" && !match[2]) {
        if (!record || !eq(req.headers["x-order-token"], record.token))
          return send(res, 404, { error: "Order not found." });
        return send(res, 200, statusOnly(record));
      }
      if (req.method === "PATCH" && match[2]) {
        if (!staff) return send(res, 401, { error: "Staff code required." });
        if (!record) return send(res, 404, { error: "Order not found." });
        const { status } = await input(req);
        const index = flow.indexOf(record.order.status);
        if (status === record.order.status)
          return send(res, 200, statusOnly(record));
        if (flow[index + 1] !== status)
          return send(res, 409, {
            error: "Kitchen status has changed. Refresh and try again.",
          });
        record.order.status = status;
        record.order.updatedAt = new Date().toISOString();
        return send(res, 200, statusOnly(record));
      }
    }
    return send(res, 404, { error: "Unknown demo endpoint." });
  } catch (error) {
    return send(res, 400, {
      error:
        error instanceof SyntaxError
          ? "Invalid JSON."
          : error.message || "Invalid request.",
    });
  }
}
