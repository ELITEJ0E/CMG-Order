import { brands, appConfig } from "./data.js";
const originals = structuredClone(brands);
export const methods = ["dinein", "pickup", "delivery"];
export const methodName = {
  dinein: "Dine in",
  pickup: "Pick-up",
  delivery: "Delivery",
};
export const defaults = Object.fromEntries(
  originals.flatMap((b) =>
    b.outlets.map((o) => [
      o.id,
      {
        revision: 0,
        open: true,
        prep: o.prep,
        methods: [...methods],
        offers: Object.keys(appConfig.coupons),
        items: Object.fromEntries(
          b.products.map((p) => [
            p.id,
            {
              price: p.price,
              available: p.available !== false,
              from: "",
              until: "",
            },
          ]),
        ),
      },
    ]),
  ),
);
export const settings = structuredClone(defaults);
export function normalize(id, v) {
  const template = defaults[id];
  if (
    !Object.hasOwn(defaults, id) ||
    !v ||
    typeof v.open !== "boolean" ||
    !Number.isInteger(v.prep) ||
    v.prep < 5 ||
    v.prep > 180
  )
    throw Error("Choose a prep time from 5 to 180 minutes.");
  const choices = (values, allowed) =>
    allowed.filter((x) => Array.isArray(values) && values.includes(x));
  const enabled = choices(v.methods, methods);
  if (!enabled.length)
    throw Error("Keep at least one order method or pause the outlet.");
  const items = {};
  for (const key of Object.keys(template.items)) {
    const p = v.items?.[key];
    if (
      typeof p?.available !== "boolean" ||
      !Number.isFinite(p.price) ||
      p.price < 0.01 ||
      p.price > 9999
    )
      throw Error("Check menu prices. Enter RM0.01 to RM9,999.");
    const { from = "", until = "" } = p;
    const clock = /^([01]\d|2[0-3]):[0-5]\d$/;
    if (
      (from || until) &&
      (!clock.test(from) || !clock.test(until) || from === until)
    )
      throw Error("Set both start and end times, or clear both for all day.");
    items[key] = {
      from,
      until,
      price: Math.round(p.price * 100) / 100,
      available: p.available,
    };
  }
  return {
    revision: settings[id].revision + 1,
    open: v.open,
    prep: v.prep,
    methods: enabled,
    offers: choices(v.offers, template.offers),
    items,
  };
}
export function activate(id, time = orderTime()) {
  const b = brands.find((b) => b.outlets.some((o) => o.id === id));
  if (!b) return;
  for (const outlet of b.outlets) outlet.prep = settings[outlet.id].prep;
  for (const p of b.products) {
    const item = settings[id].items[p.id];
    Object.assign(p, item, {
      available: availableAt(item, time),
      timed: item.available && !availableAt(item, time),
    });
  }
}
export function dealReason(code, subtotal, method, cfg) {
  if (!Object.hasOwn(appConfig.coupons, code) || !cfg.offers.includes(code))
    return "Offer unavailable at this outlet";
  if (code === "FREESHIP" && method !== "delivery")
    return "Choose delivery to use this offer";
  if (code === "FREESHIP" && subtotal >= appConfig.delivery.freeOver)
    return "Delivery is already free";
  if (code === "WELCOME5" && subtotal < 25)
    return "Add RM " + (25 - subtotal).toFixed(2) + " more to qualify";
  return subtotal <= 0 ? "Add an item to use this offer" : "";
}
export function readRoute(params) {
  const keys = ["storeID", "storeId", "storeid", "outlet"].flatMap((k) =>
    params.getAll(k),
  );
  const tables = ["tableNo", "table"].flatMap((k) => params.getAll(k));
  const id = keys[0],
    raw = tables[0];
  if (
    new Set(keys).size > 1 ||
    new Set(tables).size > 1 ||
    (keys.length && !id) ||
    (tables.length && (!/^\d{1,4}$/.test(raw) || +raw < 1))
  )
    return null;
  return { id, table: raw ? +raw : 0 };
}
const malaysia = new Intl.DateTimeFormat("en-GB", {
  hour: "2-digit",
  minute: "2-digit",
  timeZone: "Asia/Kuala_Lumpur",
  hourCycle: "h23",
});
export function orderTime(slot = "asap") {
  const offset = ["30", "60", "90", "120"].includes(slot) ? Number(slot) : 0;
  return malaysia.format(new Date(Date.now() + 60000 * offset));
}
export function availableAt(p, time) {
  if (!p?.available) return false;
  if (!p.from || !p.until) return true;
  return p.from < p.until
    ? time >= p.from && time <= p.until
    : time >= p.from || time <= p.until;
}
