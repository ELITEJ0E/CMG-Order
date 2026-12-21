import { bindDateTimeSheet, dateTimeSheet } from "./date-time.ts";
import { canSchedule, scheduleLabel, scheduleOptions } from "./schedule.js";
import { arrowLabel, closeControl, controlIcon } from "./controls.ts";
import { animateSheet, bottomSheet } from "./bottom-sheet.ts";
import { bindPickers } from "./picker.ts";
import {
  applyBrandTheme,
  collectionTime,
  loadPublishedThemes,
  refreshPublishedTheme,
  orderMode,
} from "./beely.js";
const scrollMemory = new Map();
const kitchenMessages = new Map();
import { menu, card, results } from "./menu.ts";
import { settings, activate, orderTime } from "./catalog.js";
import { offers, filters, repeat, reorderInfo } from "./sheets.js";
import { adjust, config, issue, finish } from "./store.js";
import { kitchenRequest } from "./kitchen-client.js";
import { genieCart, genieRequest, publishedMenu } from "./genie.js";
let submitting = false,
  pendingOrder = null;
import { openVoice } from "./voice-ui.js";
import { demoId, publishOrder, kitchenStatus } from "./kitchen-client.js";
import { appConfig, brands, foodImage, getBrand, getProduct } from "./data.js";
import {
  activeBrand,
  activeOutlet,
  addLine,
  applyCoupon,
  cartSubtotal,
  currentOrder,
  deliveryFee,
  makeOrder,
  menuProducts,
  parseQr,
  persist,
  productPrice,
  redeemablePoints,
  removeLine,
  reorder,
  serviceFee,
  state,
  t,
  toggleFavorite,
  total,
  updateLine,
  validateOptions,
} from "./store.js";

const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
const esc = (value) =>
  String(value ?? "").replace(
    /[&<>"']/g,
    (ch) =>
      ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[
        ch
      ],
  );
const money = (value) =>
  new Intl.NumberFormat("en-MY", { style: "currency", currency: "MYR" }).format(
    Number(value) || 0,
  );
const itemById = (id) => menuProducts().find((product) => product.id === id);
const app = $("#app");
let genieMode;
let genieMenuRequest = 0;
let quoteKey;
let challenge;
let authBusy = false;

async function refreshGenieMenu() {
  if (!genieMode?.enabled || state.genie?.outlet === state.outletId) return;
  const outlet = state.outletId;
  const request = ++genieMenuRequest;
  state.genie = { enabled: true, outlet };
  quoteKey = null;
  challenge = null;
  if (!genieMode.outlets.includes(outlet)) {
    state.genie.error = "This outlet has no published Genie connection.";
    return;
  }
  try {
    const [business, menu] = await Promise.all([
      genieRequest(outlet, "business"),
      genieRequest(outlet, "menu"),
    ]);
    if (request !== genieMenuRequest || state.outletId !== outlet) return;
    state.genie.catalogue = publishedMenu(business.data, menu.data, genieMode.dummyPayment);
    state.coupon = null;
    state.redeemedPoints = 0;
    state.checkout.slot = "asap";
    if (!activeBrand().categories.includes(state.category)) state.category = "Popular";
    render();
    if (state.genie.catalogue.customers) await refreshGenieMember();
  } catch (error) {
    if (request !== genieMenuRequest || state.outletId !== outlet) return;
    state.genie.error = error.message;
    render();
  }
}

async function refreshGenieMember() {
  const live = state.genie;
  try {
    const data = await genieRequest(state.outletId, "standing");
    if (state.genie !== live) return;
    live.member = data.member;
  } catch (error) {
    if (state.genie !== live || error.status !== 401) return;
    live.member = null;
  }
  quoteKey = null;
  render();
}

async function refreshGenieQuote() {
  const live = state.genie;
  if (!live?.catalogue || state.modal !== "checkout" || !state.cart.length || issue())
    return;
  const cart = genieCart();
  const key = JSON.stringify([state.outletId, live.member?.member_id, cart]);
  if (quoteKey === key) return;
  quoteKey = key;
  live.quote = null;
  live.quoteError = null;
  try {
    const { data } = await genieRequest(state.outletId, "quote", cart);
    if (state.genie !== live || quoteKey !== key) return;
    live.quote = data;
    state.redeemedPoints = state.redeemedPoints ? data.points?.offer?.points || 0 : 0;
  } catch (error) {
    if (state.genie !== live || quoteKey !== key) return;
    live.quoteError = error.message;
  }
  if (state.modal === "checkout") render();
}

const paths = {
  sliders:
    '<path d="M3 7h4m4 0h10M3 17h10m4 0h4"/><circle cx="9" cy="7" r="2"/><circle cx="15" cy="17" r="2"/>',
  ticket:
    '<path d="M3 5h18v5a2 2 0 0 0 0 4v5H3v-5a2 2 0 0 0 0-4V5zM9 5v3m0 3v2m0 3v3"/>',
  home: '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
  menu: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
  scan: '<path d="M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M20 17v2a1 1 0 0 1-1 1h-2M7 20H5a1 1 0 0 1-1-1v-2M7 8h3v3H7zM14 8h3v3h-3zM7 14h3v3H7zM14 14h3v3h-3z"/>',
  orders:
    '<path d="M6 3h12a2 2 0 0 1 2 2v15H4V5a2 2 0 0 1 2-2z"/><path d="M8 8h8M8 12h8M8 16h5"/>',
  rewards:
    '<path d="m12 3 2.4 5.1 5.6.8-4 3.9.9 5.6-4.9-2.7-4.9 2.7.9-5.6-4-3.9 5.6-.8z"/>',
  profile: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
  heart:
    '<path d="M20.8 8.9c0 4.6-8.8 10-8.8 10S3.2 13.5 3.2 8.9A4.2 4.2 0 0 1 12 6.7a4.2 4.2 0 0 1 8.8 2.2z"/>',
  search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
  pin: '<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0z"/><circle cx="12" cy="10" r="2.5"/>',
  clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
  star: '<path d="m12 3 2.7 5.5 6.1.9-4.4 4.3 1 6-5.4-2.9-5.4 2.9 1-6-4.4-4.3 6.1-.9z"/>',
  bag: '<path d="M5 8h14l-1 13H6L5 8z"/><path d="M9 9V6a3 3 0 0 1 6 0v3"/>',
  help: '<circle cx="12" cy="12" r="9"/><path d="M9.6 9a2.5 2.5 0 1 1 4.4 1.6c-.9.9-2 1.2-2 2.9M12 17.2h.01"/>',
  leaf: '<path d="M20 4c-7 0-14 3-14 10a6 6 0 0 0 6 6c7 0 10-7 8-16z"/><path d="M4 20c3-5 7-8 12-10"/>',
  close: '<path d="m18 6-12 12M6 6l12 12"/>',
  arrow: '<path d="M5 12h14M13 6l6 6-6 6"/>',
  cart: '<path d="M3 4h2l2.5 12h10.8L21 8H6"/><circle cx="10" cy="20" r="1"/><circle cx="18" cy="20" r="1"/>',
  filter:
    '<path d="M4 7h16M7 12h10M10 17h4"/><circle cx="8" cy="7" r="1.5"/><circle cx="15" cy="12" r="1.5"/>',
  check: '<path d="m5 12 4 4L19 6"/>',
  sparkle:
    '<path d="m12 3 1.7 5.3L19 10l-5.3 1.7L12 17l-1.7-5.3L5 10l5.3-1.7zM19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z"/>',
  location:
    '<path d="M12 21s7-5.2 7-12a7 7 0 1 0-14 0c0 6.8 7 12 7 12z"/><circle cx="12" cy="9" r="2"/>',
};
function icon(name, size = 18) {
  return `<svg class="icon" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths[name] || paths.sparkle}</svg>`;
}
function go(page) {
  const key = state.outletId;
  if (state.page === "menu")
    scrollMemory.set(key, {
      y: scrollY,
      left: $(".cat-line")?.scrollLeft,
      category: state.category,
    });
  transitionPage(() => {
    state.page = page;
    state.modal = null;
    state.searchOpen = false;
    stopCamera();
    render();
    const saved = page === "menu" && scrollMemory.get(key);
    if (saved && saved.category === state.category) {
      if ($(".cat-line")) $(".cat-line").scrollLeft = saved.left || 0;
      window.scrollTo({ top: saved.y, behavior: "instant" });
    } else window.scrollTo({ top: 0, behavior: "instant" });
  });
}
function transitionPage(update) {
  const reduce = matchMedia("(prefers-reduced-motion: reduce)").matches;
  if (!reduce && typeof document.startViewTransition === "function") {
    try {
      document.startViewTransition(update);
      return;
    } catch {
      // Continue with the mounted-element animation when a transition is already active.
    }
  }
  update();
  if (reduce) return;
  const screen = $(".beely-app, .page-shell");
  if (!screen) return;
  screen.animate(
    [
      { opacity: 0.82, transform: "translateX(14px)" },
      { opacity: 1, transform: "translateX(0)" },
    ],
    { duration: 260, easing: "cubic-bezier(.22,.8,.24,1)" },
  );
}
function syncQrUrl() {
  const params = new URLSearchParams({
    storeID: state.outletId,
    storeName: activeOutlet().name,
  });
  if (state.orderType === "dinein") params.set("tableNo", String(state.table));
  history.replaceState(history.state, "", "/menu/?" + params);
}
function toast(message) {
  const node = $("#toast");
  node.textContent = message;
  node.classList.add("show");
  clearTimeout(toast.timer);
  toast.timer = setTimeout(() => node.classList.remove("show"), 2300);
}
function topbar() {
  const brand = activeBrand();
  return `<header class="topbar"><button class="logo" data-action="page" data-page="home"><i>CMG</i><span class="logo-title">Order</span></button><span class="top-divider"></span><button class="brand-switch" data-action="brands"><span class="brand-avatar" style="background:${brand.id === "yitcha" ? "#553b30" : brand.id === "firebird" ? "#833e2e" : "#547352"}">${esc(brand.initial)}</span><span><strong>${esc(brand.name)}</strong><small>${esc(activeOutlet().name)} <span class="caret">⌄</span></small></span></button><span class="top-spacer"></span><nav class="topnav">${[
    ["home", "home"],
    ["menu", "menu"],
    ["orders", "orders"],
    ["rewards", "rewards"],
  ]
    .map(
      ([page, label]) =>
        `<button data-action="page" data-page="${page}" class="${state.page === page ? "active" : ""}">${esc(t(label))}</button>`,
    )
    .join(
      "",
    )}</nav><div class="top-actions"><button class="scan-button" data-action="scan">${icon("scan", 15)}<span>${esc(t("scan"))}</span></button><button class="language-switch" data-action="language">${state.language === "en" ? "EN" : "中"}⌄</button><button class="user-button" data-action="page" data-page="profile" aria-label="Open profile">${esc(
    (state.customer.name || "Guest")
      .split(/\s+/)
      .map((x) => x[0])
      .join("")
      .slice(0, 2)
      .toUpperCase(),
  )}</button></div></header>`;
}

function mobileNav() {
  return `<nav class="mobile-nav" aria-label="Main navigation">${[
    ["home", "home"],
    ["menu", "menu"],
    ["orders", "orders"],
    ["rewards", "rewards"],
    ["profile", "profile"],
  ]
    .map(
      ([page, ico]) =>
        `<button class="${state.page === page ? "active" : ""}" data-action="page" data-page="${page}">${icon(ico, 17)}<span>${esc(t(page))}</span></button>`,
    )
    .join("")}</nav>`;
}
function orderContext() {
  const type = state.orderType,
    table = state.table;
  return `<div class="crumb-row"><span class="breadcrumb">CMG Order <span>·</span> ${esc(activeBrand().name)} <span>·</span> ${esc(activeOutlet().name)}</span><div class="crumb-actions"><span class="open-label"><i class="open-dot"></i> ${config().open ? "Taking orders" : "Paused"} · ${esc(activeOutlet().hours)}</span><button class="table-chip" data-action="order-settings" aria-haspopup="dialog">${type === "dinein" ? `${icon("scan", 13)} Table ${table} · ${state.partySize} pax` : type === "pickup" ? `${icon("bag", 13)} ${esc(scheduleLabel(state.checkout.slot))}` : `${icon("pin", 13)} ${esc(scheduleLabel(state.checkout.slot))}`} <span class="caret">⌄</span></button></div></div>`;
}
function homeView() {
  const brand = activeBrand(),
    recent = state.orders.slice(0, 1);
  return `${orderContext()}<section class="hero" style="--hero-image:url('${brand.heroImage}')"><div class="hero-copy"><div class="eyebrow">${esc(brand.cuisine)} · ${esc(activeOutlet().name)}</div><h1>${esc(brand.heroTitle)}</h1><p>${esc(brand.heroText)}</p><div class="hero-bottom"><button class="button-white" data-action="page" data-page="menu">Explore the menu ${icon("arrow", 13)}</button><span class="hero-note">${icon("clock", 13)} &nbsp; ${activeOutlet().prep} min average</span></div></div>${config().offers.includes("CMG10") ? '<button class="hero-promo" style="border:0" data-action="offers"><b>10% off</b> · CMG10</button>' : ""}</section><div class="section-head"><div><h2>Choose a restaurant</h2><p>Browse all three menus.</p></div><button class="quiet-button" data-action="brands">All brands ${icon("arrow", 12)}</button></div><div class="brand-grid">${brands.map(restaurantCard).join("")}</div>${recent.length ? `<div class="section-head" style="margin-top:23px"><div><h2>Pick up where you left off</h2><p>Your latest order is ready to reorder.</p></div><button class="quiet-button" data-action="page" data-page="orders">Order history</button></div>${historyCard(recent[0], 0)}` : `<div class="section-head" style="margin-top:23px"><div><h2>Find your next favourite</h2><p>Browse today’s picks at ${esc(brand.short)}.</p></div></div>${renderFoodGrid(brand.products.filter((x) => x.popular).slice(0, 4))}`}`;
}
function restaurantCard(brand) {
  const outlet = brand.outlets[0];
  return `<button class="restaurant-card" data-action="choose-brand" data-brand="${brand.id}"><span class="restaurant-photo" style="display:block;background-image:url('${brand.heroImage}')"><span class="restaurant-logo">${esc(brand.initial)}</span></span><span class="restaurant-info" style="display:block;text-align:left"><strong>${esc(brand.name)}</strong><small>${esc(brand.cuisine)}</small><span class="restaurant-meta">${icon("pin", 11)} ${esc(outlet.name)} · ${outlet.prep} min</span></span></button>`;
}
function menuView() {
  return menu(renderFoodGrid, icon, currentLogo);
}

function renderFoodGrid(items) {
  if (!items.length)
    return `<div class="empty-state"><strong>${state.menuView === "favorites" ? "No favourites saved yet" : "No dishes found"}</strong><p>${state.menuView === "favorites" ? "Tap the heart on any dish to keep it close." : "Try a different search or browse another category."}</p><button class="secondary-button" data-action="clear-filters">Clear filters</button></div>`;
  return `<div class="food-grid">${items.map(foodCard).join("")}</div>`;
}
function foodCard(product) {
  return card(product, icon, money);
}
function cartPanel({ embedded = false } = {}) {
  const count = state.cart.reduce((n, line) => n + line.qty, 0),
    sub = cartSubtotal();
  if (state.genie?.enabled)
    return `<section class="cart-card"><header class="cart-header"><h2>Your order</h2><span class="cart-count">${count} items</span></header>
      <div class="cart-content">${state.cart.map(cartLine).join("") || "<p>Your cart is empty.</p>"}</div>
      <div class="totals"><div class="total-row"><span>Subtotal</span><b>${money(sub)}</b></div></div>
      <button class="checkout-button" data-action="checkout" ${!count || issue() ? "disabled" : ""}>Checkout</button></section>`;
  return `<section class="cart-card"><header class="cart-header"><div><h2>${icon("bag", 21)} ${esc(t("cart"))}</h2><p>${esc(activeBrand().name)} · ${state.orderType === "dinein" ? `Table ${state.table}` : state.orderType === "pickup" ? "Takeaway" : "Delivery"}</p></div><span class="cart-count">${count} item${count === 1 ? "" : "s"}</span></header>${state.cart.length ? `<div class="cart-content">${state.cart.map(cartLine).join("")}</div>` : `<div class="cart-empty"><span class="empty-mark">${icon("bag", 23)}</span><strong>${esc(t("empty"))}</strong><p>Add a dish from the menu<br>to start your order.</p></div>`}<div class="coupon"><button class="browse-offers" data-action="offers">${icon("ticket", 17)} View vouchers <span>›</span></button>${state.coupon ? `<div class="coupon-applied"><span>${icon("check", 13)} ${esc(state.coupon.code)} · ${esc(state.coupon.label)}</span><button class="text-action" data-action="remove-coupon">Remove</button></div>` : `<form class="coupon-form" data-form="coupon"><input name="code" aria-label="Promo code" placeholder="Promo or voucher code"><button>APPLY</button></form>`}</div><div class="totals"><div class="total-row"><span>${esc(t("subtotal"))}</span><b>${money(sub)}</b></div>${state.coupon && state.coupon.kind !== "delivery" ? `<div class="total-row"><span>${esc(state.coupon.label)}</span><b class="red">− ${money(Math.min(sub, discountForDisplay()))}</b></div>` : ""}${state.redeemedPoints ? `<div class="total-row"><span>Rewards redeemed</span><b class="red">− ${money(state.redeemedPoints / 100)}</b></div>` : ""}<div class="total-row"><span>${state.orderType === "delivery" ? "Delivery fee" : "Service fee"}</span><b>${state.orderType === "delivery" ? (deliveryFee() === 0 ? "Free" : money(deliveryFee())) : serviceFee() ? money(serviceFee()) : "—"}</b></div><div class="total-row final"><span>${esc(t("total"))}</span><b>${money(total())}</b></div></div>${issue() ? `<p class="inline-error">${esc(issue())}</p>` : ""}<button class="checkout-button" data-action="checkout" ${!count || issue() ? "disabled" : ""}>${count ? `${esc(t("continue"))} · ${money(total())}` : "Add items to continue"}</button><div class="payment-note">${icon("check", 11)} &nbsp; You’ll review everything before placing the order</div></section><div class="points-nudge"><span class="points-symbol">${icon("sparkle", 15)}</span><span><b>Earn CMG Rewards</b><small>${Math.floor(total() * appConfig.rewards.pointsPerRm)} points on this order</small></span></div>`;
}
function discountForDisplay() {
  if (!state.coupon) return 0;
  if (state.coupon.kind === "percent")
    return Math.round(cartSubtotal() * state.coupon.value) / 100;
  if (state.coupon.kind === "amount")
    return cartSubtotal() >= 25
      ? Math.min(state.coupon.value, cartSubtotal())
      : 0;
  return 0;
}
function optionSummary(product, options) {
  return (product.options || [])
    .flatMap((group) =>
      (options[group.id] || []).map((id) => {
        const choice = group.choices.find((x) => x.id === id);
        return choice?.name;
      }),
    )
    .filter(Boolean)
    .join(" · ");
}
function cartLine(line, index) {
  const product = itemById(line.productId) || getProduct(line.brandId, line.productId);
  return `<div class="cart-line"><img alt="" src="${product ? foodImage(product.image) : ""}"><div><p class="line-name">${esc(line.name)}</p><div class="line-detail">${esc(product ? optionSummary(product, line.options) : "")}${line.note ? ` · Note: ${esc(line.note)}` : ""}</div><div class="line-controls"><button data-action="line-qty" data-index="${index}" data-delta="-1" aria-label="Remove one">−</button><span style="font-size:9px;font-weight:900">${line.qty}</span><button data-action="line-qty" data-index="${index}" data-delta="1" aria-label="Add one">+</button><button class="edit-small" data-action="edit-line" data-index="${index}">Edit</button><button class="edit-small" data-action="remove-line" data-index="${index}">Remove</button></div></div><span class="line-price">${money(line.qty * line.unitPrice)}</span></div>`;
}
function checkoutLine(line, index) {
  const product = itemById(line.productId) || getProduct(line.brandId, line.productId);
  const details = [
    product ? optionSummary(product, line.options) : "",
    line.note,
  ]
    .filter(Boolean)
    .join(" · ");
  return `<article class="beely-checkout-line">
    <img alt="" src="${foodImage(product?.image)}">
    <div class="beely-line-info">
      <b>${esc(line.name)}</b>
      ${details ? `<small>${esc(details)}</small>` : ""}
    </div>
    <div class="beely-line-end"><b>${money(line.qty * line.unitPrice)}</b>
      <div class="beely-stepper" aria-label="Quantity for ${esc(line.name)}">
        <button data-action="line-qty" data-index="${index}" data-delta="-1" aria-label="${line.qty === 1 ? "Remove" : "Decrease quantity of"} ${esc(line.name)}">−</button>
        <span aria-live="polite">${line.qty}</span>
        <button data-action="line-qty" data-index="${index}" data-delta="1" aria-label="Increase quantity of ${esc(line.name)}">+</button>
      </div>
      <button class="beely-link" data-action="edit-line" data-index="${index}" aria-label="Edit ${esc(line.name)}">Edit</button>
    </div>
  </article>`;
}
function checkoutRewards() {
  if (state.genie?.enabled) {
    const { catalogue, member, quote } = state.genie;
    if (!catalogue?.customers) return "";
    if (!member)
      return '<section><h3>Rewards</h3><button class="beely-link" data-action="genie-account">Sign in to earn points</button></section>';
    const offer = quote?.points?.offer;
    const name = esc(member.points_name?.many || "points");
    return `<section><h3>Rewards</h3><p>${member.points_available} ${name} available</p>
      ${offer ? `<button class="beely-rewards" role="switch" aria-checked="${!!state.redeemedPoints}" data-action="redeem-points">Use ${offer.points} ${name} for ${money(offer.discount / 100)} off</button>` : ""}
      <button class="beely-link" data-action="genie-logout">Sign out</button></section>`;
  }
  const name = esc(activeBrand().pointsName || "points");
  const value = redeemablePoints();
  const applied = state.redeemedPoints;
  const balance = applied ? state.points - applied : state.points;
  return `<section aria-labelledby="checkout-rewards-title">
    <div class="beely-checkout-heading"><h3 id="checkout-rewards-title">Rewards</h3></div>
    <button type="button" class="beely-rewards beely-rewards-toggle" data-action="redeem-points" role="switch"
      aria-checked="${!!applied}" aria-label="Use rewards" aria-describedby="reward-details" ${value ? "" : "disabled"}>
      <span aria-hidden="true" class="beely-coin">✦</span>
      <span class="beely-rewards-copy"><b>${balance.toLocaleString("en-MY")} ${name}</b>
        <small id="reward-details">${applied ? `${money(applied / 100)} applied` : value ? `Use ${value.toLocaleString("en-MY")} points for ${money(value / 100)} off` : "No points available for this order"}</small></span>
      <span class="beely-switch" aria-hidden="true"></span>
    </button>
    <p class="beely-earn">You will get <b>${Math.floor(cartSubtotal() * appConfig.rewards.pointsPerRm)} ${name}</b> from this order (estimated).</p>
  </section>`;
}
function ordersView() {
  return `${orderContext()}<section class="view-panel"><div class="page-head"><div><h1>My orders</h1><p class="view-intro">Your receipts, current orders and easy reorders.</p></div><button class="secondary-button" data-action="page" data-page="menu">Browse menu</button></div>${state.orders.length ? `<div class="history-list">${state.orders.map(historyCard).join("")}</div>` : `<div class="empty-state"><strong>Your next favourite is waiting.</strong><p>Orders you place on this device will appear here.</p><button class="primary-button" data-action="page" data-page="menu">Explore restaurants</button></div>`}</section>`;
}
function historyCard(order, index) {
  return `<article class="history-item"><div><strong>${esc(order.brandName)} · ${esc(order.id)}</strong><small>${new Date(order.createdAt).toLocaleString("en-MY", { dateStyle: "medium", timeStyle: "short" })} · ${order.items.length} line${order.items.length === 1 ? "" : "s"} · ${money(order.total)}</small><small>${esc(order.items.map((x) => `${x.qty} × ${x.name}`).join(", "))}</small></div><button class="secondary-button" data-action="track" data-index="${index}">Track · ${esc(order.status)} ›</button><button class="secondary-button" data-action="reorder" data-index="${index}">Order again</button></article>`;
}
function rewardsView() {
  if (state.genie?.enabled)
    return `${orderContext()}<section class="view-panel"><h1>Rewards</h1>${state.genie.catalogue?.customers
      ? checkoutRewards()
      : "<p>Rewards are unavailable at this outlet.</p>"}</section>`;
  const target = appConfig.rewards.redeemEvery,
    canRedeem = state.points >= target;
  return `${orderContext()}<section class="view-panel"><h1>Rewards that feel good.</h1><p class="view-intro">Earn points when you order from any participating CMG brand.</p><div class="rewards-banner"><div><h2>CMG Rewards</h2><p>${state.points < target ? `${target - state.points} more points to redeem RM${appConfig.rewards.redeemValue}.` : "You have enough points for a reward."}</p></div><div class="points-total">${state.points} <span style="font-size:12px">pts</span></div></div><div class="section-head" style="margin-top:22px"><div><h2>Use your points</h2><p>Redeem at checkout on your next order.</p></div></div><div class="reward-tile"><div><strong>RM${appConfig.rewards.redeemValue} off your basket</strong><small>${target} points · Applies at checkout</small></div><button class="secondary-button ${canRedeem ? "red" : ""}" data-action="redeem-points" ${!canRedeem ? "disabled" : ""}>${state.redeemedPoints ? "Added" : "Redeem"}</button></div><div class="reward-tile"><div><strong>Outlet vouchers</strong><small>Check offers for your current basket</small></div><button class="secondary-button" data-action="offers">View offers</button></div></section>`;
}
function profileView() {
  if (state.genie?.enabled) {
    const member = state.genie.member;
    return `${orderContext()}<section class="view-panel"><h1>Your profile</h1>${member
      ? `<p>${esc(member.first_name || "Member")}${member.tier ? " · " + esc(member.tier) : ""}</p><button class="secondary-button" data-action="genie-logout">Sign out</button>`
      : state.genie.catalogue?.customers
        ? '<button class="secondary-button" data-action="genie-account">Sign in</button>'
        : "<p>Guest ordering</p>"}</section>`;
  }
  const c = state.customer;
  return `${orderContext()}<section class="view-panel"><div class="section-head" style="margin:0 0 4px"><div><h1>Your profile</h1><p class="view-intro">Your details stay on this device in the demo. Guest checkout is always available.</p></div><button class="secondary-button" data-action="account">Edit guest profile</button></div><div class="profile-card"><div class="section-head" style="margin:0 0 14px"><div><h2>Contact details</h2><p>Use these to make checkout quicker.</p></div><span class="status-pill">Guest account</span></div><form data-form="profile" class="form-grid"><div class="form-field"><label for="profile-name">Name</label><input id="profile-name" name="name" value="${esc(c.name)}" placeholder="Your name" autocomplete="name"></div><div class="form-field"><label for="profile-phone">Mobile number</label><input id="profile-phone" name="phone" value="${esc(c.phone)}" placeholder="+60 12 345 6789" autocomplete="tel"></div><div class="form-field full"><label for="profile-email">Email (optional)</label><input id="profile-email" name="email" type="email" value="${esc(c.email)}" placeholder="you@example.com" autocomplete="email"></div><div class="form-field full"><label for="profile-address">Default delivery address</label><input id="profile-address" name="address" value="${esc(c.address)}" placeholder="Building, street and area" autocomplete="street-address"></div><div class="form-field full"><button class="primary-button" style="justify-self:start">Save details</button></div></form></div><div class="settings-card" style="margin-top:13px"><div class="reward-tile"><div><strong>Language</strong><small>Choose the menu display language.</small></div><button class="secondary-button" data-action="language">${state.language === "en" ? "English" : "中文"}</button></div><div class="reward-tile"><div><strong>CMG Rewards balance</strong><small>Points earned across your recent demo orders.</small></div><b style="font-size:11px">${state.points} pts</b></div></div><div style="margin-top:13px"><button class="text-action" data-action="reset-demo">Reset demo data</button></div></section>`;
}
function trackingView() {
  const order = currentOrder();
  if (order?.genie)
    return `<article class="beely-confirm">
      <header class="beely-nav"><button data-action="page" data-page="menu" aria-label="Back to menu">${controlIcon("back")}</button><strong>Order received</strong><span></span></header>
      <div class="beely-confirm-hero"><h1>Order #${esc(order.genie.number)}</h1><span aria-hidden="true">✓</span></div>
      <p>${order.genie.paid ? "Payment recorded." : "Payment is due at the counter."}</p>
      <section><h2>${esc(order.outletName)}</h2><p>${order.orderType === "dinein" ? `Table ${order.table}` : "Collect at the counter."}</p></section>
      <section class="beely-order-summary">
      ${order.items.map((line) => `<div class="beely-summary-row"><span>${line.qty} × ${esc(line.name)}</span><b>${money(line.qty * line.unitPrice)}</b></div>`).join("")}
      ${summaryRows(order.subtotal, 0, order.genie.totals.points_discount, order.fee, order.total, "Order total")}
      <button class="beely-link" data-action="print-summary">Print order summary</button></section>
      <button class="beely-primary" data-action="page" data-page="menu">Order more</button></article>`;
  if (!order)
    return `<section class="view-panel"><h1>No active order</h1><p class="view-intro">Place a demo order to see its live progress here.</p><button class="primary-button" data-action="page" data-page="menu">Browse menu</button></section>`;
  const stage = [
    "received",
    "confirmed",
    "preparing",
    "ready",
    "completed",
  ].indexOf(order.status);
  const step = stage >= 3 ? 2 : stage >= 2 ? 1 : 0;
  const pickup = order.orderType === "pickup";
  const fulfilment =
    order.orderType === "dinein"
      ? `Serve at table ${order.table}`
      : pickup
        ? "Collect your order at the counter."
        : "Deliver to your address";
  const stages = [
    "Confirmed",
    "Preparing",
    pickup
      ? "Ready to pick up"
      : order.orderType === "delivery"
        ? "Ready for dispatch"
        : "Food ready",
  ];
  return `<article class="beely-confirm">
    <header class="beely-nav"><button data-action="page" data-page="menu" aria-label="Back to menu">${controlIcon("back")}</button>
      <strong>Order confirmed</strong><button data-action="help" aria-label="Help">?</button></header>
    <div class="beely-confirm-hero"><h1>Your order is confirmed</h1><span aria-hidden="true">✓</span></div>
    <p class="beely-confirm-lede">${pickup ? "Follow your order here until it’s ready to pick up." : "Follow your order here as the kitchen prepares it."}</p>
    <section><small>${pickup ? "Takeaway time" : orderMode(order.orderType) + " time"}</small><h2>${collectionTime(order)}</h2>
      <ol class="beely-progress" style="--progress: ${step * 50}%" aria-label="Kitchen status">
        ${stages.map((label, index) => `<li class="${index <= step ? "reached" : ""}" ${index === step ? 'aria-current="step"' : ""}><span>${label}</span></li>`).join("")}
      </ol><p role="status">${stage === 4 ? "Order completed" : stages[step]}</p>
      ${order.demoPayment ? `<small>Simulated order progress</small>` : `<button class="beely-link" data-action="refresh-kitchen">Refresh status</button>`}
    </section>
    <section><small>${pickup ? "Collect from" : "Outlet"}</small><h2>${esc(order.brandName)}</h2><p>${esc(order.outletName)}</p><small>${esc(fulfilment)}</small></section>
    <section class="beely-order-summary"><div class="beely-receipt-heading"><h2>Order #${esc(order.id)}</h2><small>(${order.items.reduce((n,l)=>n+l.qty,0)} items)</small></div>
      ${order.items.map((line) => `<div class="beely-summary-row"><span><span class="beely-receipt-qty">${line.qty}×</span><span class="beely-receipt-name">${esc(line.name)}<small>${esc(optionSummary(getProduct(line.brandId, line.productId) || { options: [] }, line.options || {}))}</small></span></span><b>${money(line.qty * line.unitPrice)}</b></div>`).join("")}
      <div class="beely-receipt-payment"><div class="beely-summary-row"><span><strong>${esc(order.payment === "ewallet" ? "E-wallet" : order.payment === "card" ? "Credit or debit card" : order.payment || "Demo payment")}</strong><small>Simulated payment successful</small></span><b>Demo paid</b></div>${summaryRows(order.subtotal, order.discount, order.demoPayment ? Math.round(order.pointsDiscount * 100) : order.pointsUsed, order.deliveryCharge ?? order.fee, order.total, "Total paid", order.tax || 0, order.serviceCharge || 0, order.items.reduce((n,l)=>n+l.qty,0))}</div>
      <small>Demo order summary · No payment charged</small>
      <button class="beely-link" data-action="print-summary">Print order summary</button>
    </section>
    <section class="beely-earned">You have earned <b>${Math.floor(order.total * appConfig.rewards.pointsPerRm)} points</b> from this demo order.</section>
    <button class="beely-primary" data-action="page" data-page="menu">Order more</button>
  </article>`;
}

function mainView() {
  switch (state.page) {
    case "menu":
      return menuView();
    case "orders":
      return ordersView();
    case "rewards":
      return rewardsView();
    case "profile":
      return profileView();
    case "tracking":
      return trackingView();
    default:
      return homeView();
  }
}
let currentLogo = "";
let lastThemeBrand;
function syncPublishedTheme() {
  const brand = state.brandId;
  refreshPublishedTheme(brand).then((changed) => {
    if (!changed || state.brandId !== brand) return;
    currentLogo = applyBrandTheme(config()?.theme);
    const logo = $(".beely-logo");
    if (logo) {
      const image = new Image();
      image.alt = "";
      image.src = currentLogo;
      if (currentLogo) logo.replaceChildren(image);
    }
  });
}
function renderContent() {
  try {
    currentLogo = applyBrandTheme(config()?.theme);
    if (lastThemeBrand !== state.brandId) {
      lastThemeBrand = state.brandId;
      syncPublishedTheme();
    }
    const beely = ["menu", "tracking"].includes(state.page);
    const quantity = state.cart.reduce((sum, line) => sum + line.qty, 0);
    app.classList.toggle("beely", beely);
    const markup = beely
      ? `<main class="beely-app">${mainView()}</main>${
          state.page === "menu" && quantity
            ? `<div class="beely-bar"><span class="beely-count">${quantity}</span><span>${quantity} ${quantity === 1 ? "item" : "items"} in cart<b>${state.genie?.enabled ? money(cartSubtotal()) : money(total())}</b></span>
          <button class="beely-primary" data-action="checkout" ${issue() ? "disabled" : ""}>${arrowLabel("Checkout")}</button></div>`
            : ""
        }
        ${state.page === "menu" && issue() && quantity ? `<p class="beely-cart-error" role="status">${esc(issue())}</p>` : ""}${renderModal()}`
      : `${topbar()}<div class="page-shell" data-view="${state.page}"><main class="main">${mainView()}</main><aside class="desktop-cart">${cartPanel()}</aside></div>${mobileNav()}${renderModal()}`;
    const oldMode = $(".beely-modes")?.dataset.mode;
    const currentSheet = $(".modal-backdrop.beely-item-backdrop:not(.beely-sheet-exit)");
    const template = document.createElement("template");
    template.innerHTML = markup;
    const nextSheet = template.content.querySelector(
      ".modal-backdrop.beely-item-backdrop",
    );
    if (currentSheet && nextSheet && previousModal === state.modal) {
      // Keep the mounted panel and backdrop alive during catalogue refreshes and item edits.
      const currentBody = $(".beely-sheet-scroll", currentSheet);
      const nextBody = $(".beely-sheet-scroll", nextSheet);
      currentBody.replaceChildren(...nextBody.childNodes);
      $(".beely-sheet-footer", currentSheet).replaceChildren(
        ...$(".beely-sheet-footer", nextSheet).childNodes,
      );
      nextSheet.remove();
      for (const child of [...app.childNodes]) {
        if (
          child !== currentSheet &&
          !child.classList?.contains("beely-sheet-exit")
        )
          child.remove();
      }
      app.insertBefore(template.content, currentSheet);
    } else {
      const exits = $$(".beely-sheet-exit");
      app.replaceChildren(template.content);
      app.append(...exits);
    }
    const modePill = $(".beely-modes");
    if (modePill && oldMode && oldMode !== state.orderType) {
      modePill.dataset.mode = oldMode;
      void modePill.offsetWidth;
      modePill.dataset.mode = state.orderType;
    }
    document.documentElement.lang = state.language === "zh" ? "zh" : "en";
    document.title = `CMG Order · ${activeBrand().name}`;
    if (state.searchOpen && state.page === "menu" && !state.modal) {
      const input = $("#menu-search");
      input?.focus();
      if (input && state.query)
        input.setSelectionRange(input.value.length, input.value.length);
    }
  } catch (error) {
    console.error(error);
    app.innerHTML = `<main style="max-width:620px;margin:10vh auto;padding:24px;background:white;border-radius:18px"><h1>CMG Order couldn’t load this screen.</h1><p>Please refresh the demo. Your saved basket is kept on this device.</p><button onclick="location.reload()">Refresh</button></main>`;
  }
}
function renderModal() {
  const layer = renderActiveModal();
  return state.returnToCheckout && state.modal !== "checkout" && state.cart.length
    ? checkoutModal().replace("modal-backdrop beely-checkout", "modal-backdrop beely-checkout checkout-underlay") + layer
    : layer;
}
function renderActiveModal() {
  switch (state.modal) {
    case "filters":
      return filters(icon);
    case "offers":
      return offers();
    case "repeat":
      return repeat(state.orders[state.repeatIndex], esc, money);
    case "item":
      return itemModal();
    case "schedule":
      return dateTimeSheet(
        scheduleDays,
        selectedSchedule,
        state.orderType === "delivery",
      );
    case "brands":
      return brandsModal();
    case "confirm-outlet":
      return outletsModal().replace("beely-item-backdrop", "beely-item-backdrop outlet-underlay");
    case "outlets":
      return outletsModal();
    case "scan":
      return scannerModal();
    case "open-schedule":
      state.returnToCheckout = state.modal === "checkout";
      scheduleDays = scheduleOptions(activeOutlet(), state.orderType);
      selectedSchedule = state.checkout.slot;
      state.modal = "schedule";
      render();
      break;
    case "confirm-schedule":
      if (
        !selectedSchedule ||
        !canSchedule(activeOutlet(), state.orderType, selectedSchedule)
      ) {
        toast("That time is no longer available. Choose another time.");
        scheduleDays = scheduleOptions(activeOutlet(), state.orderType);
        render();
        break;
      }
      state.checkout.slot = selectedSchedule;
      if (!closeOrderingLayer()) {
        state.modal = "checkout";
        render();
      }
      break;
    case "order-settings":
      return orderSettingsModal();
    case "checkout":
      return checkoutModal();
    case "cart":
      return `<div class="modal-backdrop" data-action="backdrop"><div class="dialog small">${closeControl()}${cartPanel({ embedded: true })}</div></div>`;
    case "account":
      return accountModal();
    case "genie-account":
      return genieAccountModal();
    case "help":
      return helpModal();
    default:
      return "";
  }
}
function openItem(productId, index = -1) {
  const product = itemById(productId);
  if (!product || product.available === false) {
    toast("This item is unavailable right now.");
    return;
  }
  state.selectedProduct = product;
  state.selectedOptions = {};
  state.itemQty = 1;
  state.itemNote = "";
  state.editCartIndex = index;
  if (index >= 0) {
    const line = state.cart[index];
    state.selectedOptions = JSON.parse(JSON.stringify(line.options || {}));
    state.itemQty = line.qty;
    state.itemNote = line.note || "";
  }
  state.modal = "item";
  render();
}
function itemModal() {
  const p = state.selectedProduct;
  if (!p) return "";
  const editing = state.editCartIndex >= 0;
  const price = productPrice(p);
  const validation = validateOptions(p);
  return bottomSheet(
    `
    ${p.image ? `<img class="beely-item-photo" src="${foodImage(p.image)}" alt="">` : ""}
    <div class="beely-item-content">
      <header class="beely-item-heading"><h2 id="item-title">${esc(p.name)}</h2><b>${money(price)}</b></header>
      <p class="beely-item-description">${esc(p.description)}</p>
      ${(p.options || []).map((group) => optionGroup(p, group)).join("")}
      ${state.genie?.enabled ? "" : `<label class="beely-item-note" for="item-note"><b>Special request</b><small>Optional</small></label>
      <textarea id="item-note" rows="2" placeholder="Any preparation notes?" maxlength="180">${esc(state.itemNote)}</textarea>`}
      ${validation ? `<p class="beely-item-validation" role="status">${esc(validation)}</p>` : ""}
    </div>`,
    `
    <div class="beely-stepper" aria-label="Quantity">
      <button type="button" data-action="item-qty" data-delta="-1" aria-label="Decrease quantity">−</button>
      <span aria-live="polite">${state.itemQty}</span>
      <button type="button" data-action="item-qty" data-delta="1" aria-label="Increase quantity">+</button>
    </div>
    <button type="button" class="beely-primary" data-action="add-item">
      <span>${editing ? "Save changes" : "Add to cart"}</span><b>${money(price * state.itemQty)}</b>
    </button>`,
  );
}

function optionGroup(product, group) {
  const selected = state.selectedOptions[group.id] || [];
  return `<section class="option-group"><div class="option-head"><strong>${esc(group.title)}</strong>${group.required || group.min ? `<span class="required-badge">REQUIRED · CHOOSE ${group.min || 1}${group.max && group.max > 1 ? `–${group.max}` : ""}</span>` : `<span class="option-hint">${group.min ? `Choose ${group.min}` : "Optional"}${group.max ? ` · Up to ${group.max}` : ""}</span>`}</div><div class="option-grid">${group.choices
    .map((choice) => {
      const chosen = selected.includes(choice.id);
      return `<button class="option-choice ${chosen ? "selected" : ""}" aria-pressed="${chosen}" data-selection="${group.max === 1 ? "radio" : "multiple"}" data-action="option" data-group="${group.id}" data-choice="${choice.id}"><span>${esc(choice.name)}</span>${choice.price ? `<span class="choice-extra">+ ${money(choice.price)}</span>` : ""}<span class="beely-choice-indicator" aria-hidden="true">${group.max !== 1 && chosen ? controlIcon("check", 16) : ""}</span></button>`;
    })
    .join("")}</div></section>`;
}
function brandsModal() {
  return `<div class="modal-backdrop" data-action="backdrop"><div class="dialog small">${closeControl()}<div class="dialog-content"><div class="dialog-kicker">CMG RESTAURANT NETWORK</div><h2 class="dialog-title">Choose where to order</h2><p class="dialog-desc">One familiar checkout across every brand.</p><div class="brand-grid">${brands.map((brand) => `<button class="restaurant-card" data-action="choose-brand" data-brand="${brand.id}"><span class="restaurant-photo" style="display:block;background-image:url('${brand.heroImage}')"><span class="restaurant-logo">${esc(brand.initial)}</span></span><span class="restaurant-info" style="display:block;text-align:left"><strong>${esc(brand.name)}</strong><small>${esc(brand.cuisine)}</small></span></button>`).join("")}</div></div></div></div>`;
}
function outletsModal() {
  const brand = activeBrand();
  const outlets = [...new Map(brand.outlets.map(outlet => [outlet.id, outlet])).values()];
  return `<div class="modal-backdrop beely-item-backdrop" data-action="backdrop"><div class="dialog beely-item-sheet beely-outlet-sheet" role="dialog" aria-modal="true" aria-labelledby="outlet-title">
    <header class="beely-outlet-header"><div class="beely-sheet-top" data-sheet-handle><span></span>${closeControl("Close outlets")}</div><div class="beely-outlet-heading"><h2 id="outlet-title">Choose an outlet</h2><small>${esc(brand.name)}</small></div></header>
    <div class="beely-sheet-scroll beely-outlet-list">${outlets.map(outlet => `<button type="button" class="beely-outlet-card" data-action="choose-outlet" data-outlet="${esc(outlet.id)}" aria-pressed="${outlet.id === state.outletId}"><img src="${esc(outlet.image || brand.heroImage)}" alt="" loading="lazy"><span class="beely-outlet-copy"><strong>${esc(outlet.name)}</strong><small>${esc(outlet.address)}</small><small>${esc(outlet.hours)}</small><small>About ${outlet.prep} min</small></span><span class="beely-outlet-check" aria-hidden="true">${outlet.id === state.outletId ? "✓" : ""}</span></button>`).join("")}</div><footer class="beely-sheet-footer" hidden></footer></div></div>`;
}
function orderSettingsModal() {
  return `<div class="modal-backdrop" data-action="backdrop"><div class="dialog small">${closeControl()}<div class="dialog-content"><div class="dialog-kicker">DINE IN · ${esc(activeOutlet().name)}</div><h2 class="dialog-title">Table details</h2><div class="option-group"><div class="option-head"><strong>Table number</strong><span class="option-hint">Scanned from your QR code</span></div><div class="qty-picker"><button aria-label="Decrease table number" data-action="table-step" data-delta="-1">−</button><b>Table ${state.table}</b><button aria-label="Increase table number" data-action="table-step" data-delta="1">+</button></div><div class="option-head" style="margin-top:14px"><strong>Guests</strong></div><div class="qty-picker"><button aria-label="Remove one guest" data-action="party-step" data-delta="-1">−</button><b>${state.partySize} guest${state.partySize === 1 ? "" : "s"}</b><button aria-label="Add one guest" data-action="party-step" data-delta="1">+</button></div></div><button class="primary-button full" style="margin-top:16px" data-action="save-order-settings">Save details</button></div></div></div>`;
}
function scannerModal() {
  return `<div class="modal-backdrop" data-action="backdrop"><div class="dialog small">${closeControl()}<div class="dialog-content"><div class="dialog-kicker">TABLE QR ORDERING</div><h2 class="dialog-title">Scan a table code</h2><p class="dialog-desc">Scan a CMG table QR to open the right brand, outlet and table number.</p><div class="scanner-box" id="scanner-box"><div><span class="empty-mark" style="background:#ffffff18;color:#fff">${icon("scan", 24)}</span><strong style="font-size:10px;display:block;margin-top:8px">Your camera starts only when you choose it.</strong><button class="button-white" style="margin-top:12px" data-action="start-camera">Start camera</button></div></div><p class="scanner-help" id="scanner-help">Camera scanning uses the browser’s QR detector when available. You can also paste a table link or enter a demo table number.</p><form class="form-grid" data-form="qr"><div class="form-field full"><label for="qr-value">QR link or table number</label><input id="qr-value" name="qr" placeholder="Paste a link, or enter 8" autocomplete="off"></div><div class="form-field full"><button class="primary-button">Open table menu</button></div></form><button class="text-action" style="margin-top:11px" data-action="sample-qr">Use demo QR · Yitcha Kota Damansara · Table 8</button></div></div></div>`;
}
function summaryRows(subtotal, discount, points, fee, amount, totalLabel, tax = 0, service = 0, count = state.cart.reduce((n, l) => n + l.qty, 0)) {
  const row = (label, value, style = "") =>
    `<div class="beely-summary-row ${style}"><span>${label}</span><b>${value}</b></div>`;
  return (
    row(`Subtotal (${count} items)`, money(subtotal)) +
    (fee ? row("Delivery fee", money(fee)) : "") +
    (tax ? row("SST / Tax", money(tax)) : "") +
    (service ? row("Service charge", money(service)) : "") +
    (discount ? row("Discount", "−" + money(discount), "saving") : "") +
    (points ? row("Rewards", "−" + money(points / 100), "saving") : "") +
    row(totalLabel, money(amount), "beely-total")
  );
}
function checkoutModal() {
  const c = state.checkout,
    type = state.orderType,
    outlet = activeOutlet();
  const payment = state.checkoutStep === "payment";
  const count = state.cart.reduce((sum, line) => sum + line.qty, 0);
  const discount = state.checkoutStep === "discount";
  const live = state.genie?.enabled ? state.genie : null;
  const selectedBill = state.redeemedPoints ? live?.quote?.points?.offer : live?.quote;
  const totals = selectedBill?.totals;
  const payments = live
    ? (live.catalogue?.payments || []).filter((channel) =>
        state.redeemedPoints ? channel.online || live.quote?.points?.offer?.counter : true)
    : [{ value: "ewallet", label: "E-wallet" }, { value: "card", label: "Credit or debit card" }];
  const ready = !live || (totals && (totals.total === 0 || payments.length));
  const stepTitle = payment
    ? "Payment method"
    : discount
      ? "Discount code"
      : "Checkout";
  return `<div class="modal-backdrop beely-checkout">
    <div class="dialog beely-checkout-dialog"><header class="beely-nav">
      <button data-action="${payment || discount ? "payment-back" : "checkout-back"}" aria-label="${payment || discount ? "Back to checkout" : "Back to menu"}">${controlIcon("back")}</button><h2>${stepTitle}</h2><span></span></header>
      <div class="beely-checkout-content">
        ${
          payment
            ? `<div class="payment-list">${payments
                .map(
                  ({ value, label }) =>
                    `<button class="payment-option" aria-pressed="${c.payment === value}" data-action="payment" data-payment="${esc(value)}">${esc(label)}${c.payment === value ? " ✓" : ""}</button>`,
                )
                .join("")}</div>
          ${!live || live.catalogue?.dummyPayment ? '<p class="beely-demo-note">Demo payment · No charge will be made</p>' : ""}`
            : discount
              ? `<form class="beely-discount beely-code-form" data-form="coupon">
              <label for="checkout-code">Enter your discount code</label>
              <input id="checkout-code" name="code" autocomplete="off" autocapitalize="characters" required value="${esc(state.coupon?.code || "")}">
              <button class="beely-primary" type="submit">Apply discount</button>
              ${state.coupon ? '<button type="button" class="beely-link" data-action="remove-coupon">Remove code</button>' : ""}
              <p id="checkout-code-error" role="alert"></p>
            </form>`
              : `
          <div class="beely-store-line"><b>${esc(activeBrand().name)}</b><span>${orderMode(type)}</span></div>
          <div class="beely-review-card"><div><b>${esc(outlet.name)}</b><small>${type === "dinein" ? `Table ${state.table}` : esc(outlet.address)}</small></div>
            ${!live || type === "dinein" ? '<button class="beely-link" data-action="checkout-settings">Edit</button>' : ""}</div>
          ${
            type === "delivery"
              ? `<form id="delivery-fields" class="beely-fields">
            ${[
              ["name", "Name", "name"],
              ["phone", "Mobile number", "tel"],
              ["address", "Delivery address", "street-address"],
              ["unit", "Unit / floor", ""],
              ["deliveryNote", "Delivery instructions", ""],
            ]
              .map(
                ([key, label, autocomplete]) =>
                  `<label>${label}<input name="${key}" data-checkout-field="${key}" value="${esc(c[key])}" ${autocomplete ? `autocomplete="${autocomplete}" required` : ""}></label>`,
              )
              .join("")}
          </form>`
              : ""
          }
          ${type !== "dinein" && !live ? `<div class="beely-time"><span>${type === "pickup" ? "Collection time" : "Delivery time"}</span>${scheduleTrigger()}</div>` : ""}
          <section><div class="beely-checkout-heading"><h3>Your order</h3><small>${count} ${count === 1 ? "item" : "items"}</small></div>
            <div class="beely-checkout-items">${state.cart.map(checkoutLine).join("")}</div></section>
          ${checkoutRewards()}
          <section><div class="beely-checkout-heading"><h3>Payment summary</h3></div>
            ${live ? "" : `<button class="beely-voucher" data-action="checkout-discount"><span>${icon("ticket", 19)} ${state.coupon ? esc(state.coupon.code) : "Add discount code"}</span><span aria-hidden="true">${state.coupon ? "Edit" : controlIcon("next", 16)}</span></button>`}
            <div class="beely-review-card beely-totals" aria-live="polite">${live
              ? totals
                ? summaryRows(totals.subtotal / 100, 0, totals.points_discount, 0, totals.total / 100, "Total to pay", totals.tax / 100, totals.service_charge / 100)
                : live.quoteError
                  ? `<p>${esc(live.quoteError)}</p><button class="beely-link" data-action="genie-retry-quote">Retry</button>`
                  : "<p>Getting your total…</p>"
              : summaryRows(cartSubtotal(), discountForDisplay(), state.redeemedPoints, deliveryFee(), total(), "Total to pay", 0, serviceFee())}</div>
          </section>`
        }
        ${issue() ? `<p role="status">${esc(issue())}</p>` : ""}
        ${live && totals?.total > 0 && !payments.length ? "<p>Payment is unavailable at this outlet.</p>" : ""}
      </div>
      ${
        discount
          ? ""
          : `<footer class="beely-checkout-footer"><div class="beely-bar"><span aria-live="polite">Total to pay<b>${live && !totals ? "—" : money(total())}</b></span>
        <button class="beely-primary" data-action="${payment ? "place-order" : "choose-payment"}" ${issue() || !count || !ready ? "disabled" : ""}>${arrowLabel(payment ? (live ? "Place order" : "Pay with demo payment") : "Choose payment method")}</button></div></footer>`
      }
    </div></div>`;
}
let scheduleDays = [];
let selectedSchedule = "";
function scheduleTrigger() {
  return `<button type="button" class="beely-picker-trigger" data-action="open-schedule" aria-haspopup="dialog"><span>${esc(scheduleLabel(state.checkout.slot))}</span>${controlIcon("down", 16)}</button>`;
}
function accountModal() {
  return `<div class="modal-backdrop" data-action="backdrop"><div class="dialog small">${closeControl()}<div class="dialog-content"><div class="dialog-kicker">CMG ORDER</div><h2 class="dialog-title">Keep your favourites close.</h2><p class="dialog-desc">Save your details on this device for quicker checkout.</p><form class="form-grid" data-form="account"><div class="form-field full"><label for="account-name">Your name</label><input id="account-name" name="name" value="${esc(state.customer.name)}" autocomplete="name" placeholder="Your name"></div><div class="form-field full"><label for="account-phone">Mobile number</label><input id="account-phone" name="phone" value="${esc(state.customer.phone)}" autocomplete="tel" placeholder="+60 12 345 6789"></div><div class="form-field full"><button class="primary-button">Continue as guest</button></div></form><p class="field-note">No password or verification code is collected in this prototype.</p></div></div></div>`;
}
function genieAccountModal() {
  const opt = challenge
    ? '<label for="genie-otp">Verification code</label><input id="genie-otp" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" required>'
    : '<label for="genie-phone">Mobile number</label><input id="genie-phone" name="phone" type="tel" autocomplete="tel" placeholder="+60123456789" required><label><input type="checkbox" required> I agree to receive marketing by SMS, email and WhatsApp.</label>';
  return `<div class="modal-backdrop" data-action="backdrop"><div class="dialog small">${closeControl()}<div class="dialog-content">
    <h2 class="dialog-title">Sign in</h2><form class="form-field" data-form="genie-account">${opt}
    <button class="primary-button" type="submit">${challenge ? "Verify code" : "Send code"}</button><p role="alert" class="genie-auth-message"></p></form>
    ${challenge ? '<button class="beely-link" data-action="genie-reset-code">Use a different number</button>' : ""}
    </div></div></div>`;
}

async function submitGenieAccount(form) {
  if (authBusy) return;
  authBusy = true;
  const live = state.genie;
  const data = new FormData(form);
  const send = form.querySelector('button[type="submit"]');
  send.disabled = true;
  try {
    if (challenge) {
      const result = await genieRequest(state.outletId, "verify", {
        challenge_id: challenge,
        code: data.get("code"),
      });
      if (state.genie !== live || state.modal !== "genie-account") return;
      challenge = null;
      live.member = result.member;
      quoteKey = null;
      handleAction("close", { dataset: {} });
    } else {
      let phone = String(data.get("phone")).trim().replace(/[\s()-]/g, "");
      if (phone.startsWith("0")) phone = "+60" + phone.slice(1);
      const result = await genieRequest(state.outletId, "code", { phone });
      if (state.genie !== live || state.modal !== "genie-account") return;
      challenge = result.challenge_id;
      render();
      $("#genie-otp")?.focus();
    }
  } catch (error) {
    form.querySelector(".genie-auth-message").textContent = error.message;
  } finally {
    send.disabled = false;
    authBusy = false;
  }
}
function helpModal() {
  return `<div class="modal-backdrop" data-action="backdrop"><div class="dialog small">${closeControl()}<div class="dialog-content"><div class="dialog-kicker">HELP CENTRE</div><h2 class="dialog-title">How can we help?</h2><p class="dialog-desc">For this demo, your basket and order history are saved only in this browser.</p><div class="notice"><strong>Common questions</strong><br>• Need to change a dish? Edit it in your basket before checkout.<br>• Where is my order? Open My orders and tap the order status.<br>• Can I change outlets? Use the outlet selector before starting a new order.<br>• Is payment real? No, all checkout actions are simulated.</div><button class="secondary-button" style="margin-top:12px" data-action="close">Got it</button></div></div></div>`;
}
function handleAction(action, button, ev) {
  const d = button.dataset;
  if (submitting) return;
  switch (action) {
    case "beely-search":
      state.searchOpen = !state.searchOpen;
      if (!state.searchOpen) state.query = "";
      render();
      break;
    case "checkout-back":
      if (closeOrderingLayer()) break;
      state.modal = null;
      state.checkoutStep = null;
      render();
      break;
    case "checkout-settings":
      state.returnToCheckout = true;
      state.modal = "outlets";
      render();
      break;
    case "order-mode": {
      const mode = d.mode;
      if (!["dinein", "pickup"].includes(mode) || !config().methods.includes(mode) || state.orderType === mode) break;
      state.orderType = mode;
      state.checkout.slot = "asap";
      state.coupon = null;
      state.redeemedPoints = 0;
      quoteKey = null;
      syncQrUrl();
      persist();
      render();
      break;
    }
    case "genie-account":
      challenge = null;
      state.modal = "genie-account";
      render();
      break;
    case "genie-reset-code":
      challenge = null;
      render();
      break;
    case "genie-logout":
      genieRequest(state.outletId, "logout", {}).then(() => {
        state.genie.member = null;
        state.redeemedPoints = 0;
        quoteKey = null;
        render();
      }).catch((error) => toast(error.message));
      break;
    case "genie-retry-quote":
      quoteKey = null;
      render();
      break;
    case "print-summary":
      window.print();
      break;
    case "checkout-discount":
      state.checkoutStep = "discount";
      render();
      $("#checkout-code")?.focus();
      break;
    case "payment-back":
      if (closeOrderingLayer()) break;
      state.checkoutStep = null;
      render();
      break;
    case "choose-payment": {
      const fields = $("#delivery-fields");
      if (fields && !fields.reportValidity()) break;
      if (issue()) {
        toast(issue());
        break;
      }
      state.checkoutStep = "payment";
      if (state.genie?.enabled) {
        const offer = state.genie.quote?.points?.offer;
        const channels = state.genie.catalogue.payments.filter((channel) =>
          !state.redeemedPoints || channel.online || offer?.counter);
        state.checkout.payment = channels[0]?.value || null;
      } else if (!["ewallet", "card"].includes(state.checkout.payment))
        state.checkout.payment = "ewallet";
      render();
      break;
    }
    case "filters":
      state.modal = "filters";
      render();
      break;
    case "offers":
      state.previous = state.modal;
      state.modal = "offers";
      render();
      break;
    case "offer": {
      const answer = applyCoupon(d.code);
      if (answer.ok) state.modal = state.previous === "cart" ? "cart" : null;
      render();
      toast(answer.ok ? d.code + " applied" : answer.error);
      break;
    }
    case "track":
      state.activeOrderId = state.orders[Number(d.index)].id;
      go("tracking");
      refreshKitchen(true);
      break;
    case "repeat-confirm":
      commitRepeat();
      break;
    case "page":
      go(d.page);
      break;
    case "brands":
      state.modal = "brands";
      render();
      break;
    case "account":
      state.modal = "account";
      render();
      break;
    case "outlets":
      state.modal = "outlets";
      render();
      break;
    case "choose-brand":
      chooseBrand(d.brand);
      break;
    case "choose-outlet":
      chooseOutlet(d.outlet);
      break;
    case "scan":
      state.modal = "scan";
      render();
      break;
    case "start-camera":
      startCamera();
      break;
    case "sample-qr": {
      const result = parseQr(
        `${location.origin}/menu?outlet=yitcha-kd&table=8`,
      );
      state.modal = null;
      stopCamera();
      syncQrUrl();
      render();
      toast(
        result.ok
          ? "Yitcha · Kota Damansara · Table 8"
          : "Could not read that table QR",
      );
      break;
    }
    case "close":
      if (closeOrderingLayer()) break;
      if (state.returnToCheckout) {
        state.returnToCheckout = false;
        state.modal = state.cart.length ? "checkout" : null;
        render();
        break;
      }
      state.modal =
        (state.modal === "offers" && state.previous === "cart") ||
        (state.modal === "checkout" && matchMedia("(max-width:1120px)").matches)
          ? "cart"
          : null;
      state.selectedProduct = null;
      state.editCartIndex = -1;
      stopCamera();
      render();
      break;
    case "backdrop":
      if (button === ev.target) {
        handleAction("close", button, ev);
      }
      break;
    case "open-schedule":
      state.returnToCheckout = state.modal === "checkout";
      scheduleDays = scheduleOptions(activeOutlet(), state.orderType);
      selectedSchedule = state.checkout.slot;
      state.modal = "schedule";
      render();
      break;
    case "confirm-schedule":
      if (
        !selectedSchedule ||
        !canSchedule(activeOutlet(), state.orderType, selectedSchedule)
      ) {
        toast("That time is no longer available. Choose another time.");
        scheduleDays = scheduleOptions(activeOutlet(), state.orderType);
        render();
        break;
      }
      state.checkout.slot = selectedSchedule;
      if (!closeOrderingLayer()) {
        state.modal = "checkout";
        render();
      }
      break;
    case "order-settings":
      if (state.orderType !== "dinein") {
        if (state.genie?.enabled) break;
        scheduleDays = scheduleOptions(activeOutlet(), state.orderType);
        selectedSchedule = state.checkout.slot;
        state.modal = "schedule";
        render();
        break;
      }
      state.preferences = {
        orderType: state.orderType,
        table: state.table,
        partySize: state.partySize,
        coupon: state.coupon,
        slot: state.checkout.slot,
      };
      state.modal = "order-settings";
      render();
      break;
    case "save-order-settings":
      state.preferences = null;
      state.modal =
        state.returnToCheckout && state.cart.length ? "checkout" : null;
      state.returnToCheckout = false;
      syncQrUrl();
      persist();
      render();
      break;
    case "table-step":
      state.table = Math.max(1, Math.min(9999, state.table + Number(d.delta)));
      render();
      break;
    case "party-step":
      state.partySize = Math.max(
        1,
        Math.min(12, state.partySize + Number(d.delta)),
      );
      render();
      break;
    case "category":
      state.category = d.category;
      state.menuView = "all";
      state.query = "";
      state.dietFilter = "";
      $("#menu-search").value = "";
      refreshResults();
      if ($("#results").getBoundingClientRect().top < 120)
        $("#results").scrollIntoView({ block: "start" });
      break;
    case "diet":
      state.dietFilter = state.dietFilter === d.diet ? "" : d.diet;
      render();
      break;
    case "favorites-view":
      state.menuView = state.menuView === "favorites" ? "all" : "favorites";
      render();
      break;
    case "favorite":
      toggleFavorite(d.id);
      render();
      break;
    case "sort":
      state.sort = state.sort === "recommended" ? "price" : "recommended";
      refreshResults();
      break;
    case "search-toggle":
      state.searchOpen = !state.searchOpen;
      state.query = "";
      render();
      break;
    case "clear-filters":
      state.modal = null;
      state.query = "";
      state.dietFilter = "";
      state.menuView = "all";
      state.category = activeBrand().defaultCategory || "Popular";
      render();
      break;
    case "item":
      openItem(d.id);
      break;
    case "option":
      selectChoice(d.group, d.choice);
      break;
    case "item-qty":
      state.itemQty = Math.min(
        99,
        Math.max(1, state.itemQty + Number(d.delta)),
      );
      render();
      break;
    case "add-item":
      saveItem();
      break;
    case "line-qty": {
      const index = Number(d.index),
        line = state.cart[index];
      if (line)
        updateLine(index, { qty: Math.min(99, line.qty + Number(d.delta)) });
      if (!state.cart.length && state.modal === "checkout") state.modal = null;
      render();
      break;
    }
    case "remove-line":
      removeLine(Number(d.index));
      if (!state.cart.length && state.modal === "checkout") state.modal = null;
      render();
      break;
    case "edit-line":
      state.returnToCheckout = state.modal === "checkout";
      openItem(state.cart[Number(d.index)].productId, Number(d.index));
      break;
    case "remove-coupon":
      state.coupon = null;
      if (state.checkoutStep === "discount") state.checkoutStep = null;
      persist();
      render();
      break;
    case "checkout":
      if (!issue() && state.cart.length) {
        state.checkoutStep = null;
        state.modal = "checkout";
        render();
      }
      break;
    case "cart-modal":
      state.modal = "cart";
      render();
      break;
    case "payment":
      state.checkout.payment = d.payment;
      render();
      break;
    case "place-order":
      placeDemoOrder();
      break;
    case "refresh-kitchen":
      refreshKitchen(true);
      break;
    case "voice-order":
      showVoice();
      break;
    case "reorder":
      reorderOrder(Number(d.index));
      break;
    case "redeem-points":
      state.redeemedPoints = state.redeemedPoints ? 0 : redeemablePoints();
      render();
      break;
    case "copy-code":
      state.modal = null;
      state.page = "menu";
      navigator.clipboard?.writeText(d.code).catch(() => {});
      toast(`${d.code} copied · Apply it in your basket`);
      render();
      break;
    case "language":
      state.language = state.language === "en" ? "zh" : "en";
      persist();
      render();
      break;
    case "help":
      state.modal = "help";
      render();
      break;
    case "confirm-switch":
      confirmSwitch();
      break;
    case "reset-demo":
      if (
        confirm(
          "Clear this browser’s CMG demo basket, profile and order history?",
        )
      ) {
        localStorage.removeItem("cmg-order-demo-v2");
        location.href = "/";
      }
      break;
    default:
      break;
  }
}
function chooseBrand(brandId) {
  if (!brands.some((x) => x.id === brandId)) return;
  if (state.brandId === brandId) {
    state.modal = "outlets";
    render();
    return;
  }
  if (state.cart.length && state.brandId !== brandId) {
    state.pendingBrand = brandId;
    state.modal = "confirm-switch";
    render();
    return;
  }
  state.badLink = false;
  state.brandId = brandId;
  state.outletId = getBrand(brandId).outlets[0].id;
  state.page = "menu";
  state.category = activeBrand().defaultCategory || "Popular";
  state.query = "";
  state.dietFilter = "";
  state.menuView = "all";
  state.modal = null;
  persist();
  syncQrUrl();
  render();
  window.scrollTo({ top: 0, behavior: "smooth" });
}
function chooseOutlet(outletId) {
  const current = activeBrand().outlets.some((x) => x.id === outletId);
  if (!current) return;
  if (outletId === state.outletId && state.returnToCheckout) {
    handleAction("close", { dataset: {} });
    return;
  }
  if (state.cart.length && state.outletId !== outletId) {
    state.pendingOutlet = outletId;
    state.modal = "confirm-outlet";
    render();
    return;
  }
  state.badLink = false;
  state.outletId = outletId;
  state.modal = null;
  state.page = "menu";
  persist();
  syncQrUrl();
  render();
}
function confirmSwitch() {
  if (state.modal === "confirm-switch") {
    state.brandId = state.pendingBrand;
    state.outletId = getBrand(state.brandId).outlets[0].id;
    state.cart = [];
    state.coupon = null;
    state.redeemedPoints = 0;
  } else if (state.modal === "confirm-outlet") {
    state.outletId = state.pendingOutlet;
    state.cart = [];
    state.coupon = null;
    state.redeemedPoints = 0;
  }
  state.badLink = false;
  state.pendingBrand = null;
  state.pendingOutlet = null;
  state.returnToCheckout = false;
  state.category = activeBrand().defaultCategory || "Popular";
  state.query = "";
  state.dietFilter = "";
  state.menuView = "all";
  state.modal = null;
  state.page = "menu";
  persist();
  syncQrUrl();
  render();
}
function selectChoice(groupId, choiceId) {
  const product = state.selectedProduct,
    group = product?.options.find((x) => x.id === groupId);
  if (!group) return;
  const selected = state.selectedOptions[groupId] || [],
    next = selected.includes(choiceId)
      ? selected.filter((x) => x !== choiceId)
      : group.max === 1
        ? [choiceId]
        : selected.length < (group.max || 99)
          ? [...selected, choiceId]
          : selected;
  if (
    group.max !== 1 &&
    next.length === selected.length &&
    !selected.includes(choiceId)
  ) {
    toast(`Choose up to ${group.max} option${group.max === 1 ? "" : "s"}`);
    return;
  }
  state.selectedOptions = { ...state.selectedOptions, [groupId]: next };
  render();
}
function saveItem() {
  const p = state.selectedProduct;
  if (!p || p.available === false) {
    toast("Item unavailable");
    return;
  }
  const error = validateOptions(p);
  if (error) {
    toast(error);
    const group = p.options.find(
      (g) =>
        (state.selectedOptions[g.id]?.length || 0) <
        (g.min || Number(!!g.required)),
    );
    if (group)
      document
        .querySelector('[data-group="' + group.id + '"]')
        ?.scrollIntoView({ block: "center" });
    return;
  }
  const note = $("#item-note")?.value.trim() || "";
  if (state.editCartIndex >= 0) {
    const price = productPrice(p);
    updateLine(state.editCartIndex, {
      name: p.name,
      unitPrice: price,
      options: JSON.parse(JSON.stringify(state.selectedOptions)),
      note,
      qty: state.itemQty,
    });
    if (state.returnToCheckout && closeOrderingLayer()) {
      toast("Basket item updated");
      return;
    }
    state.modal = state.returnToCheckout ? "checkout" : null;
    state.returnToCheckout = false;
    state.editCartIndex = -1;
    render();
    toast("Basket item updated");
    return;
  }
  const crossBrand =
    state.cart.length &&
    state.cart.some((line) => line.brandId !== state.brandId);
  if (crossBrand) {
    toast("Clear the current basket before ordering from another brand.");
    return;
  }
  const result = addLine(p, state.itemQty, state.selectedOptions, note);
  if (!result.ok) {
    toast(result.error);
    return;
  }
  state.modal = null;
  render();
  toast(`${p.name} added to your basket`);
}
async function placeDemoOrder() {
  if (submitting || issue()) {
    toast(issue() || "Sending order");
    return;
  }
  if (!state.cart.length) {
    toast("Add a dish before placing an order.");
    return;
  }
  if (state.orderType === "delivery") {
    if (
      !state.checkout.name.trim() ||
      !state.checkout.phone.trim() ||
      !state.checkout.address.trim()
    ) {
      state.checkoutStep = null;
      render();
      toast("Add your name, mobile number and delivery address.");
      return;
    }
    if (!/^\+?\d[\d\s-]{7,14}$/.test(state.checkout.phone.trim())) {
      state.checkoutStep = null;
      render();
      toast("Check the mobile number format.");
      return;
    }
    state.customer = {
      ...state.customer,
      name: state.checkout.name,
      phone: state.checkout.phone,
      address: state.checkout.address,
      unit: state.checkout.unit,
      deliveryNote: state.checkout.deliveryNote,
    };
  } else {
    const name = $("#pickup-name")?.value ?? $("#dine-name")?.value;
    if (name) state.checkout.name = name;
    const phone = $("#dine-phone")?.value;
    if (phone) state.checkout.phone = phone;
    const note = $("#co-order-note")?.value;
    if (note) state.checkout.orderNote = note;
  }
  const draft = makeOrder(false);
  const key = JSON.stringify({ ...draft, id: null, createdAt: null, eta: null });
  if (pendingOrder?.key !== key)
    pendingOrder = {
      key,
      order: { ...draft, kitchenId: demoId(), kitchenToken: demoId() },
    };
  const order = pendingOrder.order;
  submitting = true;
  const dialog = $(".modal-backdrop:not(.checkout-underlay):not(.outlet-underlay):not(.beely-sheet-exit) .dialog");
  dialog.inert = true;
  $('[data-action="place-order"]').textContent = "Sending order…";
  try {
    if (state.genie?.enabled) {
      if (!state.genie.quote) throw new Error("Get a current quote before placing the order.");
      const { data } = await genieRequest(state.outletId, "order", {
        ...genieCart(),
        order_id: order.kitchenId,
        table: state.orderType === "dinein" ? String(state.table) : null,
        payment: total() > 0 ? state.checkout.payment : null,
        points: state.redeemedPoints || undefined,
        charges: (state.redeemedPoints ? state.genie.quote.points?.offer : state.genie.quote)
          ?.charges?.map(({ label, amount }) => ({ label, amount: amount / 100 })),
      });
      const totalBill = data.totals;
      Object.assign(order, {
        id: data.order_id,
        genie: data,
        status: data.paid ? "completed" : "received",
        subtotal: totalBill.subtotal / 100,
        fee: (totalBill.service_charge + totalBill.tax) / 100,
        total: totalBill.total / 100,
        pointsUsed: totalBill.points_discount,
        kitchenToken: null,
      });
      quoteKey = null;
    } else {
      // Standalone customer preview: never submit a real payment or require a kitchen.
      Object.assign(order, {
        demoPayment: true, kitchenId: null, kitchenToken: null,
        kitchenSync: "local", status: "confirmed",
        serviceCharge: serviceFee(), deliveryCharge: deliveryFee(),
        tax: 0, pointsDiscount: Math.max(0, order.subtotal - order.discount + order.fee - order.total),
        earnedPoints: Math.floor(order.total * appConfig.rewards.pointsPerRm),
      });
    }
    finish(order);
    pendingOrder = null;
    state.checkoutStep = null;
    const menuIndex = orderingHistory.findLastIndex(
      (entry, index) =>
        index <= historyIndex &&
        entry.frame.page === "menu" &&
        entry.frame.modal === null &&
        entry.frame.outletId === state.outletId,
    );
    if (menuIndex >= 0 && menuIndex < historyIndex) {
      // Replace the checkout branch with confirmation so Back goes to the menu.
      pendingConfirmation = order.id;
      restoringHistory = true;
      history.go(menuIndex - historyIndex);
    } else {
      render();
      window.scrollTo(0, 0);
    }
  } catch (error) {
    if (state.genie?.enabled) {
      if ([401, 409, 422].includes(error.status)) {
        state.checkoutStep = null;
        state.redeemedPoints = 0;
        quoteKey = null;
      }
      render();
      toast(error.message);
      return;
    }
    if (error.status === 400) {
      pendingOrder = null;
      state.checkoutStep = null;
      state.modal = "checkout";
      await refreshCatalog(true);
    }
    render();
    toast(
      error.status === 400
        ? error.message
        : "Kitchen confirmation unavailable. Basket saved. Retry with the same details.",
    );
  } finally {
    submitting = false;
  }
}
function reorderOrder(index) {
  if (!state.orders[index]) return;
  state.repeatIndex = index;
  state.modal = "repeat";
  render();
}
function commitRepeat() {
  if (state.modal !== "repeat") return;
  const order = state.orders[state.repeatIndex],
    info = reorderInfo(order);
  if (!info.valid.length) return;
  const switched = state.outletId !== order.outletId;
  state.outletId = order.outletId;
  state.brandId = order.brandId;
  state.badLink = false;
  if (switched) state.checkout.slot = "asap";
  if (switched)
    state.orderType = config().methods.includes("pickup")
      ? "pickup"
      : config().methods[0];
  state.category = activeBrand().defaultCategory || "Popular";
  state.query = "";
  state.dietFilter = "";
  state.menuView = "all";
  state.cart = [];
  state.coupon = null;
  state.redeemedPoints = 0;
  activate(
    state.outletId,
    orderTime(state.orderType === "dinein" ? "asap" : state.checkout.slot),
  );
  reorder(order);
  syncQrUrl();
  state.page = "menu";
  state.modal = matchMedia("(max-width: 1120px)").matches ? "cart" : null;
  render();
  toast("Basket updated");
}
function submitForm(form) {
  if (form.dataset.form === "genie-account") {
    submitGenieAccount(form);
    return;
  }
  const data = Object.fromEntries(new FormData(form).entries());
  switch (form.dataset.form) {
    case "coupon": {
      const result = applyCoupon(data.code);
      if (state.modal === "checkout" && state.checkoutStep === "discount") {
        if (!result.ok) {
          $("#checkout-code-error").textContent = result.error;
          $("#checkout-code")?.focus();
          break;
        }
        state.checkoutStep = null;
      }
      if (result.ok) toast(`${result.label} applied`);
      else toast(result.error);
      render();
      break;
    }
    case "qr": {
      const value = String(data.qr || "").trim();
      const result = parseQr(
        /^\d{1,4}$/.test(value)
          ? `${location.origin}/menu?outlet=${encodeURIComponent(state.outletId)}&table=${value}`
          : value,
      );
      if (result.ok) {
        state.modal = null;
        stopCamera();
        syncQrUrl();
        render();
        toast(`${result.brand} · ${result.outlet} · Table ${result.table}`);
      } else
        toast(
          result.conflict
            ? "Empty your basket before changing tables or outlets."
            : "We couldn’t read that QR link. Check the link or enter a table number.",
        );
      break;
    }
    case "profile":
      state.customer = { ...state.customer, ...data };
      state.checkout = {
        ...state.checkout,
        name: data.name || "",
        phone: data.phone || "",
        email: data.email || "",
        address: data.address || "",
      };
      persist();
      render();
      toast("Guest details saved on this device");
      break;
    case "account":
      state.customer = { ...state.customer, ...data };
      state.checkout = {
        ...state.checkout,
        name: data.name || "",
        phone: data.phone || "",
      };
      state.modal = null;
      persist();
      render();
      toast("Guest profile saved on this device");
      break;
  }
}
function handleInput(event) {
  if (event.target.id === "menu-search") {
    state.query = event.target.value;
    refreshResults();
  } else if (event.target.matches("[data-checkout-field]")) {
    state.checkout[event.target.dataset.checkoutField] = event.target.value;
  } else if (event.target.id === "item-note") {
    state.itemNote = event.target.value;
  }
}
function handleChange(event) {
  const key = event.target.dataset.checkoutField;
  if (key) state.checkout[key] = event.target.value;
  if (key === "slot" && state.modal === "checkout") {
    adjust();
    if (issue()) {
      state.checkoutStep = null;
      toast(issue());
    }
    render();
  }
}
async function startCamera() {
  const box = $("#scanner-box"),
    help = $("#scanner-help");
  if (!navigator.mediaDevices?.getUserMedia) {
    help.textContent =
      "Use a secure connection for the camera or enter the table below.";
    return;
  }
  const btn = $("button", box);
  btn.disabled = true;
  try {
    let detector;
    if (window.BarcodeDetector)
      try {
        detector = new BarcodeDetector({ formats: ["qr_code"] });
      } catch {}
    const canvas = document.createElement("canvas"),
      ctx = canvas.getContext("2d", { willReadFrequently: true });
    const fallback = async (video) => {
      const { default: decode } = await import("jsqr");
      const scale = Math.min(
        1,
        640 / Math.max(video.videoWidth, video.videoHeight),
      );
      canvas.width = video.videoWidth * scale;
      canvas.height = video.videoHeight * scale;
      ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
      return decode(
        ctx.getImageData(0, 0, canvas.width, canvas.height).data,
        canvas.width,
        canvas.height,
      )?.data;
    };
    const stream = await navigator.mediaDevices.getUserMedia({
      video: { facingMode: { ideal: "environment" } },
      audio: false,
    });
    if (!box.isConnected) {
      stream.getTracks().forEach((t) => t.stop());
      return;
    }
    state.scanner.stream = stream;
    box.innerHTML =
      '<div class="camera-wrap"><video id="qr-video" autoplay muted playsinline></video><span class="qr-frame"></span></div>';
    const video = $("#qr-video");
    video.srcObject = stream;
    await video.play();
    help.textContent = "Hold the table QR inside the frame.";
    const frame = async () => {
      if (!box.isConnected || stream !== state.scanner.stream) return;
      try {
        const value = detector
          ? (await detector.detect(video))[0]?.rawValue
          : await fallback(video);
        if (value && box.isConnected) {
          const answer = parseQr(value);
          if (answer.ok) {
            stopCamera();
            state.modal = null;
            syncQrUrl();
            render();
            toast(answer.outlet + " · Table " + answer.table);
            return;
          }
          help.textContent = answer.conflict
            ? "Empty your current basket before changing tables."
            : "Unknown table. Try the link or table number.";
        }
      } catch {
        detector = null;
      }
      setTimeout(frame, 220);
    };
    frame();
  } catch {
    stopCamera();
    btn.disabled = false;
    help.textContent =
      "Camera unavailable. Paste a QR link or enter the table below.";
  }
}
function stopCamera() {
  if (state.scanner.stream) {
    state.scanner.stream.getTracks().forEach((track) => track.stop());
    state.scanner.stream = null;
  }
  state.scanner.detector = null;
}
function handleClick(event) {
  const button = event.target.closest("[data-action]");
  if (!button) return;
  handleAction(button.dataset.action, button, event);
}
bindPickers(app, (name, value) => {
  if (name === "menu-category") {
    handleAction("category", { dataset: { category: value } });
    render();
    return;
  }
  state.checkout.slot = value;
  if (state.modal === "checkout" && issue()) toast(issue());
  render();
});
app.addEventListener("click", handleClick);
app.addEventListener("submit", (event) => {
  const form = event.target.closest("[data-form]");
  if (!form) return;
  event.preventDefault();
  submitForm(form);
});
app.addEventListener("input", handleInput);
app.addEventListener("change", handleChange);
app.addEventListener("keydown", (event) => {
  if (submitting) return;
  if (event.key === "Enter" && event.target.id === "menu-search") {
    event.target.blur();
    $("#results").scrollIntoView({ block: "start" });
    return;
  }
  if (event.key === "Escape" && state.modal) {
    const action =
      state.modal === "checkout"
        ? state.checkoutStep
          ? "payment-back"
          : "checkout-back"
        : "close";
    handleAction(action, { dataset: {} }, event);
  }
  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "k") {
    event.preventDefault();
    if (state.page !== "menu") state.page = "menu";
    state.searchOpen = true;
    render();
  }
});

function renderConfirm() {
  if (!["confirm-switch", "confirm-outlet"].includes(state.modal)) return "";
  const brandChange = state.modal === "confirm-switch";
  const target = brandChange
    ? getBrand(state.pendingBrand).name
    : activeBrand().outlets.find((o) => o.id === state.pendingOutlet)?.name;
  return `<div class="modal-backdrop outlet-confirm-popup" data-action="backdrop"><div class="dialog small" role="dialog" aria-modal="true" aria-label="Switch order location"><div class="dialog-content"><div class="dialog-kicker">YOUR BASKET</div><h2 class="dialog-title">Switch to ${esc(target)}?</h2><p class="dialog-desc">Your cart contains ${state.cart.reduce((n, item) => n + item.qty, 0)} item(s) from ${esc(activeOutlet().name)}. Switching to ${esc(target)} will empty your cart. You can then order from the new location.</p><div class="menu-tools"><button class="secondary-button" data-action="close">Stay here</button><button class="primary-button" data-action="confirm-switch">Switch & clear cart</button></div></div></div></div>`;
}
function refreshResults() {
  if (!$("#results")) return;
  $("#results").innerHTML = results(renderFoodGrid, icon);
}
app.addEventListener(
  "error",
  (event) => {
    const img = event.target;
    if (img instanceof HTMLImageElement && !img.dataset.fallback) {
      img.dataset.fallback = "1";
      img.src = activeBrand().heroImage;
    }
  },
  true,
);
// Keep one browser entry per screen or sheet. Renders within an entry keep its draft.
const orderingHistory = [];
const historyRun = Date.now();
let historyIndex = -1;
let restoringHistory = false;
let pendingConfirmation = null;
function closeOrderingLayer() {
  if (!state.modal || historyIndex <= 0 || restoringHistory) return false;
  const current = orderingHistory[historyIndex]?.frame;
  const parent = orderingHistory[historyIndex - 1]?.frame;
  if (current?.modal !== state.modal || parent?.outletId !== state.outletId)
    return false;
  restoringHistory = true;
  history.back();
  return true;
}
function recordOrderingNavigation() {
  if (restoringHistory) return;
  const frame = {
    page: state.page,
    modal: state.modal,
    checkoutStep: state.modal === "checkout" ? state.checkoutStep : null,
    editCartIndex: state.editCartIndex,
    productId: state.modal === "item" ? state.selectedProduct?.id : null,
    selectedOptions: state.selectedOptions,
    itemNote: state.itemNote,
    itemQty: state.itemQty,
    returnToCheckout: state.returnToCheckout,
    orderId: state.page === "tracking" ? state.activeOrderId : null,
    outletId: state.outletId,
    scroll: scrollY,
    sheetScroll: sheetScroller()?.scrollTop || 0,
  };
  const key = JSON.stringify([
    frame.page,
    frame.modal,
    frame.checkoutStep,
    frame.productId,
    frame.orderId,
  ]);
  const existing = orderingHistory.findLastIndex(
    (entry, index) =>
      index <= historyIndex &&
      entry.key === key &&
      entry.frame.outletId === frame.outletId,
  );
  if (existing >= 0) {
    if (existing !== historyIndex)
      frame.sheetScroll = orderingHistory[existing].frame.sheetScroll;
    orderingHistory[existing].frame = frame;
    if (existing !== historyIndex) {
      restoringHistory = true;
      history.go(existing - historyIndex);
    }
    return;
  }
  const next = historyIndex + 1;
  orderingHistory.splice(next, orderingHistory.length, { key, frame });
  const data = { orderingRun: historyRun, orderingIndex: next };
  const url = new URL(location.href);
  if (frame.page === "tracking" && currentOrder()?.kitchenId)
    url.searchParams.set("order", currentOrder().kitchenId);
  else url.searchParams.delete("order");
  if (historyIndex < 0) history.replaceState(data, "", url);
  else history.pushState(data, "", url);
  historyIndex = next;
}
window.addEventListener("popstate", (event) => {
  if (event.state?.orderingRun !== historyRun) return;
  const entry = orderingHistory[event.state.orderingIndex];
  if (!entry) return;
  historyIndex = event.state.orderingIndex;
  if (pendingConfirmation) {
    state.activeOrderId = pendingConfirmation;
    pendingConfirmation = null;
    restoringHistory = false;
    render();
    scrollTo(0, 0);
    return;
  }
  const { frame } = entry;
  const previousPage = state.page;
  const sameOutlet = frame.outletId === state.outletId;
  const mayRestore = sameOutlet && !submitting;
  const product =
    mayRestore && frame.productId ? itemById(frame.productId) : null;
  const usableItem =
    frame.modal !== "item" ||
    (product &&
      (frame.editCartIndex < 0 ||
        state.cart[frame.editCartIndex]?.productId === frame.productId));
  state.page = mayRestore ? frame.page : "menu";
  state.modal =
    mayRestore &&
    usableItem &&
    (frame.modal !== "checkout" || state.cart.length)
      ? frame.modal
      : null;
  state.checkoutStep = state.modal === "checkout" ? frame.checkoutStep : null;
  if (state.modal === "schedule") {
    scheduleDays = scheduleOptions(activeOutlet(), state.orderType);
    selectedSchedule = state.checkout.slot;
  }
  state.selectedProduct = state.modal === "item" ? product : null;
  state.selectedOptions = frame.selectedOptions;
  state.itemNote = frame.itemNote;
  state.itemQty = frame.itemQty;
  state.editCartIndex = state.modal === "item" ? frame.editCartIndex : -1;
  state.returnToCheckout = !!state.modal && frame.returnToCheckout;
  if (frame.orderId && state.page === "tracking")
    state.activeOrderId = frame.orderId;
  if (state.modal !== "scan") stopCamera();
  const restore = () => {
    try {
      restoringHistory = true;
      render();
      scrollTo({ top: frame.scroll, behavior: "instant" });
      const sheet = sheetScroller();
      if (sheet) sheet.scrollTop = frame.sheetScroll;
    } finally {
      restoringHistory = false;
    }
  };
  if (previousPage !== state.page) transitionPage(restore);
  else restore();
});
function sheetScroller() {
  return (
    $(".beely-sheet-scroll") ||
    $(".modal-backdrop:not(.checkout-underlay) .beely-checkout-content") ||
    $(".modal-backdrop:not(.checkout-underlay):not(.outlet-underlay):not(.beely-sheet-exit) .dialog")
  );
}
let previousModal = null,
  previousCheckoutStep = null,
  focusBack = null;
function render() {
  if (genieMode?.enabled && state.genie?.outlet !== state.outletId)
    void refreshGenieMenu();
  void refreshGenieQuote();
  if (
    state.preferences &&
    !["order-settings", "schedule"].includes(state.modal)
  ) {
    const { slot, ...rest } = state.preferences;
    Object.assign(state, rest);
    state.checkout.slot = slot;
    state.preferences = null;
  }
  const old = sheetScroller();
  const previousBackdrop = $(".modal-backdrop:not(.checkout-underlay):not(.outlet-underlay):not(.beely-sheet-exit)");
  const checkoutOffset = $(".beely-checkout-content")?.scrollTop || 0;
  const stacking = state.returnToCheckout && state.modal !== "checkout" && state.cart.length;
  const wasStacked = !!$(".checkout-underlay");
  const checkoutStep = state.modal === "checkout" ? state.checkoutStep : null;
  const same =
    state.modal &&
    state.modal === previousModal &&
    checkoutStep === previousCheckoutStep;
  const activeFrame = orderingHistory[historyIndex]?.frame;
  if (!restoringHistory && activeFrame && old)
    activeFrame.sheetScroll = old.scrollTop;
  const offset = same ? old?.scrollTop : 0;
  const left = $(".cat-line")?.scrollLeft || 0;
  const focused = document.activeElement;
  if (!previousModal && state.modal) focusBack = focused?.dataset;
  const target = same
    ? focused?.dataset
    : !state.modal && previousModal
      ? focusBack
      : null;
  if (!["order-settings", "schedule"].includes(state.modal) && adjust())
    toast("Your basket was updated to match this menu.");
  renderContent();
  const checkoutBody = $(".beely-checkout-content");
  if (checkoutBody && (stacking || wasStacked)) checkoutBody.scrollTop = checkoutOffset;
  const confirmation = renderConfirm();
  if (confirmation) app.insertAdjacentHTML("beforeend", confirmation);
  const sheet = $(".modal-backdrop:not(.checkout-underlay):not(.outlet-underlay):not(.beely-sheet-exit) .dialog");
  if (!same)
    animateSheet(
      (state.modal === "confirm-outlet" && previousModal === "outlets") || (stacking && previousBackdrop?.classList.contains("beely-checkout")) ? null : previousBackdrop,
      (previousModal === "confirm-outlet" && state.modal === "outlets") || (wasStacked && state.modal === "checkout") ? null : $(".modal-backdrop:not(.checkout-underlay):not(.outlet-underlay):not(.beely-sheet-exit)"),
      app,
      () => handleAction("close", { dataset: {} }),
    );
  else $(".modal-backdrop:not(.checkout-underlay):not(.outlet-underlay):not(.beely-sheet-exit) .dialog")?.style.setProperty("animation", "none");
  if (sheet && state.modal === "schedule")
    bindDateTimeSheet(sheet, scheduleDays, (value) => {
      selectedSchedule = value;
    });
  document.body.classList.toggle("has-sheet", !!sheet);
  for (const node of app.children)
    node.inert =
      node.classList.contains("beely-sheet-exit") ||
      node.classList.contains("checkout-underlay") ||
      node.classList.contains("outlet-underlay") ||
      (!!sheet && !node.classList.contains("modal-backdrop"));
  if (sheet) {
    sheet.setAttribute("role", "dialog");
    sheet.setAttribute("aria-modal", "true");
    sheet.setAttribute(
      "aria-label",
      sheet.querySelector("h2")?.textContent || "Order options",
    );

    if (same) {
      sheet.style.animation = "none";
      const scroller = sheetScroller();
      if (scroller) scroller.scrollTop = offset || 0;
    } else {
      sheet.tabIndex = -1;
      sheet.focus({ preventScroll: true });
    }
  }
  if ($(".cat-line")) $(".cat-line").scrollLeft = left;
  if (target?.action)
    $$("[data-action]", sheet || app)
      .find((x) => Object.keys(target).every((k) => target[k] === x.dataset[k]))
      ?.focus({ preventScroll: true });
  previousModal = state.modal;
  previousCheckoutStep = checkoutStep;
  recordOrderingNavigation();
}
document.addEventListener("keydown", (e) => {
  const sheet = $(".modal-backdrop:not(.checkout-underlay):not(.outlet-underlay):not(.beely-sheet-exit) .dialog");
  if (!sheet || e.key !== "Tab") return;
  const controls = $$(
    "button:enabled,input,select,textarea,a[href]",
    sheet,
  ).filter((node) => node.getClientRects().length);
  if (!controls.length) return;
  if (
    e.shiftKey &&
    (document.activeElement === controls[0] || document.activeElement === sheet)
  ) {
    e.preventDefault();
    controls.at(-1).focus();
  } else if (!e.shiftKey && document.activeElement === controls.at(-1)) {
    e.preventDefault();
    controls[0].focus();
  }
});
let catalogRequest;
async function refreshCatalog(force = false) {
  if (genieMode?.enabled) return;
  if (catalogRequest) return catalogRequest;
  catalogRequest = kitchenRequest("catalog")
    .then(({ settings: next }) => {
      const changed = Object.keys(settings).some(
        (id) => settings[id].revision !== next[id].revision,
      );
      if (submitting && !force) return;
      if (!changed) {
        const time = orderTime(
          state.orderType === "dinein" ? "asap" : state.checkout.slot,
        );
        if (
          state.page === "menu" &&
          !state.modal &&
          menuProducts().some((p) => p.from) &&
          time !== state.lastMinute
        ) {
          state.lastMinute = time;
          render();
        }
        return;
      }
      Object.assign(settings, next);
      if (state.modal === "checkout") state.checkoutStep = null;
      if (state.modal === "scan") {
        adjust();
        return;
      }
      if (state.page === "profile" && !state.modal) {
        adjust();
        return;
      }
      render();
    })
    .catch(() => {})
    .finally(() => (catalogRequest = null));
  return catalogRequest;
}
if ("BroadcastChannel" in window)
  new BroadcastChannel("cmg-menu").onmessage = () => refreshCatalog();
document.addEventListener("visibilitychange", () => {
  if (!document.hidden) {
    refreshCatalog();
    syncPublishedTheme();
  }
});
setInterval(() => {
  if (!document.hidden && !submitting && state.page === "menu") {
    refreshCatalog();
    syncPublishedTheme();
  }
}, 30000);
loadPublishedThemes()
  .then(() => {
    if (!state.modal) render();
  })
  .catch(() => {});
matchMedia("(prefers-color-scheme: dark)").addEventListener("change", () =>
  applyBrandTheme(config()?.theme),
);
genieRequest().then((mode) => {
  genieMode = mode;
  if (mode.enabled) {
    void refreshGenieMenu();
    render();
  } else refreshCatalog();
}).catch(() => refreshCatalog());
const initialCategory = new URLSearchParams(location.search).get("category");
if (initialCategory && activeBrand().categories.includes(initialCategory))
  state.category = initialCategory;
render();

const kitchenInFlight = new Set();
function kitchenLabel(order) {
  if (!order.kitchenId)
    return "This older demo order was not sent to the kitchen board.";
  if (kitchenMessages.has(order.kitchenId))
    return esc(kitchenMessages.get(order.kitchenId));
  return order.kitchenSync === "pending"
    ? "Waiting for the demo kitchen connection."
    : "Live demo kitchen updates. No payment or POS connection.";
}
async function refreshKitchen(manual = false, selected = null) {
  const order = selected || currentOrder();
  if (order?.demoPayment) {
    const elapsed = Date.now() - Date.parse(order.createdAt);
    const status = elapsed >= 60000 ? "ready" : elapsed >= 15000 ? "preparing" : "confirmed";
    if (order.status !== status) { order.status = status; persist(); if (["tracking","orders"].includes(state.page) && !state.modal) render(); }
    return;
  }
  if (
    !order?.kitchenId || order.genie ||
    kitchenInFlight.has(order.kitchenId) ||
    (order.status === "completed" && !manual)
  )
    return;
  kitchenInFlight.add(order.kitchenId);
  const oldStatus = order.status,
    oldSync = order.kitchenSync,
    oldMessage = kitchenMessages.get(order.kitchenId);
  try {
    const result =
      order.kitchenSync === "pending"
        ? await publishOrder(order)
        : await kitchenStatus(order);
    kitchenMessages.delete(order.kitchenId);
    order.status = result.status;
    order.kitchenSync = "synced";
    if (oldStatus !== order.status || oldSync !== order.kitchenSync) persist();
  } catch (error) {
    kitchenMessages.set(
      order.kitchenId,
      error.status === 404
        ? "This demo order is no longer on the kitchen server. Its history is still on this device."
        : order.kitchenSync === "pending"
          ? "Not sent to the kitchen yet. Run the local server and retry."
          : "Kitchen connection interrupted. Showing the last status.",
    );
  } finally {
    kitchenInFlight.delete(order.kitchenId);
    if (
      ["tracking", "orders"].includes(state.page) &&
      !state.modal &&
      (manual ||
        oldStatus !== order.status ||
        oldSync !== order.kitchenSync ||
        oldMessage !== kitchenMessages.get(order.kitchenId))
    )
      render();
  }
}
setInterval(() => {
  if (!document.hidden && state.page === "tracking") refreshKitchen();
  else if (!document.hidden && state.page === "orders")
    state.orders
      .filter((o) => o.status !== "completed")
      .slice(0, 6)
      .forEach((o) => refreshKitchen(false, o));
}, 2000);
document.addEventListener("visibilitychange", () => {
  if (!document.hidden && state.page === "tracking") refreshKitchen();
  else if (!document.hidden && state.page === "orders")
    state.orders
      .filter((o) => o.status !== "completed")
      .slice(0, 6)
      .forEach((o) => refreshKitchen(false, o));
});
function showVoice() {
  if (state.page !== "menu") return;
  const brand = activeBrand();
  openVoice({
    products: menuProducts(),
    brand: brand.name,
    price: productPrice,
    add(rows) {
      if (
        rows.length + state.cart.length > 30 ||
        state.brandId !== brand.id ||
        state.cart.some((l) => l.brandId !== brand.id)
      )
        return false;
      const resolved = rows.map((row) => ({ row, p: itemById(row.id) }));
      if (
        resolved.some(
          ({ row, p }) =>
            !p || p.available === false || validateOptions(p, row.options),
        )
      )
        return false;
      for (const { row, p } of resolved) addLine(p, row.qty, row.options);
      render();
      toast("Voice suggestions added to your basket");
      return true;
    },
    review(row) {
      if (state.brandId !== brand.id || !itemById(row.id)) return;
      openItem(row.id);
      state.itemQty = row.qty;
      state.selectedOptions = row.options;
      render();
    },
  });
}
