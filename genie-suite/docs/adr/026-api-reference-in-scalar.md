# ADR-026: Laravel APIs are documented with Scramble and Scalar

**Status:** Accepted

**Date:** 2026-10-27

## Context

Two Laravel apps publish an HTTP API: the Dashboard (`backend-laravel`) and the CDP (`apps/cdp`). Both generate their OpenAPI spec with Scramble, which showed it in Stoplight Elements. The user asked for one way to document every Laravel API (2026-10-27).

There are two jobs here:
- **Scramble writes the spec from the code:** routes, validation rules, resources and return types. Laravel has no built-in generator, and a spec written by hand drifts from the code. For the CDP, Scramble also exports the `openapi.json` given to POS, and `ContractTest` fails when it no longer matches the code.
- **A viewer turns the spec into a reference page.** Scramble ships two: Stoplight Elements and Scalar.

## Decision

1. **Every Laravel API generates its spec with Scramble and shows it in Scalar,** at `/docs/api`, with the spec at `/docs/api.json`.
   - *Added 2026-10-27 (CDP slice 13a):* an app with a second API gives it its own Scramble document and page, with the same settings. The CDP's consumer API is at `/docs/api/consumer`, with the spec at `/docs/api/consumer.json`.
   - *Added 2026-11-19 (ADR-042):* the Dashboard's AI data API is its second, at `/docs/api/ai`, with the spec at `/docs/api/ai.json`. Both apps are on the same Scramble version.
   - *Added 2026-11-19:* the Dashboard has no first API since [ADR-024](024-archive-csv-import.md) archived the CSV import, so it has no `/docs/api` page: the AI data API's is its only one. The user asked to hide the empty page.
2. **Both apps use the same Scalar version and settings:**
   - `@scalar/api-reference` pinned at **1.74.0**, from jsDelivr;
   - the `default` theme;
   - developer tools hidden;
   - telemetry off;
   - Scalar's AI agent off;
   - **no proxy.** Scramble's default sends Try it requests through `proxy.scalar.com`, which would pass service tokens and Member data through a third party. Each page calls its own origin.
     - *Added 2026-11-11:* the CDP's pages also call Keycloak, for Authorize. Their specs declare the service token as an OAuth 2 client credentials flow with Keycloak's token URL, so the page fetches a token with the client ID and secret typed in. Each service client lists the CDP's origin in its web origins, which lets that request through.
3. **Where the settings live:** the CDP's `config/scramble.php`, and the `scramble.*` config in the Dashboard's `AppServiceProvider`. Each app has a test that pins the version and the settings. Upgrading Scalar means changing both together.
   - *Added 2026-11-11:* the CDP's pages use its own copy of Scramble's Scalar view (`resources/views/api-docs.blade.php`), so Try it can be sent again and again: the spec's example events show their IDs and times empty, and the page fills what is still empty as the request goes out (new UUIDs, the header's Tenant, now), and gives every `POST` an `Idempotency-Key`. Locally, Authorize comes filled with the dev service client. The Scalar version and the settings above are unchanged; the Dashboard keeps Scramble's view. A Scramble upgrade means comparing its view with the copy.
4. **This ADR covers Laravel APIs only.** The AI gateway (FastAPI) keeps FastAPI's own spec and docs pages (Swagger UI at `/docs`, ReDoc at `/redoc`).

## Considered options

| Option | Why rejected |
|---|---|
| Keep Stoplight Elements | The user chose Scalar. Scramble ships both, so either works. |
| Scalar for the AI gateway too | The user scoped it to Laravel APIs. FastAPI writes its spec and serves its docs pages itself. |
| An unpinned Scalar | The two pages could load different versions, and a release could change them without a code change. |

## Consequences

- **The Laravel apps' reference pages look and behave the same.**
- **The pages load Scalar's script from jsDelivr and its fonts from `fonts.scalar.com`.** Only the page's code and fonts come from there; the spec and requests stay on the app's origin.
- **Who can open the pages does not change:** only the `local` environment (Scramble's `RestrictedDocsAccess`; neither app defines a `viewApiDocs` gate).

## Related

- CDP slice 5, D5 (the POS contract's OpenAPI spec)
- [ADR-024](024-archive-csv-import.md) (on `feature/dashboard`) archives the Dashboard's only documented API, the CSV import
