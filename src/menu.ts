import {
  activeBrand,
  activeOutlet,
  menuProducts,
  state,
  t,
  config,
} from "./store.js";
import { foodImage } from "./data.js";
import { voiceButton } from "./voice-ui.js";
import { methodName } from "./catalog.js";
type Icon = (key: string, size?: number) => string;
type Dish = ReturnType<typeof menuProducts>[number] & {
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
  let items = menuProducts().filter((p) => {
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
  return `<div class="result-title"><h2>${escape(title)} <small aria-live="polite">${items.length}</small></h2><button data-action="sort">${icon("filter", 16)} ${state.sort === "price" ? "Price ↑" : "Recommended"}</button></div>${grid(items)}`;
}
export function card(p: Dish, icon: Icon, money: (n: number) => string) {
  const sold = p.available === false,
    liked = state.favorites.includes(p.id),
    qty = (state.cart as BasketItem[])
      .filter((x) => x.productId === p.id)
      .reduce((v, x) => v + x.qty, 0);
  return `<article class="dish-tile ${sold ? "unavailable" : ""}">
 <button class="tile-main" data-action="item" data-id="${p.id}" ${sold ? "disabled" : ""}>
 <div class="tile-image"><img loading="lazy" src="${foodImage(p.image)}" alt=""><span>${sold ? (p.timed ? p.from + " to " + p.until : "Sold out") : escape(p.labels[0])}</span></div>
 <div class="tile-copy"><small>${p.code} · ${escape(p.category)}</small><strong>${escape(state.language === "zh" ? p.local : p.name)}</strong>
 <p>${escape(p.description)}</p><div class="price">${money(p.price)}${sold ? "" : `<b>${qty ? qty + " " : ""}+ </b>`}</div></div></button>
 <button data-action="favorite" class="save-dish" aria-label="Favourite ${escape(p.name)}" aria-pressed="${liked}" data-id="${p.id}">${icon("heart", 18)}</button>
 </article>`;
}
export function menu(grid: (items: Dish[]) => string, icon: Icon) {
  const brand = activeBrand(),
    outlet = activeOutlet(),
    cfg = config();
  const recent = state.orders.findIndex(
    (x: { outletId: string }) => x.outletId === outlet.id,
  );
  const here =
    state.orderType === "dinein"
      ? `Table ${state.table} · ${state.partySize} pax`
      : methodName[state.orderType as keyof typeof methodName];
  return `<section class="cover" style="--scene:url('${brand.heroImage}')">
 <div><div class="cover-kicker" data-open="${cfg.open}"><i></i>${cfg.open ? "Taking orders" : "Paused"}<span>·</span>${icon("clock", 15)} ${cfg.prep} min</div>
 <h1>${escape(brand.name)}</h1>
 <button data-action="outlets">${icon("pin", 17)} ${escape(outlet.name)} <span>⌄</span></button></div>
 </section>
 <div class="visit"><button data-action="order-settings">${icon(state.orderType === "dinein" ? "scan" : "bag", 17)} ${here}${state.orderType !== "dinein" && state.checkout.slot !== "asap" ? " · +" + state.checkout.slot + " min" : ""} ⌄</button>
 <button data-action="offers">${icon("ticket", 19)} ${cfg.offers.includes("CMG10") ? "10% off · CMG10" : "Vouchers"} ›</button></div>
 ${state.badLink || !cfg.open || !cfg.methods.includes(state.orderType) ? `<div class="notice">${state.badLink ? "Invalid QR details. Select an outlet." : !cfg.open ? "This outlet has paused orders." : "Choose another order method."} <button class="text-action" data-action="${state.badLink || !cfg.open ? "outlets" : "order-settings"}">Change</button></div>` : ""}
 <div class="discovery"><div class="search-line">
 <label>${icon("search", 21)}<input type="search" id="menu-search" aria-label="Search all dishes" placeholder="${state.language === "zh" ? "搜索餐点或编号" : "Search dishes or item codes"}" value="${escape(state.query)}" autocomplete="off" enterkeyhint="search"></label>
 ${voiceButton()}<button class="filter-btn" aria-label="Filters" data-action="filters" aria-pressed="${!!state.dietFilter || state.menuView === "favorites"}">${icon("sliders", 19)}</button>
 </div><nav aria-label="Menu categories" class="cat-line">${categories()}</nav></div>
 ${recent < 0 ? "" : `<button class="recent" data-action="reorder" data-index="${recent}">${icon("clock", 17)} <span>${escape(state.orders[recent].items.map((i: BasketItem) => i.name).join(", "))}</span><b>Order again ›</b></button>`}
 <div class="browse-layout"><nav aria-label="Menu categories" class="rail">${categories()}</nav><div id="results">${results(grid, icon)}</div></div>`;
}
