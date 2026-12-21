# ADR-051: The POS is built in genie-suite: a Laravel API and a Flutter Android app

**Status:** Accepted. The user decided the backend's place and stack on 2026-12-10 ("Start building on the backend first, Laravel API app"), then the client ("It will be an Android app, build it with Flutter").

**Date:** 2026-12-10

**Refines:** [ADR-018](018-cdp-data-ownership-and-flow.md) (who owns what is unchanged; the POS is now built here), [ADR-021](021-tenant-portal-and-staff-identity.md) decision 5 (POS staff sign in on the POS itself) and [ADR-047](047-the-back-office-is-the-staffs-home.md) (the Back Office configures the POS).

## Context

The suite's decisions so far treated the POS as another team's service: ADR-018, ADR-021 and the CDP's POS contract call it "backend .NET or Laravel", the Tenant generator's plan said no POS app was in any repo, and `infra/fake-pos` plays it against the CDP. The Products table in `docs/PRODUCT.md` left it out. Genie now builds its own POS. It has to sell with the network down, serve a counter's tablets, feed the data pipeline and the CDP, and be run by the people who run the rest of the suite.

## Decision

1. **The POS is built in this repo, as two apps.** `apps/pos` is the backend: Laravel 13, API only (no Inertia, no Vite, no front end), on :8004, with its own database `genie_pos` and its own logins `pos_owner` and `pos_app` ([ADR-044](044-one-database-login-per-job.md)). `apps/pos-terminal` is the client: a Flutter app for Android tablets, outside the pnpm workspace, its Flutter version pinned with FVM.
2. **The backend is one service for every Tenant, with three APIs, each versioned by its path and taking its own kind of caller.** The terminal API (`/api/terminal/v1`) takes a device token, got by pairing with a one-time code. The admin API (`/api/admin/v1`) takes the Back Office's Keycloak service token, with the Tenant in `Genie-Tenant-Id`. The pipeline API (`/api/pipeline/v1`, read only) takes the data pipeline's Keycloak service token. Each API takes only its own client's tokens. Each API's contract is exported as OpenAPI to `apps/pos/resources/contracts/`, and the app generates its client from it.
3. **The `pos` Entitlement gates the backend, and staff sign in on the device with a PIN.** The POS has no Keycloak Roles (ADR-021 decision 5). Until the Back Office manages them, the POS backend holds its own menu, Outlets and staff, with an import and the admin API.
4. **A device sells on its own when the network is down, and syncs by commands** ([ADR-050](050-pos-devices-sync-by-commands-and-an-outlet-change-feed.md)).
5. **The POS stays the record for what ADR-018 gives it** (orders, payments, the menu as sold), and reaches the CDP only as that contract stands: a Member lookup by phone, sign-up and earning through the outbox, with the `genie-pos` service token. Vouchers and points redemption at the counter are not offered until the CDP's contract changes on purpose, by its own ADR.
6. **The pipeline reads the POS through its API**, as the source `genie`, into `raw_<slug>_genie` ([ADR-007](007-source-document-raw-landing.md)), not from the POS's database.

## Considered options

| Option | Why not |
|---|---|
| Leave the POS to another team's service, as the earlier ADRs assumed | Its sync, offline and tender rules decide what the CDP and the pipeline can rely on, and the suite had no POS to run them against. |
| A web app (Inertia, or a PWA) served by the backend | The user chose a native Android app for the tablet. The backend is built for any client, so the choice cost it nothing. |
| The client inside the pnpm workspace | A Flutter app has no Node or Composer dependencies, and the workspace's tools do nothing for it. It builds and tests with FVM and Flutter. |

## Consequences

- `docs/PRODUCT.md` lists the POS among the products, [`CONTEXT-MAP.md`](../../CONTEXT-MAP.md) no longer calls it external, and the POS has its own glossary ([`apps/pos/CONTEXT.md`](../../apps/pos/CONTEXT.md)).
- `bin/setup` makes `genie_pos` and its logins, and `bin/dev pos` starts the backend with its queue worker; `bin/dev` with no names does not.
- The card and QR acquirer, the tablet hardware and MyInvois are open, and are decided in the POS plan's slices.
- `pnpm test` does not cover the Android app: it is tested with FVM and Flutter (its README).

## Related

- [ADR-018](018-cdp-data-ownership-and-flow.md), [ADR-044](044-one-database-login-per-job.md), [ADR-047](047-the-back-office-is-the-staffs-home.md), [ADR-050](050-pos-devices-sync-by-commands-and-an-outlet-change-feed.md).
- [POS plan](../plans/pos/plan.md).
