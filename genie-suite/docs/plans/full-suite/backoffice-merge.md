# Bringing genie-backoffice into genie-suite

**Status:** Plan, 2026-12-14. The user decided to merge (2026-12-14). Nothing is built yet. This plan replaces the proposal in [`docs/backlog/backoffice/merge-proposal.md`](../../backlog/backoffice/merge-proposal.md) and settles decision 1 ("One repo or two") of [`seamless-suite.md`](./seamless-suite.md).

## The goal

The Back Office and its API live in genie-suite and run on its stack (Postgres, `bin/setup`, `bin/dev`, staging), with nothing users see changed. Building the hi-fi Back Office, Keycloak sign-in and one menu with the POS come after, on top of it.

## What the user decided (2026-12-14)

| Question | Answer |
|---|---|
| Merge? | Yes, done properly: the first commit copies only what is needed, and nothing else changes in it |
| What moves first | The portal and the api, with the shared package they need |
| Names | `apps/backoffice` (the portal) and `apps/backoffice-api` (the api); see decision 1 below |
| The Mini Program (`apps/mini`) | Stays in genie-backoffice for now, calling the API by URL |
| The open branches | The team is done with them: copy from `origin/main` |

## The source

genie-backoffice `origin/main` at **`740d89f`** (2026-12-08, "Merge branch 'docs/menu-api-example' into 'main'"). Checked on 2026-12-14:

- `feature/mp-cdp-integration` was squash-merged as `4b419ad`; `feature/demo-tenant-seed` and `docs/menu-api-example` are in `main`.
- `feature/staging-auto-deploy` has one unmerged commit, a one-line change to `.gitlab-ci.yml`, which is not copied.
- The local checkout's uncommitted `scripts/dev.sh` and `deploy/docker-compose.dev.yml` are not copied either.

Before M1, the team tags `740d89f` as `pre-suite` and commits nothing more to `apps/api`, `apps/portal` or `packages/genie-shared`. If `origin/main` has moved by then, the plan's source moves to the new tip and the check above is repeated.

## What the apps are

| App | What it does | Notes |
|---|---|---|
| `apps/portal` → `apps/backoffice` | The Back Office in Blade: menus, stores, payment channels and gateways, Mini Program setup, orders (cancel, void, refund), rewards, policies, QR codes. Its own users, by email and password, and a sign-in handoff from the landing site | Reads and writes the database directly; it does not call the api |
| `apps/api` → `apps/backoffice-api` | The Mini Program's API (business, menu, products, customer sign-in through the CDP, order quote and placement, points), the landing site's onboarding (register, Sanctum sign-in, create a business), and the delivery of order events to the CDP | **Owns the schema:** all 40 migrations. The portal shares its database |
| `packages/genie-shared` | Enums, `CredentialVault`, `Money`, `PosEvents`, the Mini Program's theme tokens | Both apps load it through a path repository, `../../packages/genie-shared`, which resolves the same way in genie-suite |

Tests run on SQLite in memory today: 15 test files in the api and 3 in the portal, besides Laravel's examples.

## Slices

| Slice | What | Done when |
|---|---|---|
| M1 | **Copy.** One commit, below | `diff -r` against `git archive 740d89f` shows only the files the list leaves out |
| M2 | **Wire up locally** | `bin/setup` and `bin/dev backoffice backoffice-api` bring both apps up; `composer test` passes in each, on SQLite as copied |
| M3 | **Postgres** | Both apps run on Postgres in dev, and their tests pass on Postgres with the suite's test databases |
| M4 | **Staging cutover** | Staging serves both apps from genie-suite with today's data; the Mini Program and the landing site work against them |
| M5 | **Retire the copies in genie-backoffice** | `apps/api` and `apps/portal` are deleted there, with a pointer to genie-suite |

### M1: copy

One commit, made from `git archive 740d89f`, so it holds tracked files only: no `vendor`, `node_modules`, `.env` or build output.

| From genie-backoffice | To genie-suite |
|---|---|
| `apps/portal/` | `apps/backoffice/` |
| `apps/api/` | `apps/backoffice-api/` |
| `packages/genie-shared/` | `packages/genie-shared/` |

**Left out, as whole files.** Nothing inside a copied file is edited, so the copy can be checked with `diff -r`.

| File | Why |
|---|---|
| Each app's `AGENTS.md` and `CLAUDE.md` | Laravel Boost's setup stub, the same file four times; it tells an agent to install PHP and Boost. The suite's own instructions replace it |
| Each app's `README.md` | Laravel's stock README |
| Each app's `package-lock.json` and `.npmrc` | npm; the suite uses pnpm (M2) |

**Left in genie-backoffice:** `apps/mini`, `apps/landing`, `deploy/`, `scripts/`, `docs/`, the `Makefile`, `dev.ps1`, the root `artisan`, `composer.json`, `.gitlab-ci.yml` and `.dockerignore`.

The commit message names `740d89f` and the files left out. Nothing in M1 joins `bin/dev`, the pnpm workspace or CI, so the suite runs as before.

### M2: wire up locally

- **Composer:** the path repository works unchanged. Each app gets `composer install` in `bin/setup`.
- **pnpm:** `apps/backoffice` joins the root workspace (its Vite build: Tailwind, Quill). The api's Vite build only serves Laravel's welcome page; it goes in this slice, with the page.
- **`bin/setup`:** writes both `.env` files. It generates `GENIE_PAYMENTS_KEY` once and writes the same value to both apps; a different value makes saved gateway credentials unreadable.
- **`bin/dev`:** both apps in `app_info`: the Back Office on 8006 and its API on 8008. Those are clear of the Dashboard (8000), the CDP (8002), Reverb (8085), and the POS's 8004, which is on `feature/pos-plan` and not yet on main.
- **Agents and terms:** a short `AGENTS.md` per app in the suite's style. The Back Office's terms go into a `CONTEXT.md`, and `CONTEXT-MAP.md` lists it. The CDP glossary's "Mini Program Backend" names where its code now lives.
- **Root `AGENTS.md`'s Project Directory** lists both apps and `packages/genie-shared`.

### M3: Postgres

- One database, `genie_backoffice`, shared by both apps as the MySQL one is today, with its own logins: one that owns the schema, for migrations, and one for the web and workers that reads and writes rows only, as the Dashboard's `dashboard_owner` and `dashboard_app` in `infra/postgres/roles/genie-postgres.sql`. The POS's `genie_pos` follows the same pattern on `feature/pos-plan`. The api's migrations prepare it.
- Tests move to Postgres through `packages/testing` (worktree and parallel test databases), as in the other apps.
- Things to check, from the proposal's review of the code:
  - NULL ordering in `orderBy` (about 20 calls);
  - booleans stored as `tinyint(1)`;
  - the two `json` columns on `mini_configs`;
  - decimal money columns.

### M4: staging cutover

- Both apps go into the suite's staging compose in the CDP's pattern: one image per app, a migrate service, workers where jobs queue (the CDP event delivery). Names follow [`seamless-suite.md`](./seamless-suite.md) S2.
- Uploaded images (menus, categories, items, modifiers, Mini Program logos and icons) get a volume. Today they live inside the container.
- **Cutover:**
  1. Stop the old apps.
  2. Keep a `mysqldump`.
  3. Build the schema with the migrations.
  4. Copy data only, with pgloader, leaving out `migrations`, `sessions`, `cache*` and `jobs*`.
  5. Reset the ID sequences.
  6. Check row counts table by table, and spot-check booleans, JSON and money.
  7. Check that every saved gateway credential decrypts.
  8. Copy the uploaded files.
- The Mini Program and the landing site, still in genie-backoffice, point their `GENIE_API_URL` and `GENIE_PORTAL_URL` at the new names.
- The old stack stays stopped, not deleted, until the user signs off.

### M5: retire the copies

In genie-backoffice, delete `apps/api` and `apps/portal`, and point the README at genie-suite. `packages/genie-shared` stays there while `apps/mini` uses it (`MiniNavTabs`, `MiniThemeTokens`, `HtmlSanitizer`).

## After this plan

These build on the merge. They are listed so the order is clear, and each gets its own plan.

- **Keycloak sign-in** ([`seamless-suite.md`](./seamless-suite.md) B3): a Business is a Tenant (`businesses.tenant_id` and `LinkBusinessTenant` exist already), and the Back Office takes over staff from Keycloak's console (ADR-047). Its sign-in pages: [`keycloak-theme.md`](./keycloak-theme.md).
- **The hi-fi Back Office** (B4): Inertia, Vue and `@genie/ui`, replacing the Blade screens one by one. The landing site's onboarding and the portal handoff go when the hi-fi's sign-up replaces them.
- **One menu** (decided 2026-12-14):
  - each item sets the channels it sells on (POS, Mini Program);
  - a sold-out item is sold out on every channel, because they share one inventory;
  - no stock counting yet.

  Where the menu lives, the POS or the Back Office, is still open (decision 2).
- **The Mini Program moves in,** when the user decides.

## Decisions

### 1. The api's name

- **Decision:** `apps/backoffice-api` (the user's pick, 2026-12-14) or `apps/mini-program-backend`.
- **Why it is asked again:** the user asked "isn't it the API for the Back Office?". It isn't:
  - the Back Office (portal) never calls it, and reads the database itself;
  - the api serves the Mini Program and the landing site's onboarding;
  - the glossary calls it the Mini Program Backend.

  What it does own is the schema both apps share.
- **Options:**
  1. `apps/backoffice-api`: the name says whose data it holds.
  2. `apps/mini-program-backend`: the name says whom it serves, and matches the glossary.
- **Recommendation:** 2, unless the Back Office will call it later (for example, if the hi-fi Back Office is built as a client of one API).
- **If you don't answer:** M1 uses `apps/backoffice-api`.

### 2. Where the menu lives

- **Decision:** whether the POS or the Back Office is the menu's system of record, now that it is one menu with channels.
- **What decides it:** is the Mini Program ever sold to a Tenant without Genie POS?
  - **If never:** the POS holds the menu and the Back Office edits it through the POS's admin API.
  - **If sometimes:** the Back Office holds it, and the POS reads it.
- **Needed before:** the one-menu plan, not M1 to M5.

### 3. Who owns the schema

- **Decision:** after the merge, whether the migrations stay in the api or move to the Back Office, which is the record of Businesses, stores and menus.
- **Needed before:** the hi-fi Back Office. M1 to M5 leave them in the api.

## Risks

| Risk | Guard |
|---|---|
| A commit lands in genie-backoffice after the copy | The `pre-suite` tag; M1 checks that `origin/main` is still at it |
| `genie/shared` changes in one repo and not the other while the Mini Program stays behind | Changes to `Mini/*` and `HtmlSanitizer` are made in both until the Mini Program moves |
| Data changes type on the way to Postgres | M4's checks, and the kept dump |
| Saved gateway credentials unreadable | One `GENIE_PAYMENTS_KEY`, checked in M4 |
| Uploaded images lost on a rebuild | M4's volume and file copy |

## Log

- 2026-12-17: the branch moved off `feature/pos-plan` (it forked from its `a8b3fe10`) onto `origin/main`, so the Back Office merges without waiting for the POS; M1's commit is now `63d71b7f`. The POS merges when it is done and takes main in after each slice here: both add to `bin/dev`, `bin/setup`, `AGENTS.md`, the realm and `genie-postgres.sql`. Ports 8006 and 8008 are fixed above so the POS's branch can see them.
