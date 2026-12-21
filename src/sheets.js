import { bottomSheet } from "./bottom-sheet.ts";
import { closeControl } from "./controls.ts";
import {
  state,
  t,
  config,
  validity,
  productPrice,
  validateOptions,
} from "./store.js";
import { appConfig, getProduct, findOutlet } from "./data.js";
import { settings, availableAt, orderTime } from "./catalog.js";
const shell = (heading, html) =>
  `<div class="modal-backdrop" data-action="backdrop"><div class="dialog small">${closeControl()}<div class="dialog-content"><h2 class="dialog-title">${heading}</h2>${html}</div></div></div>`;
export function offers() {
  return shell(
    "Available vouchers",
    config()
      .offers.map((code) => {
        const reason = validity(code),
          on = state.coupon?.code === code;
        return `<div class="reward-tile"><div><strong>${code}</strong><small>${appConfig.coupons[code].label}</small>${reason ? `<small class="red">${reason}</small>` : ""}</div>
 <button class="secondary-button" data-action="offer" data-code="${code}" ${on || reason ? "disabled" : ""}>${on ? "Applied" : "Apply"}</button></div>`;
      })
      .join("") || "<p>No current offers for this outlet.</p>",
  );
}
export function filters(icon) {
  return bottomSheet(
    `<div class="dialog-content"><h2 id="item-title">Filter menu</h2><p>Search across all categories</p>${["Vegetarian", "Vegan"].map((d) => `<button class="option-choice ${state.dietFilter === d ? "selected" : ""}" data-action="diet" data-diet="${d}">${icon("leaf")} ${d} ${state.dietFilter === d ? "✓" : ""}</button>`).join("")}
 <button class="option-choice ${state.menuView === "favorites" ? "selected" : ""}" data-action="favorites-view">${icon("heart")} Favourites ${state.menuView === "favorites" ? "✓" : ""}</button>
 </div>`,
    `<div class="filter-actions"><button class="text-action" data-action="clear-filters">Reset</button><button class="primary-button" data-action="close">Show results</button></div>`,
    "Close filters",
  );
}
export function reorderInfo(order) {
  const match = findOutlet(order.outletId),
    cfg = settings[order.outletId];
  const items = order.items.map((line) => {
    const p = getProduct(order.brandId, line.productId),
      item = cfg?.items[line.productId];
    const available =
      match?.brand.id === order.brandId &&
      cfg?.open &&
      availableAt(
        item,
        orderTime(
          order.outletId === state.outletId && state.orderType !== "dinein"
            ? state.checkout.slot
            : "asap",
        ),
      ) &&
      p &&
      !validateOptions(p, line.options);
    return {
      ...line,
      available,
      unitPrice: available
        ? productPrice({ ...p, price: item.price }, line.options)
        : 0,
    };
  });
  return { match, items, valid: items.filter((i) => i.available) };
}
export function repeat(order, esc, money) {
  const { items, valid } = reorderInfo(order);
  return shell(
    "Order again",
    `<p>${esc(order.brandName)} · ${esc(order.outletName)}</p>
 ${items.map((i) => `<div class="reward-tile"><b>${i.qty} × ${esc(i.name)}</b><span>${i.available ? money(i.unitPrice * i.qty) : "Unavailable"}</span></div>`).join("")}
 <p>${valid.length < items.length ? "Unavailable items will be skipped. " : ""}${state.cart.length ? "This replaces your current basket. " : ""}Review the current prices and order method before checkout.</p>
 <button class="primary-button full" data-action="repeat-confirm" ${valid.length ? "" : "disabled"}>${state.cart.length ? "Replace basket" : "Add to basket"} · ${money(valid.reduce((s, i) => s + i.qty * i.unitPrice, 0))}</button>`,
  );
}
