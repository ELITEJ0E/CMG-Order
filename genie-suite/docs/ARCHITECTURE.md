# Architecture

Which app holds which data, what runs, and what the apps share. This file states what is so; the reasons are in
[`adr/`](adr/). How the products relate (who calls whom) is in [`CONTEXT-MAP.md`](../CONTEXT-MAP.md), and their terms
are in each product's `CONTEXT.md`.

## Products and their data

Each product owns its data: no product reads a table another one builds (ADR-018).

| Product | Code | Its own database | Its warehouse | Staff sign in through |
|---|---|---|---|---|
| Dashboard | `apps/dashboard` | `genie_dashboard` | `genie_analytics` | Keycloak, or local accounts when self-hosted (`GENIE_AUTH_MODE`) |
| Customer Data Platform | `apps/cdp` | `genie_cdp`, and `genie_cdp_customer` for personal data (ADR-022) | `genie_cdp_warehouse` | Keycloak |
| Genie POS | `apps/pos` (API), `apps/pos-terminal` (Android app, no database of its own beyond the tablet's) | `genie_pos`, schema `pos` (ADR-051) | None: the pipeline reads its API into each Tenant's `raw_<slug>_genie` | Devices: a PIN on the tablet. The Back Office and the pipeline: Keycloak service tokens |
| Back Office | `apps/backoffice`, `apps/backoffice-api` | One database both apps share; the API's migrations own it | None | Its own users, until it joins Keycloak (ADR-047) |
| Mini Program (proof of concept) | `apps/mini-program` | None | None | No staff sign-in |

- **Personal data stays in the CDP.** Other products see Members through the CDP, not by copying them.
- **The data pipeline** (`data-pipeline/`) loads each Source with dlt and builds each warehouse with dbt. The CDP is a
  Source for it, carrying IDs and events and no contact details. See
  [`data-pipeline/README.md`](../data-pipeline/README.md).
- **The POS** is one service for every Tenant ([ADR-051](adr/051-the-pos-is-built-in-genie-suite.md)), with three APIs: the terminal API for devices (`/api/terminal/v1`, [ADR-050](adr/050-pos-devices-sync-by-commands-and-an-outlet-change-feed.md)), the admin API for the Back Office (`/api/admin/v1`) and a read-only pipeline API (`/api/pipeline/v1`). Their contracts are exported to `apps/pos/resources/contracts/`. The pipeline's `genie` Source reads the third into `raw_<slug>_genie`; nothing reads `genie_pos` directly.
- **The AI Engine** is in its own repo. It answers Ask Beely by reading the Dashboard's cards (ADR-042); its contracts
  are in [`ai-engine/`](ai-engine/README.md).

### The Back Office, as copied

`apps/backoffice`, `apps/backoffice-api` and `packages/genie-shared` were copied from genie-backoffice and are not yet
wired in: `bin/setup` and `bin/dev` don't know them, and their tests run on SQLite. The Back Office reads and writes the
shared database itself and does not call the API, which serves the Mini Program and the landing site. The Mini Program
and the landing site are still in genie-backoffice.

## Ports

| What | Port |
|---|---|
| Dashboard | 8000 |
| CDP | 8002 |
| POS backend | 8004 |
| POS Reverb (started by `composer dev` in `apps/pos`) | 8085 |
| On staging: the POS backend (no Reverb) | 8086 (`infra/staging/README.md`) |
| Back Office (reserved) | 8006 |
| Back Office API (reserved) | 8008 |
| The CDP's UI test server (`pnpm test:ui`) | 8012 |
| Keycloak | 8180 |
| Mailpit | 8025 (inbox), 1025 (SMTP) |
| Postgres, in dev | 54321 |
| The HH EIOS stand-in, in dev | 14330 |

Docker Compose's project name is pinned to `genie-suite`, so every checkout and worktree shares the same containers,
databases and ports.

## Databases and logins

In dev, one Postgres (`genie-postgres`) holds every database. On staging there are two servers: `postgres` (the
Dashboard's database, the POS's `genie_pos` and both warehouses) and `cdp-postgres` (the CDP's databases and Keycloak's).

Each job signs in as its own login, with only what it needs (ADR-044). The logins and their grants are defined in
[`infra/postgres/`](../infra/postgres/); that folder is the source, and this table is a summary of it.

| Login | Used by | May |
|---|---|---|
| `dashboard_owner` | The Dashboard's migrations | Own the Dashboard's schema |
| `dashboard_app` | The Dashboard's web and workers | Read and write rows in `genie_dashboard` |
| `dashboard_raw_loader` | dlt, the Dashboard's loads | Own `genie_analytics`' `raw_*` schemas |
| `dashboard_transform` | dbt and the runner | Own `staging`, `core`, `marts` and `pipeline` in `genie_analytics` |
| `dashboard_reader` | The Dashboard, in each warehouse | Read `core` and `marts`; queue a Sync |
| `cdp_owner` | The CDP's migrations | Own `genie_cdp` and `genie_cdp_customer` |
| `cdp_app` | The CDP's web, queue and scheduler | Read and write rows |
| `cdp_source_reader` | The pipeline's `cdp` Source | Read the listed columns only (ADR-022) |
| `cdp_raw_loader` | dlt, the CDP's load | Own `genie_cdp_warehouse`'s `raw_cdp` |
| `cdp_transform` | dbt and the runner | Own `staging`, `cdp` and `pipeline` in `genie_cdp_warehouse` |
| `cdp_reader` | The CDP, in its warehouse | Read schema `cdp`; queue its build |
| `pos_owner` | The POS's migrations | Own `genie_pos`'s schema `pos` |
| `pos_app` | The POS backend's web and queue worker | Read and write rows |
| `keycloak` | Keycloak | Own and migrate its database |

An app's `.env` signs in as its `_app` login; migrations run as the `_owner` login (`bin/setup` does this, and each
app's `.env.example` shows how by hand). The pipeline's runner has no login of its own: it signs in to each warehouse as
that warehouse's transform.

## Staff identity

Keycloak (realm `genie`) is the record for Tenants, staff, Roles and Entitlements until the Back Office takes them over
(ADR-047). The POS's staff are the exception: the POS backend holds them and they sign in on the device with a PIN; Keycloak only tells it a Tenant has the `pos` Entitlement. The POS's service clients (`genie-pos` for the CDP, `pos-admin`, `backoffice` and `data-pipeline`) are in the Keycloak README. A Tenant is a Keycloak Organization; a Role is a client role of the product's client. The realm, its clients
and the dev users are in [`infra/keycloak/README.md`](../infra/keycloak/README.md).

## Shared packages

The apps consume these straight from source: PHP packages through a Composer path repository, Vue packages through the
pnpm workspace at the root.

| Package | What it holds | Used by |
|---|---|---|
| `packages/genie-auth` (`genie/auth`) | Keycloak OIDC sign-in; `Identity` (Tenant, Entitlements); the catalogue of Roles and Permissions. `GENIE_AUTH_MODE` = `local` or `sso` | Dashboard, CDP, POS (the Tenant directory and the `pos` Entitlement) |
| `packages/genie-export` (`genie/export`) | The page export's Excel workbook (`WorkbookPayload`, `WorkbookWriter`, `WorkbookExportStatus`). Each app keeps its own export model, job and routes. The client side is `@genie/ui/lib/page-export` | Dashboard, CDP |
| `packages/genie-period` (`genie/period`) | The period and compare date math (`PeriodToken`, `Compare`, `CompareMode`, `CompareAlign`, `Day`). Each app keeps its own `Period` and filters around it. The client side, `@genie/ui/lib/period`, is a TypeScript copy of the same rules | Dashboard, CDP |
| `packages/genie-shared` (`genie/shared`) | Enums, `CredentialVault`, `Money`, `PosEvents`, the Mini Program's theme tokens | Back Office, Back Office API |
| `packages/ui` (`@genie/ui`) | The shared Vue components, the Genie theme (`theme.css`) and fonts | Dashboard, CDP |
| `packages/i18n` (`@genie/i18n`) | Shared translations | Dashboard, CDP |
| `packages/eslint-config` (`@genie/eslint-config`) | The shared ESLint rules | Dashboard, CDP |
| `packages/testing` | Test helpers, plain PHP with no Composer package: each app maps `Genie\Testing\` to it in `autoload-dev` | Dashboard, CDP, POS |

### How an app takes the theme

- Its `app.css` imports `@genie/ui/theme.css`, which already scans `@genie/ui` for Tailwind classes. Any other package
  with Tailwind classes needs an `@source` line in the app's `app.css`.
- Its `vite.config.ts` passes `genieFonts` from `@genie/ui/fonts` to `laravel({ fonts })`, with `@fonts` in
  `app.blade.php`, so each app hosts the Genie font itself.

### How the tests get their databases

- **A linked worktree has its own test databases,** named after its folder: each app's `tests/bootstrap.php` requires
  `WorktreeDatabases.php`. `bin/test-databases list` shows them, and `drop` removes them.
- **`--parallel` runs 4 workers,** each on its own copies of the test databases, dropped when the worker exits: each
  app's `composer.json` lists the Pest plugin `ParallelProcesses.php`, and its `tests/TestCase.php` registers
  `ParallelDatabases.php`.
- The package's own tests run in the CDP's Unit suite.
- The POS app (`apps/pos-terminal`) is not in this: its tests run with FVM and Flutter (its README).

## Demo Tenants

`demo-tenants.yaml` is the Registry of Demo Tenants. `bin/demo-tenant up|reset|check|login <name>` runs one on this
checkout's stack: its files, both apps' seeders, its pipeline runs and both checks. `up --all` runs every one the
Registry names, as staging's nightly timer does. See
[`tools/tenant-generator/README.md`](../tools/tenant-generator/README.md).

## Staging

How staging is deployed and run: [`infra/staging/README.md`](../infra/staging/README.md).
