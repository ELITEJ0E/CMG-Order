# Slice 1 — Monorepo groundwork

**Outcome:** the Dashboard builds from one pnpm workspace at the repo root and uses `@genie/ui` and `@genie/i18n`. Users see no change.

## Scope

| Change | Detail |
|---|---|
| pnpm workspace at root | Root `package.json` (`packageManager: pnpm@12.9.1`). `pnpm-workspace.yaml` lists `backend-laravel`, `packages/*` and `apps/*`. `backend-laravel/pnpm-workspace.yaml` and `package-lock.json` are removed, and one `pnpm-lock.yaml` sits at the root. `ignoreScripts: true` moves to the root `pnpm-workspace.yaml`. The lockfile was converted with `pnpm import`, so every resolved version is unchanged. |
| `@genie/ui` (`packages/ui`) | The shadcn primitives (`components/ui/**`) and `cn` (`lib/utils`) move here. Imports inside the package are relative. The Dashboard imports `@genie/ui/components/<name>` and `@genie/ui/lib/utils`. `app.css` adds `@source` for the package, so Tailwind still generates its classes. |
| `@genie/i18n` (`packages/i18n`) | `lookup` (with its test), `createI18n`, and a `LocaleSwitch` that takes props. Catalogs stay in each app (`lang/*.json`, shared with PHP). `@/i18n` in the Dashboard becomes a thin wrapper, so call sites don't change. |
| Scripts | `composer setup` / `dev` / `test` and the `package.json` scripts switch from npm to pnpm. |
| Docker | Build context is the repo root. A multi-stage build: the builder stage has PHP, Node and pnpm (the Wayfinder Vite plugin runs `php artisan`). The runtime stage has PHP only, with built assets copied in. |

## Deferred to slice 3 (CDP skeleton)

The theme (token CSS wiring, `midfi-*.css`), the app shell, charts, Panel and Kpi cards. These move when the CDP becomes their second consumer, so their shared API is shaped by two real users rather than guessed. Token files stay where designers deliver them until then.

## Verification

Compared before and after the change:
- `pnpm build` passes;
- built CSS is identical (Tailwind class coverage);
- `vue-tsc`, vitest and eslint have the same results as the baseline. Before the change: 16 type errors, 2 failing tests (`periodPicker`), 42 lint errors; none of them are introduced by this slice;
- Pest feature tests pass;
- `docker build` succeeds and the image serves `/login`.

## Result (2026-10-20)

| Check | Baseline | After |
|---|---|---|
| `pnpm build` | pass | pass |
| Built CSS | — | identical, apart from Vue scoped-style hashes (they derive from file path and source) |
| `vue-tsc` | 16 errors | 15. One existing `LocaleSwitch` error is fixed by the typed locale list. No new errors. |
| vitest | 186 pass / 2 fail (`periodPicker`) | Dashboard 182 / 2 fail, plus `@genie/i18n` 4 pass. 4 lookup tests moved to the package. |
| eslint | 42 errors | 42, the same set |
| Pest | — | 327 pass / 4 fail. The same tests also fail on a clean checkout of the previous commit. |
| Docker | — | Image builds from the repo root. No Node or `node_modules` in the runtime image. `/login` returns 200 and assets return 200. |
| Vite dev | — | Serves files from `packages/*` (`/@fs/` 200) |

Found along the way:
- `topojson-specification` types came from npm's hoisting. They are now declared (`@types/topojson-specification`).
- The packages have no lint step yet. A shared ESLint config is a follow-up for slice 3.
