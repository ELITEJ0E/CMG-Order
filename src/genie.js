import { state, menuProducts } from "./store.js";

const serviceTypes = { dine_in: "dinein", eat_in: "dinein", pick_up: "pickup", take_away: "pickup", takeaway: "pickup" };

export async function genieRequest(outlet, route, body) {
  const response = await fetch(outlet ? `/api/genie/${outlet}/${route}` : "/api/genie", {
    method: body === undefined ? "GET" : "POST",
    headers: body === undefined ? {} : { "content-type": "application/json" },
    body: body === undefined ? undefined : JSON.stringify(body),
    signal: AbortSignal.timeout(14000),
  });
  const payload = await response.json();
  if (!response.ok)
    throw Object.assign(new Error(payload.message || "Genie is unavailable."), { status: response.status });
  return payload;
}

export function publishedMenu(business, payload, dummyPayment) {
  const products = (payload.menu?.categories || []).flatMap((category) =>
    category.items.map((item) => ({
      id: "genie-" + item.id,
      backendId: item.id,
      code: String(item.id),
      category: category.name,
      name: item.name,
      local: item.name,
      description: item.description || "",
      image: item.image,
      price: Number(item.price),
      labels: [],
      popular: true,
      options: (item.modifier_groups || []).map((group) => ({
        id: String(group.id),
        title: group.name,
        required: group.required,
        min: group.min_select || Number(group.required),
        max: group.max_select ?? group.options.length,
        choices: group.options.map((choice) => ({
          id: choice.name,
          name: choice.name,
          price: Number(choice.price),
        })),
      })),
    })),
  );
  const services = payload.store.service_types || [];
  return {
    products,
    name: business.name,
    store: payload.store,
    customers: business.customers?.cdp === true,
    redeem: business.customers?.redeem === true,
    methods: services.map((service) => serviceTypes[service.value]).filter(Boolean),
    services,
    payments: (payload.store.payment_channels || []).filter(
      (channel) => dummyPayment || channel.value === "pay_at_counter",
    ),
    dummyPayment,
  };
}

export function genieCart() {
  const catalogue = state.genie.catalogue;
  const service = catalogue.services.find((entry) => serviceTypes[entry.value] === state.orderType);
  return {
    service_type: service?.value,
    lines: state.cart.map((line) => {
      const item = menuProducts().find((product) => product.id === line.productId);
      if (!item) throw new Error("Remove unavailable items before continuing.");
      return {
        item_id: item.backendId,
        qty: line.qty,
        title: item.name.slice(0, 100),
        price: line.unitPrice,
        options: Object.values(line.options || {}).flat(),
      };
    }),
  };
}
