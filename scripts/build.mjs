import { fileURLToPath } from "node:url";
import { build } from "esbuild";
import { cp, mkdir, rm, copyFile } from "node:fs/promises";
process.chdir(fileURLToPath(new URL("..", import.meta.url)));
await rm("dist", { recursive: true, force: true });
await mkdir("dist/src", { recursive: true });
await build({
  entryPoints: {
    main: "src/main.js",
    kitchen: "src/kitchen.js",
    office: "src/office.ts",
  },
  bundle: true,
  format: "esm",
  splitting: true,
  outdir: "dist/src",
  target: "es2022",
  chunkNames: "chunks/[name]-[hash]",
  minify: true,
  legalComments: "external",
});
for (const file of ["styles.css", "kitchen.css", "ordering.css", "office.css", "beely.css"])
  await copyFile("src/" + file, "dist/src/" + file);
await cp("assets", "dist/assets", { recursive: true });
await copyFile(
  "node_modules/@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2",
  "dist/assets/jakarta.woff2",
);
await copyFile(
  "node_modules/@fontsource-variable/plus-jakarta-sans/LICENSE",
  "dist/assets/jakarta-license.txt",
);
await copyFile("index.html", "dist/index.html");
for (const [path, file] of [
  ["menu", "index"],
  ["kitchen", "kitchen"],
  ["office", "office"],
  ["demo", "demo"],
]) {
  await mkdir("dist/" + path, { recursive: true });
  await copyFile(file + ".html", "dist/" + path + "/index.html");
}
await rm("public", { recursive: true, force: true });
await cp("dist", "public", { recursive: true });
console.log("CMG Order · customer, kitchen and back office built in public/ (with dist/ for the local server).");
