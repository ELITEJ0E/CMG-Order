import QRCode from "qrcode";
import { brands, appConfig, findOutlet, foodImage } from "./data.js";
import { qrLink as tableUrl } from "./emp";
import { settings, methodName, methods } from "./catalog.js";
import { kitchenRequest } from "./kitchen-client.js";

const el = <T extends HTMLElement = HTMLElement>(id: string) =>
  document.getElementById(id) as T;
const outlet = el<HTMLSelectElement>("outlet"),
  table = el<HTMLInputElement>("table"),
  edit = el<HTMLFormElement>("edit");
const login = el<HTMLFormElement>("login");
type Item = { available: boolean; price: number; from: string; until: string };
type Config = {
  revision: number;
  open: boolean;
  prep: number;
  methods: string[];
  offers: string[];
  items: Record<string, Item>;
};
let pin = "",
  current = "",
  dirty = false,
  epoch = 0;
let statusTimer: number | undefined;
function announce(s: string) {
  clearTimeout(statusTimer);
  el("message").textContent = s;
  if (s)
    statusTimer = window.setTimeout(
      () => (el("message").textContent = ""),
      6000,
    );
}
const access = () => ({ "x-kitchen-pin": pin });
outlet.innerHTML = brands
  .map(
    (b) =>
      `<optgroup label="${b.name}">${b.outlets.map((o) => `<option value="${o.id}">${b.short} · ${o.name}</option>`).join("")}</optgroup>`,
  )
  .join("");
function check(name: string, label: string, selected: boolean) {
  return `<label class="switch"><input type="checkbox" name="${name}" ${selected ? "checked" : ""}>${label}</label>`;
}
function draw() {
  const { brand } = findOutlet(current)!;
  const c: Config = settings[current];
  dirty = false;
  edit.innerHTML = `<section><h2>Order settings</h2>
 <div class="line">${check("open", "Accept orders", c.open)}<label>Prep time (min)<input type="number" name="prep" min="5" max="180" required value="${c.prep}"></label></div>
 <div class="checks">${methods.map((m) => check(m, methodName[m as keyof typeof methodName], c.methods.includes(m))).join("")}</div></section>
 <section><h2>Vouchers</h2>${Object.entries(appConfig.coupons)
   .map(([code, v]) =>
     check(code, code + " · " + v.label, c.offers.includes(code)),
   )
   .join("")}</section>
 <section><h2>Menu</h2><p>Base prices in RM. Leave times empty for all day. Times use Kuala Lumpur time.</p>
 ${brand.products
   .map(
     (
       p,
     ) => `<div class="dish"><img src="${foodImage(p.image)}" alt=""><b>${p.name}<small>${p.code} · ${p.category}</small></b>
 <input aria-label="Price of ${p.name}" type="number" name="price-${p.id}" min="0.01" max="9999" step="0.01" required value="${c.items[p.id].price.toFixed(2)}">${check("on-" + p.id, "Available", c.items[p.id].available)}
<details class="time" ${c.items[p.id].from ? "open" : ""}><summary>Serving hours</summary>
<div class="checks"><label>From <input type="time" name="from-${p.id}" value="${c.items[p.id].from}"></label>
<label>Until <input type="time" name="until-${p.id}" value="${c.items[p.id].until}"></label></div></details></div>`,
   )
   .join("")}</section>
 <div class="bar"><button type="button" id="reload">Reload outlet</button><button class="primary-button">Save changes</button></div>`;
  el("reload").onclick = () => {
    if (!dirty || confirm("Discard your unsaved edits?")) load();
  };
  generate();
}
let qrGeneration = 0;
async function generate() {
  const id = ++qrGeneration;
  const o = findOutlet(current)!.outlet;

  const preview = el("qr"),
    link = el<HTMLAnchorElement>("open"),
    save = el<HTMLAnchorElement>("download");
  el("target").textContent = o.name;
  preview.replaceChildren();
  save.hidden = link.hidden = el("copy").hidden = !table.validity.valid;
  if (!table.validity.valid) return;
  const url = tableUrl(location.origin, o, table.valueAsNumber);
  const svg = await QRCode.toString(url, {
    type: "svg",
    margin: 4,
    errorCorrectionLevel: "M",
    color: { dark: "#141414", light: "#FFFFFF" },
  });
  if (id !== qrGeneration) return;
  preview.innerHTML = svg;
  link.href = url;
  save.download = current + "-table-" + table.value + ".svg";
  save.href = "data:image/svg+xml;charset=utf-8," + encodeURIComponent(svg);
}
el("copy").onclick = async () => {
  const link = el<HTMLAnchorElement>("open").href;
  try {
    await navigator.clipboard.writeText(link);
    announce("Table link copied");
  } catch {
    prompt("Copy table link", link);
  }
};
table.oninput = generate;
outlet.onchange = () => {
  if (dirty && !confirm("Discard unsaved changes?")) {
    outlet.value = current;
    return;
  }
  current = outlet.value;
  announce("");
  draw();
};
edit.oninput = () => {
  dirty = true;
  announce("");
};
async function load(config?: Config) {
  const version = ++epoch;
  const busy = [
    ...document.querySelectorAll<
      HTMLInputElement | HTMLSelectElement | HTMLButtonElement
    >("#edit input,#edit button,#outlet,#login button"),
  ];
  busy.forEach((x) => (x.disabled = true));
  try {
    const data = await kitchenRequest("office", {
      headers: access(),
      ...(config
        ? { method: "PATCH", body: { outletId: current, config } }
        : {}),
    });
    if (epoch !== version) return;
    Object.assign(settings, data.settings);
    login.hidden = true;
    el("control").hidden = el("end").hidden = false;
    current = outlet.value;
    draw();
    announce(
      config ? "Saved. The menu will update when customers return." : "",
    );
    if (config && "BroadcastChannel" in window) {
      const channel = new BroadcastChannel("cmg-menu");
      channel.postMessage(current);
      channel.close();
    }
  } catch (e) {
    if (epoch === version) announce((e as Error).message);
  } finally {
    busy.forEach((x) => (x.disabled = false));
  }
}
edit.onsubmit = (e) => {
  e.preventDefault();
  const data = new FormData(edit);
  const c: Config = structuredClone(settings[current]);
  c.open = data.has("open");
  c.prep = Number(data.get("prep"));
  c.methods = methods.filter((x) => data.has(x));
  c.offers = Object.keys(appConfig.coupons).filter((x) => data.has(x));
  for (const [id, p] of Object.entries(c.items)) {
    p.price = Number(data.get("price-" + id));
    p.available = data.has("on-" + id);
    p.from = String(data.get("from-" + id) || "");
    p.until = String(data.get("until-" + id) || "");
  }
  load(c);
};
login.onsubmit = (e) => {
  e.preventDefault();
  const input = el<HTMLInputElement>("pin");
  pin = input.value;
  input.value = "";
  load();
};
el("end").onclick = () => {
  if (!dirty || confirm("Discard unsaved changes?")) {
    epoch++;
    pin = "";
    location.reload();
  }
};
window.addEventListener("beforeunload", (e) => {
  if (dirty) {
    e.preventDefault();
    e.returnValue = true;
  }
});
