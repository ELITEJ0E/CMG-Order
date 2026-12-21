import type { MetadataRoute } from "next";
import { cookies } from "next/headers";
import { type ThemeResponse } from "./layout";

function hslToHex(hsl: string): string {
  if (!hsl) return "#ffffff";
  const parts = hsl.trim().split(/\s+/);
  if (parts.length < 3) return "#ffffff";
  const h = parseFloat(parts[0]);
  const s = parseFloat(parts[1]) / 100;
  const l = parseFloat(parts[2]) / 100;
  const c = (1 - Math.abs(2 * l - 1)) * s;
  const x = c * (1 - Math.abs(((h / 60) % 2) - 1));
  const m = l - c / 2;
  let r = 0, g = 0, b = 0;
  if (h < 60) { r = c; g = x; }
  else if (h < 120) { r = x; g = c; }
  else if (h < 180) { g = c; b = x; }
  else if (h < 240) { g = x; b = c; }
  else if (h < 300) { r = x; b = c; }
  else { r = c; b = x; }
  const toHex = (v: number) => Math.round((v + m) * 255).toString(16).padStart(2, "0");
  return `#${toHex(r)}${toHex(g)}${toHex(b)}`;
}

export default async function manifest(): Promise<MetadataRoute.Manifest> {
  const cookieStore = await cookies();
  const themeCookie = cookieStore.get("theme");
  const theme = themeCookie
    ? themeCookie.value
    : process.env.NEXT_PUBLIC_DEFAULT_THEME;

  const res = await fetch(
    `${process.env.NEXT_PUBLIC_THEME_URL}?brand=${theme}`,
    {
      method: "GET",
      headers: {
        "X-API-Key": process.env.NEXT_PUBLIC_API_KEY ?? "",
      },
    },
  );

  const themeData = (await res.json()) as ThemeResponse;
  const appIcon = themeData.seoFavicon;

  const themeColorHex = hslToHex(themeData.primary);

  return {
    name: themeData.seoTitle || "",
    short_name: themeData.seoTitle || "",
    description: themeData.seoDescription || "",
    start_url: "/",
    scope: "/",
    display: "standalone",
    background_color: themeColorHex,
    theme_color: themeColorHex,
    prefer_related_applications: false,
    icons: [
      {
        src: appIcon,
        sizes: "192x192",
        type: "image/png",
        purpose: "any",
      },
      {
        src: appIcon,
        sizes: "512x512",
        type: "image/png",
        purpose: "any",
      },
    ],
  };
}
