import { engine } from "./beely-engine.js";
import { activeBrand, state } from "./store.js";

const preference = matchMedia("(prefers-color-scheme: dark)");
const fallback = engine.PRESETS.Beely;
let publishedThemes = {};

export async function loadPublishedThemes() {
  const response = await fetch("/assets/ordering-themes.json");
  if (response.ok) publishedThemes = await response.json();
}

const hex = /^#[\da-f]{6}$/i;

export function applyBrandTheme(published) {
  const theme = published ?? publishedThemes?.[activeBrand().id] ?? {};
  const preset = Object.hasOwn(engine.PRESETS, theme.preset)
    ? engine.PRESETS[theme.preset]
    : fallback;
  const settings = {
    ...preset.style,
    main: hex.test(theme.main) ? theme.main : preset.p,
    points:
      theme.points === "" || hex.test(theme.points) ? theme.points : preset.s,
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
  const root = document.documentElement;
  for (const [key, value] of Object.entries(vars))
    root.style.setProperty(key, value);
  root.dataset.beelyCorners = settings.corners;
  root.dataset.beelyGlass = String(settings.glass);
  root.dataset.beelyFinish = d.fin || "none";
  root.style.colorScheme = settings.scheme;
  const logo = theme.logo;
  return typeof logo === "string" && /^(\/(?!\/)|https:\/\/)/i.test(logo)
    ? logo
    : activeBrand().logo || "";
}

export function orderMode(type = state.orderType) {
  return { dinein: "Dine in", pickup: "Takeaway", delivery: "Delivery" }[type];
}

export function collectionTime(order) {
  const time = new Date(Date.parse(order.createdAt) + order.eta * 60000);
  return new Intl.DateTimeFormat("en-MY", {
    weekday: "short",
    hour: "numeric",
    minute: "2-digit",
    timeZone: "Asia/Kuala_Lumpur",
  }).format(time);
}
