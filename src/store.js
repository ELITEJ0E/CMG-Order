import { canSchedule, scheduledTimestamp } from "./schedule.js";
import {
  settings,
  orderTime,
  readRoute,
  dealReason,
  activate,
} from "./catalog.js";
import { appConfig, brands, findOutlet, getBrand, getProduct } from "./data.js";
const KEY = "cmg-order-demo-v2";
const clone = (x) => JSON.parse(JSON.stringify(x));
function readSaved() {
  try {
    return JSON.parse(localStorage.getItem(KEY) || "{}");
  } catch {
    return {};
  }
}
const query = new URLSearchParams(location.search);
const route = readRoute(query);
const outletMatch = findOutlet(route?.id);
const invalidRoute =
  !route ||
  (route.id && !outletMatch) ||
  (query.has("brand") &&
    (!brands.some((b) => b.id === query.get("brand")) ||
      (outletMatch && outletMatch.brand.id !== query.get("brand"))));

const saved = readSaved();
const resumedOrder = saved.orders?.find(
  (order) => order.kitchenId && order.kitchenId === query.get("order"),
);
const urlBrand =
  outletMatch?.brand ||
  getBrand(query.get("brand") || saved.brandId || "nasi-kandar-express");
const selectedOutlet =
  outletMatch?.outlet.id ||
  urlBrand.outlets.find((x) => x.id === saved.outletId)?.id ||
  urlBrand.outlets[0].id;
const validTable = (n) => Number.isInteger(n) && n > 0 && n <= 9999;
const tableParam = invalidRoute ? 0 : route.table;
const guestTable = validTable(tableParam) ? tableParam : 0;
const canRestoreCart =
  saved.brandId === urlBrand.id &&
  saved.outletId === selectedOutlet &&
  (!guestTable || (saved.orderType === "dinein" && saved.table === guestTable));
export const state = {
  genie: /** @type {any} */ (null),
  badLink: !!invalidRoute,
  page: resumedOrder ? "tracking" : "menu",
  brandId: urlBrand.id,
  outletId: selectedOutlet,
  orderType: guestTable
    ? "dinein"
    : route?.id
      ? "pickup"
      : saved.orderType || "pickup",
  table: guestTable || saved.table || 8,
  partySize: saved.partySize || 1,
  category: urlBrand.defaultCategory || "Popular",
  query: "",
  dietFilter: "",
  sort: "recommended",
  language: saved.language || "en",
  cart: (canRestoreCart ? saved.cart || [] : []).filter(
    (row) =>
      row.brandId === urlBrand.id &&
      (getProduct(row.brandId, row.productId) || /^genie-\d+$/.test(row.productId)),
  ),
  customer: saved.customer || {
    name: "",
    phone: "",
    email: "",
    address: "",
    unit: "",
    deliveryNote: "",
  },
  orders: saved.orders || [],
  points: saved.points ?? appConfig.rewards.joinBonus,
  favorites: saved.favorites || [],
  coupon: canRestoreCart ? saved.coupon || null : null,
  redeemedPoints: 0,
  modal: null,
  selectedProduct: null,
  selectedOptions: {},
  itemQty: 1,
  itemNote: "",
  editCartIndex: -1,
  searchOpen: false,
  showFilters: false,
  menuView: "all",
  toast: "",
  profileDraft: null,
  checkoutStep: 1,
  checkout: {
    name: saved.customer?.name || "",
    phone: saved.customer?.phone || "",
    email: saved.customer?.email || "",
    address: saved.customer?.address || "",
    unit: saved.customer?.unit || "",
    deliveryNote: saved.customer?.deliveryNote || "",
    slot: "asap",
    payment: "ewallet",
    orderNote: "",
  },
  scanner: { stream: null, detector: null },
  activeOrderId: resumedOrder?.id ?? null,
};
activate(
  state.outletId,
  orderTime(state.orderType === "dinein" ? "asap" : state.checkout.slot),
);
export function persist() {
  const payload = {
    brandId: state.brandId,
    outletId: state.outletId,
    orderType: state.orderType,
    table: state.table,
    partySize: state.partySize,
    language: state.language,
    cart: state.cart,
    customer: state.customer,
    orders: state.orders,
    points: state.points,
    favorites: state.favorites,
    coupon: state.coupon,
  };
  try {
    localStorage.setItem(KEY, JSON.stringify(payload));
  } catch {}
}
export const activeBrand = () => {
  const brand = getBrand(state.brandId);
  const live = state.genie?.catalogue;
  return live
    ? { ...brand, name: live.name, products: live.products, categories: ["Popular", ...new Set(live.products.map((item) => item.category))] }
    : state.genie?.enabled ? { ...brand, products: [] } : brand;
};
export const activeOutlet = () => {
  const brand = activeBrand();
  const outlet = brand.outlets.find((x) => x.id === state.outletId) || brand.outlets[0];
  const store = state.genie?.catalogue?.store;
  return store ? { ...outlet, name: store.name, address: store.address } : outlet;
};
export const menuProducts = () => activeBrand().products;
export function clearCart() {
  state.cart = [];
  state.coupon = null;
  state.redeemedPoints = 0;
  persist();
}
export function switchBrand(brandId, outletId) {
  state.brandId = brandId;
  const brand = getBrand(brandId);
  state.outletId = outletId || brand.outlets[0].id;
  state.category = activeBrand().defaultCategory || "Popular";
  state.query = "";
  state.dietFilter = "";
  state.cart = [];
  state.coupon = null;
  state.redeemedPoints = 0;
  state.page = "menu";
  persist();
}
export function setOutlet(outletId) {
  const match = findOutlet(outletId);
  if (!match) return false;
  state.brandId = match.brand.id;
  state.outletId = outletId;
  state.category = activeBrand().defaultCategory || "Popular";
  state.cart = [];
  state.coupon = null;
  persist();
  return true;
}
export function parseQr(value) {
  try {
    const url = new URL(value, location.origin),
      params = url.searchParams;
    if (!["http:", "https:"].includes(url.protocol)) return { ok: false };
    const route = readRoute(params);
    if (!route) return { ok: false };
    const table = route.table;
    if (!validTable(table)) return { ok: false };
    const suppliedOutlet = route.id,
      suppliedBrand = params.get("brand");
    const match = suppliedOutlet ? findOutlet(suppliedOutlet) : null;
    if (suppliedOutlet && !match) return { ok: false };
    const brand =
      match?.brand ||
      (suppliedBrand
        ? brands.find((b) => b.id === suppliedBrand)
        : activeBrand());
    if (!brand || (suppliedBrand && match && suppliedBrand !== brand.id))
      return { ok: false };
    const outlet =
      match?.outlet ||
      (brand.id === state.brandId ? activeOutlet() : brand.outlets[0]);
    if (
      state.cart.length &&
      (brand.id !== state.brandId ||
        outlet.id !== state.outletId ||
        state.orderType !== "dinein" ||
        table !== state.table)
    )
      return { ok: false, conflict: true };
    state.badLink = false;
    state.brandId = brand.id;
    state.outletId = outlet.id;
    state.checkout.slot = "asap";
    activate(outlet.id);
    state.table = table;
    state.orderType = "dinein";
    state.page = "menu";
    state.category = activeBrand().defaultCategory || "Popular";
    state.query = "";
    state.dietFilter = "";
    state.menuView = "all";
    persist();
    return { ok: true, brand: brand.name, outlet: outlet.name, table };
  } catch {
    return { ok: false };
  }
}
export function productPrice(product, options = state.selectedOptions) {
  let total = product.price;
  for (const group of product.options || []) {
    const selected = options[group.id] || [];
    for (const choiceId of selected) {
      const choice = group.choices.find((x) => x.id === choiceId);
      if (choice) total += choice.price || 0;
    }
  }
  return Math.round(total * 100) / 100;
}
export function validateOptions(product, options = state.selectedOptions) {
  for (const group of product.options || []) {
    const selected = options[group.id] || [];
    if (
      !Array.isArray(selected) ||
      new Set(selected).size !== selected.length ||
      selected.some((id) => !group.choices.some((c) => c.id === id))
    )
      return "Check the choices for " + group.title;
    if (group.required && selected.length < (group.min || 1))
      return `${group.title}: choose at least ${group.min || 1}`;
    if (selected.length < (group.min || 0))
      return `${group.title}: choose at least ${group.min}`;
    if (group.max && selected.length > group.max)
      return `${group.title}: choose up to ${group.max}`;
  }
  return "";
}
export function addLine(product, qty = 1, options = {}, note = "") {
  if (
    !product ||
    product.available === false ||
    !Number.isInteger(qty) ||
    qty < 1 ||
    qty > 99 ||
    state.cart.length >= 30
  )
    return {
      ok: false,
      error: "Choose an available item, up to 99 units per line and 30 lines.",
    };
  const err = validateOptions(product, options);
  if (err) return { ok: false, error: err };
  const brand = activeBrand();
  const line = {
    brandId: brand.id,
    productId: product.id,
    name: product.name,
    local: product.local,
    code: product.code,
    qty,
    unitPrice: productPrice(product, options),
    options: clone(options),
    note,
    category: product.category,
    image: product.image,
  };
  state.cart.push(line);
  persist();
  return { ok: true, line };
}
export function updateLine(index, patch) {
  if (!state.cart[index]) return;
  state.cart[index] = { ...state.cart[index], ...patch };
  if (state.cart[index].qty <= 0) state.cart.splice(index, 1);
  if (!state.cart.length) {
    state.coupon = null;
    state.redeemedPoints = 0;
  }
  persist();
}
export function removeLine(index) {
  state.cart.splice(index, 1);
  if (!state.cart.length) {
    state.coupon = null;
    state.redeemedPoints = 0;
  }
  persist();
}
export function cartSubtotal() {
  return (
    Math.round(
      state.cart.reduce((n, line) => n + line.qty * line.unitPrice, 0) * 100,
    ) / 100
  );
}
export function deliveryFee() {
  if (state.orderType !== "delivery" || !state.cart.length) return 0;
  if (state.coupon?.kind === "delivery") return 0;
  return cartSubtotal() >= appConfig.delivery.freeOver
    ? 0
    : appConfig.delivery.base;
}
export function couponDiscount() {
  if (!state.coupon) return 0;
  const sub = cartSubtotal();
  if (state.coupon.kind === "percent")
    return Math.round(sub * state.coupon.value) / 100;
  if (state.coupon.kind === "amount")
    return sub >= 25 ? Math.min(state.coupon.value, sub) : 0;
  return 0;
}
export function serviceFee() {
  return Math.round(cartSubtotal() * appConfig.serviceFee * 100) / 100;
}
// Demo points are worth one sen each. Cap redemption at RM10 and at the eligible food subtotal.
export function redeemablePoints() {
  if (state.genie?.enabled) return state.genie.quote?.points?.offer?.points || 0;
  return Math.max(
    0,
    Math.min(
      Math.floor(state.points),
      appConfig.rewards.redeemEvery,
      Math.round((cartSubtotal() - couponDiscount()) * 100),
    ),
  );
}
export function total() {
  if (state.genie?.enabled) {
    const quote = state.genie.quote;
    return ((state.redeemedPoints ? quote?.points?.offer?.totals : quote?.totals)?.total ?? 0) / 100;
  }
  return Math.max(
    0,
    Math.round(
      (cartSubtotal() +
        deliveryFee() +
        serviceFee() -
        couponDiscount() -
        state.redeemedPoints / 100) *
        100,
    ) / 100,
  );
}
export const config = () => {
  const fallback = settings[state.outletId];
  if (!state.genie?.enabled) return fallback;
  return { ...fallback, offers: [], methods: state.genie.catalogue?.methods || [] };
};
export function validity(code) {
  return dealReason(code, cartSubtotal(), state.orderType, config());
}
export function applyCoupon(value) {
  const code = String(value || "")
    .trim()
    .toUpperCase();
  const error = validity(code);
  if (error) return { ok: false, error };
  state.coupon = { ...appConfig.coupons[code], code };
  persist();
  return { ok: true, label: state.coupon.label };
}
export function adjust() {
  if (state.genie?.enabled) return false;
  activate(
    state.outletId,
    orderTime(state.orderType === "dinein" ? "asap" : state.checkout.slot),
  );
  let changed = false;
  for (const row of state.cart) {
    const p = getProduct(row.brandId, row.productId);
    if (p && productPrice(p, row.options) !== row.unitPrice) {
      row.unitPrice = productPrice(p, row.options);
      changed = true;
    }
  }
  if (
    state.coupon &&
    (validity(state.coupon.code) ||
      state.cart.some(
        (row) => getProduct(state.brandId, row.productId)?.available === false,
      ))
  ) {
    state.coupon = null;
    changed = true;
  }
  if (state.redeemedPoints) state.redeemedPoints = redeemablePoints();
  if (changed) persist();
  return changed;
}
export function issue() {
  if (state.badLink)
    return "Unknown store or table. Select an outlet or scan again.";
  if (state.genie?.enabled) {
    if (!state.genie.catalogue) return state.genie.error || "Loading menu…";
    if (!state.genie.catalogue.methods.includes(state.orderType))
      return "This order type is unavailable at this outlet.";
    for (const row of state.cart) {
      const item = menuProducts().find((product) => product.id === row.productId);
      if (!item || validateOptions(item, row.options))
        return "Review or remove " + row.name + " before continuing.";
    }
    return "";
  }
  if (!config().open) return "Orders are paused at this outlet.";
  if (!config().methods.includes(state.orderType))
    return "Choose another order method.";
  if (
    state.orderType !== "dinein" &&
    !canSchedule(activeOutlet(), state.orderType, state.checkout.slot)
  )
    return "That order time is no longer available. Choose a new time.";
  for (const row of state.cart) {
    const p = getProduct(state.brandId, row.productId);
    if (!p || row.brandId !== state.brandId || p.available === false)
      return row.name + " is unavailable. Remove it to continue.";
    if (validateOptions(p, row.options))
      return "Review your choices for " + p.name + ".";
  }
  return "";
}
export function toggleFavorite(productId) {
  const idx = state.favorites.indexOf(productId);
  if (idx < 0) state.favorites.push(productId);
  else state.favorites.splice(idx, 1);
  persist();
}
export function makeOrder(commit = true) {
  const order = {
    revision: config().revision,
    pointsUsed: state.redeemedPoints,
    id: `CMG-${Math.floor(100000 + Math.random() * 900000)}`,
    createdAt: new Date().toISOString(),
    brandId: state.brandId,
    brandName: activeBrand().name,
    outletId: state.outletId,
    outletName: activeOutlet().name,
    orderType: state.orderType,
    table: state.table,
    partySize: state.partySize,
    items: clone(state.cart),
    subtotal: cartSubtotal(),
    discount: couponDiscount(),
    fee: deliveryFee() + serviceFee(),
    total: total(),
    payment: state.checkout.payment,
    status: "received",
    eta: Math.max(
      activeOutlet().prep + (state.orderType === "delivery" ? 20 : 0),
      Math.ceil(
        ((scheduledTimestamp(state.checkout.slot) ?? Date.now()) - Date.now()) /
          60000,
      ),
    ),
    customer: clone(state.checkout),
    coupon: state.coupon?.code || null,
  };
  if (commit) finish(order);
  return order;
}
export function finish(order) {
  state.orders.unshift(order);
  if (!order.genie)
    state.points =
      Math.max(0, state.points - order.pointsUsed) +
      Math.floor(order.total * appConfig.rewards.pointsPerRm);
  state.cart = [];
  state.coupon = null;
  state.redeemedPoints = 0;
  state.activeOrderId = order.id;
  state.page = "tracking";
  state.modal = null;
  state.checkout = { ...state.checkout, orderNote: "", slot: "asap" };
  persist();
  return order;
}
export function reorder(order) {
  if (!order || order.brandId !== state.brandId) return false;
  for (const old of order.items) {
    const product = getProduct(order.brandId, old.productId);
    if (
      product &&
      product.available !== false &&
      !validateOptions(product, old.options)
    )
      state.cart.push({
        ...old,
        unitPrice: productPrice(product, old.options || {}),
        qty: old.qty,
      });
  }
  persist();
  return true;
}
export function currentOrder() {
  return (
    state.orders.find((x) => x.id === state.activeOrderId) ||
    state.orders[0] ||
    null
  );
}
export function t(key) {
  const en = {
    home: "Home",
    menu: "Menu",
    orders: "My orders",
    rewards: "Rewards",
    profile: "Profile",
    scan: "Scan QR",
    search: "Search menu",
    popular: "Popular right now",
    all: "All items",
    dinein: "Dine in",
    pickup: "Pick-up",
    delivery: "Delivery",
    cart: "Your order",
    empty: "Your basket is waiting",
    continue: "Continue to checkout",
    subtotal: "Subtotal",
    total: "Total",
    categories: "Explore the menu",
    location: "Choose an outlet",
  };
  const zh = {
    home: "首页",
    menu: "菜单",
    orders: "我的订单",
    rewards: "奖励",
    profile: "个人资料",
    scan: "扫描二维码",
    search: "搜索菜单",
    popular: "人气推荐",
    all: "全部菜品",
    dinein: "堂食",
    pickup: "自取",
    delivery: "外送",
    cart: "您的订单",
    empty: "购物篮还是空的",
    continue: "继续结账",
    subtotal: "小计",
    total: "总计",
    categories: "浏览菜单",
    location: "选择门店",
  };
  return (state.language === "zh" ? zh : en)[key] || key;
}
