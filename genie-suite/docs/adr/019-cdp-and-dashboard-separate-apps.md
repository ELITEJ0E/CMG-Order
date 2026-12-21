# ADR-019: The CDP and the Dashboard are separate apps in the genie-suite monorepo

**Status:** Accepted

**Update 2026-11-18:** the Dashboard moved from `backend-laravel` to `apps/dashboard`. The paths below are as they were when this was decided.

**Date:** 2026-10-20

## Context

The Analytical Dashboard and the CDP are to be productised as SaaS products and sold standalone. Users sign in once at the Tenant Portal and use SSO to reach either app (ADR-021). The two products also have different risk profiles:

- The CDP writes personal data that cannot be rebuilt, is on the critical path for POS checkout, and serves a public consumer API. It is SaaS only.
- The Dashboard only reads marts that dbt can rebuild, and can be self-hosted.

## Decision

1. **Separate deployable apps, one repo.** Each is Laravel + Inertia + Vue.

   | App | Location |
   |---|---|
   | Tenant Portal | `apps/tenant-portal` |
   | CDP | `apps/cdp` |
   | Dashboard | `backend-laravel` (moving it to `apps/dashboard` is optional and later) |

2. **Shared packages, not shared apps.** Every app uses the version in the repo, so they cannot drift apart:
   - `packages/ui` — `components/ui`, token CSS, charts, Panel and Kpi cards, the app shell
   - `packages/i18n` — EN / MS / ZH lookup and `LocaleSwitch`
   - a PHP package `genie-auth` — OIDC sign-in, Tenant context, entitlement middleware

3. **No app imports another app's code.** Apps integrate only through HTTP APIs, events and the warehouse.

4. **The CDP runs as separate roles from one build,** each deployed and scaled on its own, each with only the database credentials it needs:

   | Role | Serves |
   |---|---|
   | `web` | Staff UI |
   | `api` | Checkout, for the POS backend |
   | `api-consumer` | Mini program and mobile app, phone + OTP sign-in |
   | `queue:broadcast` | Sending messages |
   | `queue:default` | Segment evaluation, imports |

5. **The CDP database is its own logical role,** separate from the Tenant Portal's data and the warehouse (ADR-002). It holds transactional, personal data with its own backups, point-in-time recovery and retention. Messaging provider credentials are stored there, encrypted.

6. **Segment rules reach the warehouse** through a single `SegmentFacts` interface.

## Refinements (2026-10-23)

- **The CDP's data is in two databases** ([ADR-025](025-cdp-customer-api.md)): the Customer API's (`genie_cdp_customer`) and the rest (`genie_cdp`). The `api` and `api-consumer` roles serve the Customer API, so they need its database; decision 5 now applies to both.

## Note (2026-11-27, revised 2026-11-30): the data pipeline's run queue

The Dashboard inserts run requests into the data pipeline's run queue, schema `pipeline` in each Tenant's warehouse, and reads the runs there ([ADR-003](003-dbt-refresh-orchestration.md), "Sync"); it reads each Tenant's warehouse from the pipeline's Tenants' files, which its image carries. (Until step 9 of the data pipeline's plan the queue and the placements were in the pipeline's own database, `genie_pipeline`.) This is the pipeline's integration surface under decision 3, not an exception:

- The pipeline is not one of these apps, and no app imports its code. It is reached through its tables in the warehouse, and its Tenants' files are read as data.
- The surface is narrow and enforced by the login: in `pipeline`, `dashboard_reader` may insert a request naming only the product, kind, Tenant and who asked, and read `pipeline.runs`, nothing else ([ADR-044](044-one-database-login-per-job.md), point 5). The rows are a request and a record, the way an event is, not shared state the two sides both write.
- The runner owns the schema (`data-pipeline/runner/migrations/`). Those columns are a contract: the Dashboard's tests apply the same migrations, so a change that breaks the Dashboard fails its tests.

A table rather than an HTTP API because the runner serves no requests, and a request must survive the runner being down or restarted by a deploy.

Decision 5's "the warehouse" is now several: the Dashboard's, named and placed per Tenant (`pool_1` today), and the CDP's own, `genie_cdp_warehouse`, which no Dashboard login can open ([ADR-002](002-multi-tenant-warehouse-topology.md), "Pools and silos"). Both are on the Dashboard's Postgres; the CDP's databases stay on their own server. The CDP reads only its own.

## Considered options

| Option | Why rejected |
|---|---|
| One Laravel app with Dashboard and CDP modules (this ADR's first draft) | Cannot be deployed, released or self-hosted per product. Personal data and the checkout critical path would share releases and failures with analytics. Its main advantage, one sign-in, now comes from the Tenant Portal. |
| A Laravel API with separate frontends | Gives up Inertia without a client that needs it. The consumer apps use their own API anyway. |
| CDP data in the warehouse | dbt rebuilds the warehouse; durable writes must not live there |

## Consequences

- Before CDP screens are built, shared UI must move from `backend-laravel/resources/js/components` to `packages/ui`. `backend-laravel` must also join the pnpm workspace.
- The Customers and Loyalty components (`CohortHeatmap`, `MemberChurnTiles`, …) stay shared until the Dashboard's versions are removed. After that they move into `apps/cdp`.
- A link from one app to the other is a deep link that goes through SSO.
- CI, Docker and the deployment pipeline run per app.

## Related

- [ADR-048](048-shared-ui-lives-in-genie-ui.md) (how the shared UI is kept), [ADR-002](002-multi-tenant-warehouse-topology.md), [ADR-010](010-shared-mart-access-dual-runtimes.md), [ADR-018](018-cdp-data-ownership-and-flow.md), [ADR-021](021-tenant-portal-and-staff-identity.md)
