// Fetch only the public published theme for a known storefront brand.
import { brands } from "../src/data.js";

const isSlug = (value) =>
  typeof value === "string" && /^[a-z0-9]+(?:-[a-z0-9]+)*$/i.test(value);
const isHex = (value) =>
  typeof value === "string" && /^#[0-9a-f]{6}$/i.test(value);

export async function publishedTheme(brandId) {
  const brand = brands.find((entry) => entry.id === brandId);
  if (!brand) return null;
  const api = process.env.CMG_BACKOFFICE_API_URL;
  if (!api) return null;
  const aliases = JSON.parse(process.env.CMG_BACKOFFICE_BUSINESSES || "{}");
  const liveOutlets = JSON.parse(process.env.CMG_GENIE_OUTLETS || "{}");
  const live = brand.outlets.map((outlet) => liveOutlets[outlet.id]?.business).find(Boolean);
  const slug = Object.hasOwn(aliases, brandId) ? aliases[brandId] : live || brandId;
  if (!isSlug(slug)) return null;
  const url = new URL(`${api.replace(/\/+$/, "")}/businesses/${slug}`);
  const response = await fetch(url, {
    headers: { Accept: "application/json" },
    signal: AbortSignal.timeout(4000),
  });
  if (!response.ok) return null;
  const data = (await response.json())?.data;
  const theme = data?.mini_theme;
  if (
    data?.business_id !== slug ||
    !theme?.tokens ||
    typeof theme.tokens !== "object"
  )
    return null;
  const tokens = Object.fromEntries(
    Object.entries(theme.tokens).filter(([, value]) => isHex(value)),
  );
  let logo;
  if (typeof theme.logo === "string" && theme.logo.trim()) {
    const portal = process.env.CMG_BACKOFFICE_PORTAL_URL;
    try {
      const base = new URL(portal || url.origin);
      const path =
        /^[a-z][a-z\d+.-]*:/i.test(theme.logo) || theme.logo.startsWith("/")
          ? theme.logo
          : "/uploads/" + theme.logo;
      const asset = new URL(path, base);
      if (
        ["http:", "https:"].includes(asset.protocol) &&
        !asset.username &&
        !asset.password
      )
        logo = asset.href;
    } catch {
      // An invalid asset leaves the storefront's fallback logo in place.
    }
  }
  const appearance = theme.appearance;
  return {
    tokens,
    ...(logo ? { logo } : {}),
    ...(appearance && typeof appearance === "object" ? { appearance } : {}),
  };
}
