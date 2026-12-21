# Beely (genie-suite)

Genie's suite of products for restaurant groups, sold as Beely. What it is for and what matters now:
[docs/PRODUCT.md](docs/PRODUCT.md).

## What is where

```
genie-suite/
├── apps/            the products: dashboard · cdp · pos · pos-terminal · backoffice · backoffice-api · mini-program
├── packages/        code the apps share: ui · i18n · eslint-config · genie-auth · genie-export · genie-period · genie-shared · testing
├── data-pipeline/   dlt loads and dbt builds, one warehouse per product
├── infra/           what runs: docker · keycloak · postgres · staging
├── tools/           what developers run: tenant-generator
├── docs/            PRODUCT.md · ARCHITECTURE.md · CONVENTIONS.md · adr/
└── bin/             setup · dev · demo-tenant · test-databases
```

## Apps

| App | What it is | Port | Its database |
|---|---|---|---|
| `apps/dashboard` | The Dashboard: analytics, Ask Beely and Today's Brief | 8000 | `genie_dashboard` |
| `apps/cdp` | The Customer Data Platform: Members, consent, Campaigns, Vouchers, loyalty, and the Customer API | 8002 | `genie_cdp`, `genie_cdp_customer` |
| `apps/pos` | The POS backend: API only, for the tablets, the Back Office and the data pipeline | 8004 | `genie_pos` |
| `apps/pos-terminal` | The POS app: Flutter, for Android tablets; outside the pnpm workspace, see its README | None | None |
| `apps/backoffice` | The Back Office, in Blade | 8006 | Not set up here yet |
| `apps/backoffice-api` | The Mini Program's API; owns the Back Office's schema | 8008 | Not set up here yet |
| `apps/mini-program` | A proof of concept: a menu and a Wallet loyalty card | See its README | None |

The Back Office and its API were copied in from genie-backoffice and are not yet part of `bin/setup` or `bin/dev`; their
ports are reserved.

Beside the apps, `bin/dev` and `bin/setup` run these in Docker:

| Service | Address |
|---|---|
| Postgres (every database, in dev) | `localhost:54321` |
| Keycloak (staff sign-in) | http://localhost:8180 |
| Mailpit (the dev inbox) | http://localhost:8025 |

## Set up

Needs Docker (running), PHP, Composer and Node (with corepack).

```sh
cd apps/dashboard && cp .env.example .env && cd ../..   # the Dashboard's .env is yours to create
bin/setup                                               # or: pnpm run setup. Safe to re-run.
```

`bin/setup` installs the dependencies, starts Postgres, Keycloak and Mailpit, creates the databases and their logins,
writes the CDP's `.env`, migrates and builds the frontends. Run it again after pulling a change to `infra/postgres/`.

## Run

```sh
bin/dev          # or: pnpm dev. The Dashboard on :8000 and the CDP on :8002.
bin/dev cdp      # only the apps named: dashboard, cdp, pos (the POS backend, :8004, only when named)
```

An app is skipped when its port is already in use (another checkout runs it) or it has no `.env`. Dev users and their
passwords are in [infra/keycloak/README.md](infra/keycloak/README.md).

The Dashboard on its own: `cd apps/dashboard && composer run dev`.

## Test

```sh
composer test    # in an app: its whole suite
pnpm test        # at the root: every package's and app's frontend tests
                 # the POS app: fvm flutter test, in apps/pos-terminal (its README)
```

## Read next

| To learn | Read |
|---|---|
| What Beely is for and what matters now | [docs/PRODUCT.md](docs/PRODUCT.md) |
| Which app owns which data, the databases and their logins, the shared packages | [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) |
| The rules every app follows, and where each kind of doc goes | [docs/CONVENTIONS.md](docs/CONVENTIONS.md) |
| The products' terms, and how the products relate | [CONTEXT-MAP.md](CONTEXT-MAP.md) |
| Why a decision was made | [docs/adr/](docs/adr/) |
| How staging is deployed and run | [infra/staging/README.md](infra/staging/README.md) |
