import { randomUUID } from "node:crypto";

const routes = {
  menu: ["GET", "menu"],
  business: ["GET", ""],
  quote: ["POST", "orders/quote"],
  order: ["POST", "orders"],
  code: ["POST", "customer/code"],
  verify: ["POST", "customer/verify"],
  standing: ["GET", "customer/standing"],
  logout: ["POST", null],
};

const api = process.env.CMG_BACKOFFICE_API_URL?.replace(/\/+$/, "");
const outlets = Object.fromEntries(
  Object.entries(JSON.parse(process.env.CMG_GENIE_OUTLETS || "{}")).filter(
    ([id, entry]) =>
      /^[a-z0-9-]+$/.test(id) &&
      /^[a-z0-9-]+$/.test(entry?.business || "") &&
      /^[a-zA-Z0-9_-]{1,32}$/.test(entry?.store || ""),
  ),
);
const enabled = !!api && Object.keys(outlets).length > 0;

function publishedImage(image) {
  if (typeof image !== "string" || !image) return undefined;
  try {
    const portal = process.env.CMG_BACKOFFICE_PORTAL_URL || api;
    const target = /^[a-z][\w+.-]*:|^\//i.test(image) ? image : "/uploads/" + image;
    const url = new URL(target, new URL(portal).origin);
    if (["http:", "https:"].includes(url.protocol) && !url.username && !url.password)
      return url.href;
  } catch {}
  return undefined;
}

function send(res, status, data, cookies = []) {
  res.writeHead(status, {
    "content-type": "application/json",
    "cache-control": "no-store",
    ...(cookies.length ? { "set-cookie": cookies } : {}),
  });
  res.end(JSON.stringify(data));
}

function cookieValue(req, name) {
  return req.headers.cookie
    ?.split(";")
    .map((part) => part.trim())
    .find((part) => part.startsWith(name + "="))
    ?.slice(name.length + 1);
}

async function readBody(req) {
  const chunks = [];
  let size = 0;
  for await (const chunk of req) {
    size += chunk.length;
    if (size > 65536) throw new Error("Request too large.");
    chunks.push(chunk);
  }
  const body = JSON.parse(Buffer.concat(chunks).toString() || "{}");
  if (!body || typeof body !== "object" || Array.isArray(body))
    throw new Error("Invalid request.");
  return body;
}

export async function genieApi(req, res, url) {
  if (url.pathname === "/api/genie" && req.method === "GET")
    return send(res, 200, {
      enabled,
      outlets: enabled ? Object.keys(outlets) : [],
      dummyPayment: process.env.CMG_GENIE_DUMMY_PAYMENT === "1",
    });
  const match = /^\/api\/genie\/([a-z0-9-]+)\/([a-z]+)$/.exec(url.pathname);
  const entry = match && Object.hasOwn(outlets, match[1]) && outlets[match[1]];
  const action = match?.[2];
  const route = action && Object.hasOwn(routes, action) && routes[action];
  if (!enabled || !entry || !route || req.method !== route[0])
    return send(res, 404, { message: "This Genie connection is unavailable." });

  const origin = process.env.CMG_PUBLIC_ORIGIN || url.origin;
  if (
    req.method === "POST" &&
    (req.headers.origin !== origin ||
      req.headers["content-type"]?.split(";")[0] !== "application/json")
  )
    return send(res, 403, { message: "Use the storefront to continue." });
  const tokenName = "cmg_genie_" + entry.business.replaceAll("-", "_");
  const secure = origin.startsWith("https:") ? "; Secure" : "";
  const cookie = (name, value, age) =>
    `${name}=${value}; Path=/api/genie; HttpOnly; SameSite=Lax; Max-Age=${age}${secure}`;
  if (action === "logout") return send(res, 200, {}, [cookie(tokenName, "", 0)]);
  const member = cookieValue(req, tokenName);
  const deviceId = cookieValue(req, "cmg_genie_device");
  let body;
  let target;
  try {
    target = new URL(`${api}/businesses/${entry.business}${route[1] ? "/" + route[1] : ""}`);
    if (action === "menu") target.searchParams.set("store", entry.store);
    if (req.method === "POST") body = await readBody(req);
    if (["quote", "order", "verify"].includes(action)) body.store = entry.store;
    if (["code", "verify"].includes(action)) body.device_id = deviceId || randomUUID();
    if (action === "order" && process.env.CMG_GENIE_DUMMY_PAYMENT !== "1" &&
        !["pay_at_counter", null, undefined].includes(body.payment))
      return send(res, 422, { message: "Online payment is unavailable." });
  } catch {
    return send(res, 400, { message: "Invalid request." });
  }
  try {
    const response = await fetch(target, {
      method: req.method,
      redirect: "error",
      headers: {
        Accept: "application/json",
        ...(body ? { "content-type": "application/json" } : {}),
        ...(member ? { Authorization: "Bearer " + member } : {}),
      },
      body: body ? JSON.stringify(body) : undefined,
      signal: AbortSignal.timeout(12000),
    });
    const data = await response.json();
    if (response.status >= 500) throw new Error("Genie unavailable");
    const cookies = [];
    if (action === "code" && response.ok)
      cookies.push(cookie("cmg_genie_device", body.device_id, 31536000));
    if (action === "verify" && response.ok) {
      const seconds = Math.floor((Date.parse(data.expires_at) - Date.now()) / 1000);
      if (!(seconds > 0) || !/^[\w.-]+$/.test(data.token || ""))
        throw new Error("Invalid session");
      cookies.push(cookie(tokenName, data.token, seconds));
      return send(res, response.status, { member: data.member }, cookies);
    }
    if (action === "menu" && response.ok)
      for (const category of data.data?.menu?.categories || [])
        for (const item of category.items || [])
          item.image = publishedImage(item.image);
    if (response.status === 401)
      cookies.push(cookie(tokenName, "", 0));
    return send(res, response.status, data, cookies);
  } catch {
    return send(res, 502, { message: "The Genie service is unavailable. Please retry." });
  }
}
