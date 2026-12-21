import { scheduleLabel } from "./schedule.js";
import { controlIcon } from "./controls";
import { picker } from "./picker";
import {
  activeBrand,
  activeOutlet,
  menuProducts,
  state,
  t,
  config,
} from "./store.js";
import { foodImage, getBrand } from "./data.js";
type Icon = (key: string, size?: number) => string;
type Dish = ReturnType<typeof getBrand>["products"][number] & {
  available?: boolean;
  timed?: boolean;
  from?: string;
  until?: string;
};
type BasketItem = { qty: number; productId: string; name: string };
const escape = (x: unknown) =>
  String(x ?? "")
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;");
export function matching() {
  const query = state.query.trim().toLowerCase();
  const items = (menuProducts() as Dish[]).filter((p) => {
    const match = [
      p.code,
      p.name,
      p.local,
      p.category,
      p.description,
      ...p.labels,
    ]
      .join(" ")
      .toLowerCase()
      .includes(query);
    if (!match) return false;
    if (state.menuView === "favorites" && !state.favorites.includes(p.id))
      return false;
    if (state.dietFilter && !p.labels.includes(state.dietFilter)) return false;
    if (
      query ||
      state.menuView === "favorites" ||
      state.dietFilter ||
      state.category === "All"
    )
      return true;
    return state.category === "Popular"
      ? p.popular
      : p.category === state.category;
  });
  if (state.sort === "price") items.sort((a, b) => a.price - b.price);
  return items;
}
export function categories() {
  return ["Popular", "All", ...activeBrand().categories.slice(1)]
    .map((c) => {
      const on =
        !state.query &&
        !state.dietFilter &&
        state.menuView === "all" &&
        state.category === c;
      return `<button data-action="category" data-category="${escape(c)}" aria-pressed="${on}">${c === "All" ? t("all") : c === "Popular" && state.language === "zh" ? "热门" : escape(c)}</button>`;
    })
    .join("");
}
export function results(grid: (items: Dish[]) => string, icon: Icon) {
  const items = matching(),
    search = state.query.trim();
  const title = search
    ? "Search results"
    : state.menuView === "favorites"
      ? state.language === "zh"
        ? "收藏"
        : "Favourites"
      : state.dietFilter ||
        (state.category === "Popular"
          ? t("popular")
          : state.category === "All"
            ? t("all")
            : state.category);
  return `<div class="beely-section"><h2>${escape(title)}</h2><span aria-live="polite">${items.length} dishes</span></div>${grid(items)}`;
}
export function card(p: Dish, icon: Icon, money: (n: number) => string) {
  const sold = p.available === false,
    qty = (state.cart as BasketItem[])
      .filter((x) => x.productId === p.id)
      .reduce((v, x) => v + x.qty, 0);
  return `<article class="beely-dish">
    <img src="${foodImage(p.image)}" alt="" loading="lazy">
    ${qty ? `<span class="beely-quantity">${qty}</span>` : ""}
    <div><strong>${escape(state.language === "zh" ? p.local : p.name)}</strong>
    <p>${escape(p.description)}</p><b>${money(p.price)}</b></div>
    <button type="button" class="beely-add" data-action="item" data-id="${escape(p.id)}"
      aria-label="Add ${escape(p.name)}" ${sold ? "disabled" : ""}>${sold ? "—" : "+"}</button>
    ${sold ? `<small class="beely-stock">${p.timed ? escape(p.from + " to " + p.until) : "Sold out"}</small>` : ""}
  </article>`;
}
export function menu(
  grid: (items: Dish[]) => string,
  icon: Icon,
  logo: string,
) {
  const brand = activeBrand(),
    outlet = activeOutlet(),
    cfg = config();
  const when =
    state.orderType === "dinein"
      ? `Table ${state.table}`
      : scheduleLabel(state.checkout.slot);
  const mode = (id: string, label: string) =>
    `<button type="button" class="beely-mode ${state.orderType === id ? "active" : ""}" data-action="order-mode" data-mode="${id}"
      aria-pressed="${state.orderType === id}" ${cfg.methods.includes(id) ? "" : "disabled"}>${label}</button>`;
  return `<header class="beely-store">
    <div class="beely-logo">${logo ? `<img src="${escape(logo)}" alt="">` : escape(brand.initial)}</div>
    <div class="beely-identity"><h1>${escape(brand.name)}</h1><button data-action="outlets"><span>${escape(outlet.name)}</span>${controlIcon("down", 16)}</button>
    ${state.genie?.enabled && state.orderType !== "dinein"
      ? '<small>NOW</small>'
      : `<button data-action="order-settings" aria-haspopup="dialog"><span>${escape(when)}${state.orderType === "delivery" ? " · Delivery" : ""}</span>${controlIcon("down", 16)}</button>`}</div>
    <div class="beely-modes" data-mode="${state.orderType}" aria-label="Order type">${mode("dinein", "Dine in")}${mode("pickup", "Takeaway")}</div>
  </header>
  ${state.genie?.enabled && !state.genie.catalogue
    ? `<p class="beely-notice" role="status">${escape(state.genie.error || "Loading menu…")}</p>`
    : state.badLink || !cfg.open || !cfg.methods.includes(state.orderType) ? `<p class="beely-notice">${state.badLink ? "Invalid QR details. Select an outlet." : !cfg.open ? "This outlet has paused orders." : "This order type is unavailable at this outlet."}</p>` : ""}
  <div class="beely-controls">
    ${picker(
      "menu-category",
      "Menu category",
      ["Popular", "All", ...brand.categories.slice(1)].map((label) => [
        label,
        label,
      ]),
      state.category,
    )}
    <button data-action="filters" aria-pressed="${!!state.dietFilter}">${icon("sliders", 18)} Filters</button>
    <button class="beely-search" data-action="beely-search" aria-label="Search menu" aria-expanded="${state.searchOpen}">${icon("search", 20)}</button>
    <button class="beely-voice" data-action="voice-order" aria-label="Voice ordering" ${state.searchOpen ? "" : "hidden"}>🎙 Voice order</button>
    <input type="search" id="menu-search" aria-label="Search dishes" placeholder="Search dishes" value="${escape(state.query)}" ${state.searchOpen ? "" : "hidden"}>
  </div>
  <div id="results">${results(grid, icon)}</div>`;
}
