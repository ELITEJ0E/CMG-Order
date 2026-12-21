import { scheduleLabel, scheduledTimestamp } from "./schedule.js";
import { engine } from "./beely-engine.js";
import { activeBrand, state } from "./store.js";

const preference = matchMedia("(prefers-color-scheme: dark)");
const fallback = engine.PRESETS.Beely;
let publishedThemes = {};
const remoteThemes = new Map();
const requests = new Map();

export function refreshPublishedTheme(brandId) {
  if (requests.has(brandId)) return requests.get(brandId);
  const request = fetch(
    "/api/storefront/themes/" + encodeURIComponent(brandId),
    {
      headers: { Accept: "application/json" },
      signal: AbortSignal.timeout(5200),
    },
  )
    .then(async (response) => {
      if (
        response.status === 204 ||
        !response.ok ||
        !response.headers.get("content-type")?.includes("application/json")
      )
        return false;
      const theme = await response.json();
      if (!theme?.tokens || typeof theme.tokens !== "object") return false;
      if (JSON.stringify(remoteThemes.get(brandId)) === JSON.stringify(theme))
        return false;
      remoteThemes.set(brandId, theme);
      return true;
    })
    .catch(() => false)
    .finally(() => requests.delete(brandId));
  requests.set(brandId, request);
  return request;
}

export async function loadPublishedThemes() {
  const response = await fetch("/assets/ordering-themes.json");
  if (response.ok) publishedThemes = await response.json();
}

const hex = /^#[\da-f]{6}$/i;

export function applyBrandTheme(published) {
  const brand = activeBrand();
  const remote = remoteThemes.get(brand.id);
  const theme = {
    ...(published ?? publishedThemes?.[brand.id]),
    ...remote?.appearance,
    ...remote,
  };
  const tokens = theme.tokens ?? {};
  const preset = Object.hasOwn(engine.PRESETS, theme.preset)
    ? engine.PRESETS[theme.preset]
    : fallback;
  const settings = {
    ...preset.style,
    main: hex.test(theme.main)
      ? theme.main
      : hex.test(tokens.action_primary)
        ? tokens.action_primary
        : preset.p,
    points:
      theme.points === "" || hex.test(theme.points)
        ? theme.points
        : hex.test(tokens.accent)
          ? tokens.accent
          : preset.s,
    tone: preset.tone,
    scheme: ["light", "dark"].includes(theme.scheme)
      ? theme.scheme
      : preference.matches
        ? "dark"
        : "light",
  };
  for (const [key, values] of Object.entries({
    temp: [0.08, 0.25, 0.5, 0.78, 0.9],
    tint: [0, 0.3, 0.65],
    amount: [1, 2, 3],
    corners: [0, 1, 2],
    finish: ["none", "grain", "paper", "dots"],
    finishLevel: [0, 1, 2],
    glass: [true, false],
    glassOpacity: [0.2, 0.5, 0.8],
  })) {
    if (values.includes(theme[key])) settings[key] = theme[key];
  }
  const { vars, d } = engine.themeVars(settings);
  // The current Back Office contract provides a resolved page colour, with no mode.
  // Preserve it when legible. The Beely engine supplies the other mode and guardrails.
  const page = tokens.background_page;
  if (
    hex.test(page) &&
    engine.cr(page, d.ink) >= 7 &&
    engine.cr(page, d.link) >= 4.5 &&
    engine.cr(page, d.action) >= (d.amount === 1 ? 1.4 : 3)
  ) {
    vars["--m-bg"] = page;
    if (
      hex.test(tokens.text_secondary) &&
      engine.cr(page, tokens.text_secondary) >= 4.5
    )
      vars["--m-muted"] = tokens.text_secondary;
  }
  if (
    hex.test(tokens.surface_white) &&
    engine.cr(tokens.surface_white, d.ink) >= 7
  )
    vars["--m-card"] = tokens.surface_white;
  const root = document.documentElement;
  root.style.setProperty("--store-logo", brand.logoColor || vars["--m-p"]);
  for (const [key, value] of Object.entries(vars))
    root.style.setProperty(key, value);
  root.dataset.beelyCorners = settings.corners;
  root.dataset.beelyGlass = String(settings.glass);
  root.dataset.beelyFinish = d.fin || "none";
  root.style.colorScheme = settings.scheme;
  if (typeof theme.logo === "string" && theme.logo) {
    try {
      const logo = new URL(theme.logo, location.origin);
      if (
        logo.protocol === "https:" ||
        (location.protocol === "http:" && logo.protocol === "http:")
      )
        return logo.href;
    } catch {
      // Use the brand's fallback mark for an invalid asset URL.
    }
  }
  return brand.logo || "";
}

export function orderMode(type = state.orderType) {
  return { dinein: "Dine in", pickup: "Takeaway", delivery: "Delivery" }[type];
}

export function collectionTime(order) {
  const placed = Date.parse(order.createdAt);
  const at =
    scheduledTimestamp(order.customer?.slot, placed) ??
    placed + order.eta * 60000;
  return scheduleLabel(
    new Date(at).toISOString().replace(/:\d\d\.\d{3}Z$/, ":00.000Z"),
  );
}
