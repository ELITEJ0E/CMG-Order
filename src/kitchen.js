import { scheduledTimestamp } from "./schedule.js";
import { brands } from "./data.js";
import { kitchenRequest } from "./kitchen-client.js";
const $ = (id) => document.getElementById(id);
const escape = (s) =>
  String(s ?? "").replace(
    /[&<>"']/g,
    (c) =>
      ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[
        c
      ],
  );
const filter = $("outlet-filter"),
  live = $("kitchen-live"),
  board = $("kitchen-board"),
  login = $("kitchen-login"),
  terminal = $("kitchen-connection"),
  error = $("kitchen-error");
filter.innerHTML =
  '<option value="">All outlets</option>' +
  brands
    .flatMap((b) =>
      b.outlets.map(
        (o) =>
          '<option value="' +
          escape(o.id) +
          '">' +
          escape(b.short + " · " + o.name) +
          "</option>",
      ),
    )
    .join("");
const columns = [
  ["New orders", ["received", "confirmed"]],
  ["Preparing", ["preparing"]],
  ["Ready", ["ready"]],
  ["Completed", ["completed"]],
];
const steps = {
  received: ["confirmed", "Accept order"],
  confirmed: ["preparing", "Start preparing"],
  preparing: ["ready", "Mark ready"],
  ready: ["completed", "Complete order"],
};
let pin = "",
  orders = [],
  signature = "",
  epoch = 0;
function draw() {
  const visible = orders.filter(
    (o) => !filter.value || o.outletId === filter.value,
  );
  const next = JSON.stringify(visible);
  if (next === signature) return;
  const active = document.activeElement?.dataset?.id;
  signature = next;
  board.innerHTML = columns
    .map(([title, states]) => {
      const rows = visible.filter((o) => states.includes(o.status));
      return (
        '<section class="kitchen-column"><h2>' +
        title +
        ' <span class="status-pill">' +
        rows.length +
        "</span></h2>" +
        (rows
          .map((o) => {
            const label =
              o.orderType === "dinein"
                ? "Table " + o.table
                : o.orderType === "pickup"
                  ? "Pick-up"
                  : "Delivery";
            const step = steps[o.status];
            const lines = o.items
              .map(
                (i) =>
                  "<li><b>" +
                  i.qty +
                  " × " +
                  escape(i.name) +
                  "</b>" +
                  (i.choices.length
                    ? "<small>" + escape(i.choices.join(" · ")) + "</small>"
                    : "") +
                  (i.note
                    ? "<small>Note: " + escape(i.note) + "</small>"
                    : "") +
                  "</li>",
              )
              .join("");
            return (
              '<article class="kitchen-ticket"><strong>' +
              escape(o.ref) +
              " · " +
              escape(label) +
              "</strong><small>" +
              escape(o.brandName + " · " + o.outletName) +
              "</small><small>" +
              escape(
                new Date(o.createdAt).toLocaleTimeString([], {
                  hour: "2-digit",
                  minute: "2-digit",
                }),
              ) +
              "</small>" +
              (o.slot && o.slot !== "asap"
                ? "<b>Scheduled · " +
                  escape(
                    new Date(
                      scheduledTimestamp(o.slot, Date.parse(o.createdAt)) ??
                        Date.parse(o.createdAt),
                    ).toLocaleTimeString([], {
                      hour: "2-digit",
                      minute: "2-digit",
                    }),
                  ) +
                  "</b>"
                : "") +
              (o.orderNote ? "<p>" + escape(o.orderNote) + "</p>" : "") +
              "<ul>" +
              lines +
              "</ul>" +
              (step
                ? '<button class="primary-button" data-id="' +
                  escape(o.id) +
                  '" data-status="' +
                  step[0] +
                  '">' +
                  step[1] +
                  "</button>"
                : "") +
              "</article>"
            );
          })
          .join("") || '<p class="kitchen-empty">No orders here.</p>') +
        "</section>"
      );
    })
    .join("");
  if (active)
    [...board.querySelectorAll("button")]
      .find((b) => b.dataset.id === active)
      ?.focus();
}
function disconnect() {
  epoch++;
  pin = "";
  orders = [];
  signature = "";
  board.replaceChildren();
  live.hidden = true;
  login.hidden = false;
  terminal.textContent = "Not connected";
}
async function refresh() {
  if (!pin) return;
  const version = ++epoch;
  try {
    const data = await kitchenRequest("kitchen", {
      headers: { "x-kitchen-pin": pin },
    });
    if (version !== epoch) return;
    orders = data.orders;
    error.textContent = "";
    terminal.textContent = "Connected · Demo only";
    login.hidden = true;
    live.hidden = false;
    draw();
  } catch (e) {
    if (version !== epoch) return;
    if (e.status === 401) {
      disconnect();
      error.textContent = "That staff code did not match. Check the terminal.";
    } else {
      terminal.textContent = "Connection interrupted";
      error.textContent = e.message;
    }
  }
}
$("staff-form").addEventListener("submit", (e) => {
  e.preventDefault();
  pin = $("staff-code").value;
  $("staff-code").value = "";
  refresh();
});
$("disconnect").addEventListener("click", () => {
  disconnect();
  error.textContent = "";
});
filter.addEventListener("change", draw);
board.addEventListener("click", async (e) => {
  const button = e.target.closest("button[data-id]");
  if (!button || !pin) return;
  button.disabled = true;
  try {
    await kitchenRequest("orders/" + button.dataset.id + "/status", {
      method: "PATCH",
      headers: { "x-kitchen-pin": pin },
      body: { status: button.dataset.status },
    });
    await refresh();
  } catch (e) {
    error.textContent = e.message;
  } finally {
    button.disabled = false;
  }
});
setInterval(() => {
  if (!document.hidden) refresh();
}, 2200);
document.addEventListener("visibilitychange", () => {
  if (!document.hidden) refresh();
});
