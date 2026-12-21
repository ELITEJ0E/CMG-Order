import { publishedTheme } from "./published-theme.mjs";
import { genieApi } from "./genie-api.mjs";
import { kitchenApi, kitchenPin } from "./kitchen-api.mjs";
import { createServer } from "node:http";
import { spawn } from "node:child_process";
import { readFile, stat } from "node:fs/promises";
import { resolve, extname, sep } from "node:path";
const root = resolve(import.meta.dirname, "..", "dist");
const types = {
  ".woff2": "font/woff2",
  ".html": "text/html; charset=utf-8",
  ".js": "text/javascript; charset=utf-8",
  ".css": "text/css; charset=utf-8",
  ".json": "application/json; charset=utf-8",
  ".svg": "image/svg+xml",
  ".png": "image/png",
  ".jpg": "image/jpeg",
  ".webp": "image/webp",
};
const server = createServer(async (req, res) => {
  try {
    const url = new URL(
      req.url || "/",
      `http://${req.headers.host || "localhost"}`,
    );
    const themePath = url.pathname.match(
      /^\/api\/storefront\/themes\/([a-z0-9-]+)$/i,
    );
    if (themePath && req.method === "GET") {
      const theme = await publishedTheme(themePath[1]).catch(() => null);
      res.writeHead(theme ? 200 : 204, {
        "content-type": "application/json; charset=utf-8",
        "cache-control": theme ? "public, max-age=30" : "no-store",
      });
      res.end(theme ? JSON.stringify(theme) : undefined);
      return;
    }
    if (url.pathname === "/api/genie" || url.pathname.startsWith("/api/genie/"))
      return await genieApi(req, res, url);
    if (url.pathname.startsWith("/api/"))
      return await kitchenApi(req, res, url);
    let pathname = decodeURIComponent(url.pathname);
    if (pathname.endsWith("/")) pathname += "index.html";
    let file = resolve(root, "." + pathname);
    if (!file.startsWith(root + sep) && file !== resolve(root, "index.html"))
      throw new Error("invalid path");
    try {
      const info = await stat(file);
      if (info.isDirectory()) file = resolve(file, "index.html");
    } catch {
      if (pathname === "/menu") file = resolve(root, "menu/index.html");
      else if (pathname === "/menu/") file = resolve(root, "menu/index.html");
    }
    const data = await readFile(file);
    res.writeHead(200, {
      "content-type": types[extname(file)] || "application/octet-stream",
      "cache-control": "no-cache",
      "x-content-type-options": "nosniff",
    });
    res.end(data);
  } catch {
    res.writeHead(404, { "content-type": "text/plain; charset=utf-8" });
    res.end("Not found");
  }
});
const port = Number(process.env.PORT) || 4173;
const host = process.env.HOST || "127.0.0.1";
server.listen(port, host, () => {
  console.log(`CMG Order ready at http://${host}:${port}/demo/`);
  console.log(`Kitchen and back office staff code: ${kitchenPin}`);
  if (process.platform === "win32" && process.env.CMG_LAUNCH_DEMO === "1") {
    const browser = spawn("explorer.exe", [`http://127.0.0.1:${port}/demo/`], {
      stdio: "ignore",
    });
    browser.on("error", () =>
      console.log("Open the link above in your browser."),
    );
    browser.unref();
  }
});
