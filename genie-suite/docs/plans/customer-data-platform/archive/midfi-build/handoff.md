# Handoff: CDP build — every slice built; the review-log answers built but G (skipped) and R8 (deferred); slices since: 9d, the opt-out link

Updated 2026-10-30. CDP work resumed on 2026-10-23 after a pause for the Dashboard. Slices 8a (the warehouse path), 8a2 (tier and points facts, D14), 8b (the Segment builder and Prebuilt Segments) **9 (SMS Broadcasting)** and 8c (Segment membership history) are the last built, so slice 8 is done. 14 (PDPA deletion) was built on 2026-10-28 as a soft delete, for now, then 7 (Vouchers, for the mobile app only). **10 (Campaigns + Automations), 11 (Campaign ROI) and 12 (Customer analytics: 12a, the shared charts and the Lifecycle page; 12b, Loyalty analytics; 12c, Compare) were built on 2026-10-29. Slice 13 (the Consumer API) was finished the same day, so every slice is built. The user then answered the review log: groups A, B, D and (as slice 9b) F of those answers are built, and C, E, G and H are not (*The review-log answers*, below).** **On 2026-10-30 the user reshaped Campaigns (slice 10b, below): a Broadcast belongs to a Campaign, a Campaign may have many, and each is reviewed before it is sent or scheduled. Built (`5e2f428`).** **Also on 2026-10-30, group F changed again and was built as slice 9b (below, `551ed5d`): no opt-out line in SMS and no STOP; Members opt out on the CDP's opt-out page.** **Then group C, without its free item (R8, deferred), was built as slice 13e (below): several unused copies of a Voucher in a Wallet, and Rewards by Tier.** **Then slices 13f and 13g (below): the CDP picks the copy an order uses, and a Campaign's or Automation's offer may be points for a complete profile.** **On 2026-11-02, slice 12d (below): All Transactions, the midfi's list and order page; and the CDP keeps every order event for good (ADR-036). Then slice 9d (below): an opt-out link in every marketing SMS and *Opt in again* on the page (ADR-037), which closes the POS sign-ups' opt-out gap.** Read this first, then [`00-status.md`](./00-status.md) and [`04-slices.md`](./04-slices.md).

## Where things stand

Everything so far is on **`feature/cdp`**, which runs from `main` through these commits:

| Done | Commit |
|---|---|
| Plan: product, architecture, ADR-018 to 021, POS contract v0.1, slice plan (Gates 1, 2, 4 approved) | `05b566e`…`caa6900` |
| Slice 1: root pnpm workspace, `@genie/ui`, `@genie/i18n`, Docker builds from the repo root | `e42ea6a` |
| Slice 2a: Keycloak dev realm, `genie/auth`, `apps/tenant-portal`, Dashboard SSO mode | `5d68865` |
| Slice 2b: portal management, role catalogue, back-channel logout, persistent Keycloak, Mailpit | `631c54a` (design), `7ee9e82` |
| Slice 3: `apps/cdp` skeleton, shared theme, fonts and Panel in `@genie/ui`, `@genie/eslint-config` | `f3a5bd0` (design), the commit after it |
| Slice 3b: the shared app shell (`@genie/ui/components/app-shell`) in the Dashboard and the CDP | `f0fba35` (design), the commit after it |
| Slice 4: Members, consent at sign-up, CSV import, PDPA export, Tenant scoping in the CDP | `f11fe90` (design), the commit after it |
| Slice 5: POS integration: service tokens, checkout lookup and sign-up, `POST /events`, POS Orders and Visits, contract v0.2 with OpenAPI and JSON Schemas, the fake POS; Add Member and CSV import removed | `7b77356` (design), the commit after it |
| Docs only: slice 6 deferred with its decisions, slice 8's design draft and its revisions, `CDP_HANDOFF.md` as a reference, the pause and the split discussion | `767d1c9`…`caeecba` |
| Slice 5b: the Customer API split: `genie_cdp_customer`, `app/Customer/`, ADR-025, app orders through the Customer API (ADR-018, K5) | `4ab1c04` (design), `7664512` |
| API reference pages: Scramble writes each Laravel API's spec, Scalar shows it (ADR-026); the AI gateway keeps FastAPI's pages | `713869e`…`b2cf835` |
| Slice 6: Loyalty (points, tiers, expiry, the reward shop) | `4abdebe` |
| Slice 13a: mini program ordering through the consumer API (ADR-027) | `9b02c2e`…`00e8954` (design), `3363834` |
| Slice 13b: points-to-cash with an OTP; POS spending removed | `c1356d5` |
| Slice 8a: `raw_cdp`, the CDP's dbt marts, the CDP's step of the batch build, the read-only `warehouse` connection | `064007e` (design), `5178c5f` |
| Slice 8a2: tier and points facts (D14) | `5790bfa` (design), `7555d6b` |
| Slice 8b: the fact catalogue, rules and compiler, the Segment builder with its live panel, versions, Prebuilt Segments | `41ebb2a` |
| Slice 9: SMS Broadcasting: SMS Templates, Broadcasts to a Segment, delivery in the Customer API (ADR-028), gateways with failover, STOP opt-out, OTPs by SMS, the Fake phone | `5a8edc2` (design), `a1af3c3`; English only (D15) `fb415f3`; STOP only (D16) `1b7bf1b` |
| Slice 8c: Segment membership history, loaded into `raw_cdp` from `genie_cdp` | `16687c2` |
| Consumer API v0.3: Member lookup and sign-up; checkouts bound by `member_id` (13a D14) | `0ca8d1b` |
| Consumer API v0.4: the Mini Program Backend owns its orders (ADR-029, 13a D15); CDP ordering removed, points-to-cash on the order ID, completed orders through `POST /consumer/events` | `57968cd` |
| Consumer API v0.5: Sign-in with a code and a Member Token (ADR-030, 13a D16); lookup and sign-up without a code removed, Test Phones | `4339d8d` |
| Consumer API v0.6: points-to-cash in one call, with no code of its own (ADR-031, 13a D17) | the commit after `d0bd99e` |
| Slice 14: PDPA deletion as a soft delete, for now: `members.delete`, consent withdrawn, phone free to sign up again, deleted Members out of every mart | `8028bdd` |
| Slice 7: Vouchers created by staff and issued to a Segment, used only in the mobile app through the consumer API (v0.7); the `genie-mobile-app` client; POS contract v0.5 without the POS's Vouchers | `d00d674` |
| Slice 10: Campaigns (now or later, to a pinned Segment version, with an Audience Snapshot) replace *New Broadcast* and *Issue to a Segment*; Automations on Member Moments (joined, first visit, birthday, lapsed by each Member's rhythm); quiet hours and a Tenant-wide frequency cap at delivery; the Usual Gap from 2 days visited | `3fab795` (design), the commit after it |
| Slice 11: Campaign ROI: orders credited through the Voucher copy they used, in dbt (`cdp_campaign_orders`, `cdp_campaign_results`); the Tenant's food cost %; results on the Campaign page, the list and a new Automation page; Campaign and Automation pages read-only for `cdp.view` | `830eb55` (design), the commit after it |
| Slice 12a: the Dashboard's generic charts and KPI cards moved to `@genie/ui`; each Member's Lifecycle Stage history in dbt; the Lifecycle page and the Recency Distribution, with *Save as Segment* | `25cb112` (design of 12a–12c), `a851301` (the move), the commit after it |
| Slice 12b: Loyalty analytics at `/loyalty/analytics`: points outstanding and their liability, points earned, spent and expired, points expiring, Members by tier with *Save as Segment*, and tier moves (`cdp_points_daily`, `cdp_tier_moves`) | `8ba8ebd` |
| Slice 12c: Compare at `/segments` (the Library moved to `/segments/library`): each Segment's run records its figures over 91 days; the value map against all the Tenant's Members, *Side by side* and the table; `day_part` in `cdp_member_daily`; `BubbleChart` in `@genie/ui` | `2aed370` |
| Slice 13c and 13d's design, ADR-032, the review log (`decisions-for-review.md`) | `7eab14c` |
| Slice 13c: the Member's own account in the consumer API (v0.8): profile, consent, standing, points history, Visits; the app's sign-ups as `app`; the Wallet's non-UUID 500 and `VoucherSeeder` fixed | `e2b8064` |
| Slice 13d: the reward shop (v0.9, ADR-032): a Reward is a Voucher sold for points, app only; staff manage Rewards at `/rewards`; `RewardSeeder` | `5364e05` |
| Follow-ups: the warehouse load's lookback, what the end-to-end walk found, the slices' open bugs, docs, `pr-readiness.md` | `09f38d9`…`6b8ddd4` |
| The user's answers to the review log | `c3e39b0` |
| Answers, group A: the account is the mobile app's only (R1, R5), no Visits (R7), email consent without an address (R4); consumer contract v0.10, POS contract v0.6 | `5717f43` |
| Answers, group D: a deleted Member's late order is theirs, earning nothing (R15); the Dashboard's staging image runs the warehouse load (`sync`, `scheduler`) | `ac8da1f` |
| Answers, group B: the `mobile_app` entitlement (R9); consumer contract v0.11 | `6465187`, `496d362` |
| Slice 10b: Broadcasts belong to Campaigns; the Broadcast review; results per Broadcast | `5e2f428` |
| Slice 9b (group F): no opt-out line in SMS and no STOP; the opt-out page, posted with the Member Token (ADR-033, contract v0.12) | `551ed5d` |
| Slice 13e (group C without R8): several unused copies of a Voucher, issues skip no one, several Rewards per Voucher, Rewards by Tier (contract v0.13) | `ac2b5d1`, `217a46e` (design), `87462f9` |
| Slices 13f and 13g's design and ADR-034 | `b2ceed1` |
| Slice 13f: the app holds a Voucher, the CDP picks the copy (an outreach's first, the newest first), the Wallet lists each Voucher once (contract v0.14) | `295cc21` |
| Slice 13g: points offers: points for completing the profile in the app, for Campaigns and Automations; the Offer Issue; results that fit each offer; the *Incomplete Profile* Prebuilt Segment (contract v0.15) | `6491ab6` (design, revised), `584c30e` (the boost removed), `fb20978` |
| Slice 06b (group E): a void or refund gives back what the order spent: points pro rata to their own lots (`point_lot_spends`), the Voucher copy on a void or full refund (POS contract v0.7, consumer contract v0.16) | `f039eea` (design), `a6403de` |
| Slice 9c (group H): push for Broadcasts and Automations through FCM and APNs, with SMS fallback, one cap over both channels, Test Accounts (ADR-035, consumer contract v0.17) | `88460e4`…`4b5debf` (design), `6968857` |
| Slice 12d: All Transactions at `/transactions` and each order's page; the order's lines, refunds, service charge, tax, points and tier stored, every order event kept for good with its personal fields stripped (ADR-036); the ledger table in `@genie/ui` | `3ea0018`, `dfb66cd`, `40a582e` (design, and the prune stopped), `610d0ee` (the ledger table), `ed17fc9` |
| The sidebar follows the midfi's rail | `f5fb754` |
| Slice 9d: an opt-out link in every marketing SMS, each Member's own code (`members.opt_out_code`); *Opt in again* on the page, which undoes the opt-out (ADR-037, consumer contract v0.18) | `af064e9` (design), the commit after it |
| The API docs pages' Authorize: each spec's service token is an OAuth 2 client credentials flow with Keycloak's token URL (specs 0.5.1 and 0.17.1); the service clients let the CDP's origin in (*The API docs pages*, below) | `b11e08ea` |

Nothing is pushed. **`feature/cdp` was rebased onto `feature/dashboard` on 2026-10-27,** so it carries the Dashboard's work too, and it is checked out in the main checkout (the worktree `../genie-suite-cdp` was removed). Build on `feature/cdp`, or on a branch from it if the user prefers. *Since then (2026-11-11):* `feature/cdp` is ahead of `origin/feature/cdp` (from `54f6a54`), and was merged into `feature/dashboard` so the user could test locally before the MR; not pushed. **Work on `feature/cdp` in the main checkout (`genie-suite`), not in a worktree:** the worktree `../genie-suite-cdp` is removed for good (the user, 2026-11-11). The user opens one PR against `main` after all slices are done; do not push or open one per slice.

Each slice's design and result is in [`slices/`](./slices/). Slice 2b's decisions are also in ADR-021 ("Refinements"); slices 3's and 3b's (D1–D4 each), slice 4's (D1–D7) and slice 5's (D1–D8) are in their design files. Slice 4's D2 is ADR-022, and slice 5's D7 is a refinement of ADR-018. Consent at sign-up defaults to yes under a privacy notice (ADR-023), replacing slice 4's D6 "tick only what they agree to"; opt-out must work before the first Campaign is sent: since slice 9b, in the app or on the opt-out page (ADR-033).

## Before touching code

1. **Set up:** run `bin/setup` from the repo root (safe to re-run). It enables corepack (the workspace pins `pnpm@12.9.1`), starts Postgres, Keycloak and Mailpit (inbox at http://localhost:8025), creates `genie_portal`, `genie_cdp`, `genie_cdp_customer` and their `_testing` databases, and `genie_cdp_warehouse_testing`, creates the CDP's warehouse roles (`cdp_loader`, and `cdp_reader` when `genie_analytics` exists) and adds the CDP's credentials to `data-pipeline/.dlt/secrets.toml`, writes each app's `.env`, migrates, seeds the portal from the realm (Tenants 1000, 3 and 2, only when it has none) and builds the frontends. The Dashboard only gets its dependencies and build. See [`infra/keycloak/README.md`](../../../../../infra/keycloak/README.md) for the dev users, roles and the reset steps.
2. **Run the apps:** `bin/dev` (Dashboard :8000, portal :8001, CDP :8002; Vite 5173, 5174 and 5175). It skips the Dashboard when port 8000 is already in use, which is how the user's own Dashboard server is left alone.
3. **Record the baseline**, so a new failure can be told apart from an old one. These counts hold after slice 5b; the `data-pipeline` and `genie-auth` rows after slice 14, the `data-pipeline` row after slice 11, the `backend-laravel` frontend rows after slice 12a, the dbt row after slice 12c, and the `apps/cdp`, `apps/tenant-portal` and `genie-auth` rows after group B of the review-log answers (2026-10-29). Every row was re-run on 2026-10-29 after the follow-ups and the end-to-end walk. After groups A and B, only the CDP, portal and genie-auth suites, the CDP's `types:check`, and the fake mini program and mobile app were re-run; `fake_pos.py` and `sso_smoke.py` were not:

| Check | Expected now |
|---|---|
| `backend-laravel`: `pnpm run types:check` | clean (0 errors; it was 15 before the Dashboard's IA v0.3 work) |
| `backend-laravel`: `pnpm test` (vitest) | 2 failures, both in `periodPicker.test.ts` |
| `backend-laravel`: `pnpm run lint:check` | clean (0 errors; it was 42) |
| `backend-laravel`: `php artisan test` | 296 tests (the CSV import's went with ADR-024; the Tenant name follow-up added 1), 4 failures: 3 × InsightPage, SharedInsights ask page. MartScope isolates every mart failed before the rebase onto `feature/dashboard` and may still flake. Build the frontend first (`pnpm run build`), or every page test fails on a stale Vite manifest. |
| `backend-laravel`: `vendor/bin/pint --test` | Fails on 1 file: `tests/Pest.php` (it was 4) |
| `packages/genie-auth`: `vendor/bin/pest` | 76 pass |
| `apps/tenant-portal`: `php artisan test` | 52 pass (group B added 1); `vendor/bin/pint --test`, `pnpm run types:check` and `pnpm run lint:check` clean |
| `apps/cdp`: `php artisan test --parallel` | 750 pass and 1 skipped (after slice 12d, 2026-11-02; 699 after slice 9c, 677 after slice 06b, 664 after slice 13g, 653 after slice 13f, 650 after slice 13e; 645 after slice 9b, 637 after slice 10b, 630 after groups A and B of the review-log answers) (`AppTest`'s translation check, paused), run with `--parallel` (about 15s against a minute serially: each worker makes its own copy of the three test databases and drops them when it exits, `tests/ParallelDatabases.php`); Pint, `types:check` and `lint:check` clean |
| `data-pipeline`: `uv run pytest` | 232 pass (2026-11-02, after slice 9c; slice 11 added 2, the loader's lookback fix 2), 5 failures: `test_eios_fake_source::test_ort_product_rows_use_upper_snake_columns`, `test_eios_source::test_dimension_table_configs_use_boh_database_keys`, 3 × `test_reshape_hh_order_members`. **pytest rewrites the tracked `data-pipeline/docs/dlt_*_schema_handoff.json`:** `git checkout` them after each run |
| `data-pipeline/dbt`: `dbt build --select tag:cdp` | PASS=150 (after slice 9c; 138 after slice 06b, 137 after slice 13g, 127 after slice 10b). Slices 11, 10b, 13g, 06b and 9c added tables and columns to the `cdp_loader` grants, as slice 14 did `deleted_at`: re-run `bin/setup` once, or the load fails (load the env first: `set -a && source .env && set +a` in `dbt/`, with the venv active) |
| `@genie/ui`, `@genie/i18n` | `lint:check` clean; i18n tests 4 pass |
| `infra/fake-pos/fake_pos.py` | All steps pass. It needs Keycloak and the CDP on :8002 with both queue workers (`composer run dev` in `apps/cdp`; `FAKE_POS_CDP_URL` points it at another port). Each run adds two Members and four orders to Tenant 3. |
| `infra/fake-pos/fake_mini_program.py` | All steps pass, with the same needs as the fake POS, and the CDP's codes in `otp.log`. Earning and points-to-cash run only while Hungry House's loyalty and points-to-cash are on. Each run signs up one Member and adds up to three mini program orders to Tenant 3, then checks the Member's account is refused (`403 account_app_only`, R1). |
| `infra/fake-pos/fake_mobile_app.py` | All steps pass, with the same needs, and `php` to run the CDP's `VoucherSeeder`, which puts an RM5-off Voucher in every Hungry House Member's Wallet. Each run signs up one Member, reads and changes their account (13c), and POS reports one app order that uses the Voucher, then one RM100 order that earns; then it runs `RewardSeeder` (an RM3-off Voucher for 20 points) and exchanges points for it, and `PointsOfferSeeder`, and completes the profile for the profile offer's points (13g). `VoucherSeeder` was broken from slice 10 to 13c (it called `issue()` without an `IssueSource`). |
| `infra/keycloak/sso_smoke.py` | All 17 steps pass. It needs the portal on :8001, the Dashboard in SSO mode (see below; `SMOKE_DASHBOARD_URL` points it at another port) and the CDP on :8002. After a portal reset, move `genie_portal`'s Tenant ID sequence past the Dashboard's highest Tenant ID first, or the Dashboard shows an old smoke Tenant's name and step 12 fails (slice 4's follow-ups). |

A slice is done when every count is unchanged or better and the new tests pass.

## Environment gotchas

**Ports and servers**
- **Port 8000 belongs to the user.** Their own Dashboard dev server runs there (Herd, local mode). Leave it running; run test servers on other ports.
- **Running a test Dashboard in SSO mode on another port** (e.g. 8010):
  - Add the port's redirect URIs to the `dashboard` client, and point its back-channel logout URL at that port, through the Admin API (admin / admin).
  - Keycloak is persistent now, so **put the client back to 8000 afterwards**.
- **`php -S` does not pass environment variables to PHP.** Start the server from `public/` with a router script that `putenv()`s the variables, then requires `vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`.
- **Run test servers with `PHP_CLI_SERVER_WORKERS=4`.** Keycloak calls the apps back (back-channel logout) while handling an admin logout, so a single-worker server deadlocks.

**Keycloak**
- **Keycloak persists in Postgres** (database `keycloak`). `--import-realm` only applies when realm `genie` does not exist yet. To re-import, follow the reset in the Keycloak README; it gives users new subjects, so reset the portal and the Dashboard's SSO users as described there.
- **Back-channel logout** reaches the apps at `host.docker.internal` (`extra_hosts` in compose). Refused logout tokens are logged as `Refused a back-channel logout`.
- **Keycloak's organization mapper only emits claims** when the `organization` client scope is active on the client. Organizations also make sign-in identity-first (a username page, then a password page).
- **A disabled Organization drops out of the token,** so its members are refused with "exactly one Tenant". Tenant suspension relies on this.
- **Admin API service account:** `portal-admin`, with `manage-users`, `manage-organizations` and `view-clients`. `query-clients` is not enough.

**Test setup**
- **Database access:** use `docker exec genie-postgres psql -U postgres ...`. The host port is 54321. Portal databases: `genie_portal` and `genie_portal_testing`.
- **Test data leaks between Dashboard tests:** some Dashboard tests do not use `RefreshDatabase`. Assert on the rows a test created, never on table counts.
- **Faking Keycloak:**
  - Socialite calls Keycloak through Guzzle. Tests fake it with `Genie\Auth\Testing\FakeKeycloak::install($app)`. Queue `discovery()` once per test (it is cached for an hour; `travel()` past that means queueing it again).
  - `jwks()` and `logoutToken()` fake back-channel logout.
  - The portal's Admin API calls go through Laravel's HTTP client. Tests use `Tests\Support\FakeKeycloakAdmin::install()`, an in-memory realm.
- **Smoke test cookies:** cookies ignore ports, so every app on localhost shares one `XSRF-TOKEN`. The smoke test fetches a `web` page of the target app before each POST.

**Builds**
- **Theme and fonts:** each app's `app.css` imports `@genie/ui/theme.css`, which already scans `@genie/ui` for Tailwind classes. Any other workspace package with Tailwind classes needs an `@source` line, or Tailwind drops its classes.
- **The font is self-hosted** by each app's Vite build: `vite.config.ts` passes `genieFonts` (from `@genie/ui/fonts`) to `laravel({ fonts })`, and `app.blade.php` has `@fonts`. The Docker build needs network to download it.
- **The token files live in `packages/ui/theme/`** (designer files: keep them untouched). Each app's build runs `tokens:build` first.
- **Octane:** keep it at `~2.17.5` in every app. Newer releases download their own FrankenPHP binary at runtime.
- **Docker:** builds use `COMPOSER_MIRROR_PATH_REPOS=1`, so `genie/auth` (including its migration) is copied into `vendor`. A new app's Dockerfile follows `apps/tenant-portal/Dockerfile`. The images have no `CMD`, so FrankenPHP's default server runs: to try one, map port 80 and set `SERVER_NAME=:80` (otherwise it serves HTTPS for `localhost`).

**The CDP (slices 4 and 5)**
- **Dev Members:** `php artisan db:seed --class=MemberSeeder` in `apps/cdp` gives Hungry House 200 Members signed up at three POS outlets, with consent histories, Visits and 300 Walk-in orders. It does nothing when the Tenant already has Members; to start over, run `composer run migrate-fresh` in `apps/cdp` (CDP users are only copies made at sign-in) and seed again.
- **Slices 5 and 5b moved or edited earlier migrations in place,** so a dev database from before them needs `composer run migrate-fresh` in `apps/cdp`, and `MemberSeeder` again.
- **POS events need the `customer` queue worker** (the database driver on `genie_cdp_customer`). `composer run dev` in `apps/cdp` starts a worker for each queue connection; with only `bin/dev`, run `php artisan queue:work` and `php artisan queue:work customer` in `apps/cdp`.
- **Every Member table is Tenant-scoped:** models use `BelongsToTenant`, and a query with no current Tenant throws `TenantNotSet`. Web requests get the Tenant from `SetCurrentTenant`; jobs, commands and seeders wrap their work in `CurrentTenant::run($tenantId, …)`.

**The warehouse (slice 8a)** ([design and result](./slices/08-segments.md), ADR-003 "The CDP's step")
- **Refreshing the marts in dev:** `uv run python -m sync.cdp` in `data-pipeline` loads `raw_cdp` and runs `dbt build --select tag:cdp`. The marts are as of yesterday (the last Closed Day); set the dbt var `cdp_as_of_date` to build as of another day.
- **The CDP reads the marts only through `App\Warehouse`** (moved from `App\Segments\Warehouse` in slice 11): `MemberFacts` and `CampaignResults` (both scoped to the current Tenant; `TenantNotSet` without one) and `FactsAsOf`. `tests/Arch` refuses `WarehouseDatabase` anywhere else. Every session on the `warehouse` connection is read-only with a 5-second timeout, set by the CDP itself.
- **Tests:** `Tests\Support\WarehouseMarts::fresh()` creates the marts in `genie_cdp_warehouse_testing` from dbt's contract (`data-pipeline/dbt/models/cdp/marts/_cdp__models.yml`) and empties them; call it in `beforeEach`. Its rows are committed, not rolled back. Sums over `bigint` columns come back as strings (Postgres `numeric`): cast them. Renaming or retyping a mart column changes the contract, the CDP and its tests together.
- **Personal data never reaches the warehouse** except the birthday, and the marts expose the birth month only (ADR-022, *Refinement*). A new column in the CDP's `members` or `pos_orders` reaches `raw_cdp` only when it is listed in `data-pipeline/cdp/source.py` and granted in `cdp/sql/loader_role.sql`; then run `bin/setup`.
- **After the CDP's databases are reset in dev, reset `raw_cdp` too.** `raw_cdp` merges rows by `id`, so a reset leaves rows the CDP no longer has, and new rows that reuse their ids look loaded already. On 2026-10-29 that failed `assert_cdp_points_daily_outstanding_is_the_profiles_balances`. Drop the schema and the local pipeline, then load again:
  `set -a && source dbt/.env && set +a`, `docker exec -e PGPASSWORD="$DBT_PASSWORD" genie-postgres psql -U "$DBT_USER" -d "$DBT_DATABASE" -c "drop schema raw_cdp cascade"`, `rm -rf ~/.dlt/pipelines/cdp_pipeline`, then `uv run python -m sync.cdp` in `data-pipeline`. Production never deletes CDP rows (slice 14), so this is a dev concern.
- **The CDP's tables load by when each row was written, re-reading the last hour** (`LOOKBACK_SECONDS`), and merge on `id`. Only `member_consents` loads by `id` (its `recorded_at` is the customer's time), re-reading the last 1,000 ids (`LOOKBACK_IDS`). Until 2026-10-29 the never-updated tables appended by `id` with no lookback, which skipped a row whose transaction committed after a later id was loaded. A Member signed up by an offline capture also had `updated_at` set to the order's time, so the members load skipped them when the event came more than an hour late; `updated_at` is now when the row is written.

**The Customer API (slice 5b)** ([design and result](./slices/05b-customer-api-split.md), [ADR-025](../../../../adr/025-cdp-customer-api.md))
- **Two databases:** the Customer API (Members, consent, POS Orders and Visits, the POS integration; `app/Customer/`) is in `genie_cdp_customer`, connection `customer`. The rest of the CDP and the app's own tables are in `genie_cdp`. Migrate both with `composer run migrate` (or `migrate-fresh`) in `apps/cdp`; the `customer` migrations are in `database/migrations/customer`.
- **The boundary** (`tests/Arch`): `App\Customer` is used only inside itself, by the providers, the seeders and tests. Slice 8 adds its first read class for the rest of the CDP and allows it there. No query joins the two databases.
- **Inside `App\Customer`:** models extend `CustomerModel`, and transactions and raw queries go through `CustomerDatabase` (the `DB` facade is refused). Models outside it that a Customer model relates to (`Tenant`, `User`) use `InCdpDatabase`, or Eloquent queries them on `customer`.
- **No foreign keys cross the databases:** Customer API tables keep `tenant_id` and `member_audits.user_id` without one.
- **The `customer` queue** stores a POS event and its job in one transaction (no `afterCommit`). Tests use the sync driver with `after_commit`, and `Tests\RefreshDatabases` migrates and wraps both connections.
- **Every checkout and worktree shares the dev databases.** A checkout from before slice 5b (such as `feature/dashboard`'s `apps/cdp`) cannot run against a `genie_cdp` migrated after it. Run the CDP from one checkout at a time.

**The POS API (slice 5)**
- **Keycloak clients:** `genie-pos` (the POS backend; client credentials, secret `dev-genie-pos-secret`, audience `cdp-api`) and `cdp-admin` (the CDP's read-only Admin API account). `bin/setup` adds them to an existing Keycloak with `infra/keycloak/ensure_clients.py`. An `apps/cdp/.env` written before slice 5 lacks `KEYCLOAK_ADMIN_CLIENT_ID` and `KEYCLOAK_ADMIN_CLIENT_SECRET`: copy them from `.env.example`.
- **The fake POS:** `python3 infra/fake-pos/fake_pos.py` drives lookup, sign-up and events through Keycloak as Tenant 3 (`FAKE_POS_TENANT_ID` and the other `FAKE_POS_*` variables override the defaults). Its last lines name the Members and orders it made, to look at in the CDP.
- **The contract's artifacts:** `apps/cdp/resources/contracts/genie-pos-cdp/` holds `openapi.json` and the event schemas. After changing the API, run `php artisan scramble:export --path=resources/contracts/genie-pos-cdp/openapi.json` in `apps/cdp`, or `ContractTest` fails. `/docs/api` shows the spec in Scalar (ADR-026) in the `local` environment.
- **The consumer API's spec** is `apps/cdp/resources/contracts/genie-mini-program-cdp/openapi.json`: re-export it with `php artisan scramble:export --api=consumer`, and see it at `/docs/api/consumer`. Its endpoint groups are ordered by `#[Group(weight:)]` (Members first). Both APIs share the Member they return (`App\Customer\Api\MemberResource`) and their sign-up input (`TakesMemberSignUp`). The customer signs in (and so up) with a code (ADR-030, `app/Customer/SignIn`): `POST /consumer/members/otp`, then `POST /consumer/members/verify`, which returns a Member Token, an ES256 JWT checked with the keys at `/.well-known/jwks.json`. Its key is `storage/member-token.key` (git-ignored; `php artisan member-tokens:key`, run by `bin/setup`) or `MEMBER_TOKEN_PRIVATE_KEY`. Codes are in `storage/logs/otp.log` and on the Fake phone locally; `OTP_TEST_PHONES` lists phones with fixed codes outside production. Codes only sign in: since ADR-031, `POST /consumer/points/reservations` holds a signed-in Member's points in one call. Tests that decode a token set `JWT::$timestamp` for the travelled clock, and must reset it to `null`, or genie-auth's service tokens fail in later tests. The Mini Program Backend owns its orders (ADR-029): the consumer API holds points-to-cash on its order ID and takes its completed orders at `POST /consumer/events`, through the same POS Event inbox, told apart by the envelope's `producer` (`App\Customer\Pos\Producer`). `infra/fake-pos/fake_mini_program.py` plays the Mini Program Backend: Sign-in, a completed order, points-to-cash and a release.
- **The consumer API has two clients** (slice 7): `genie-mini-program` and `genie-mobile-app`, both in the `consumer-api` middleware group. `OnlyForClient:<client>,<code>` keeps a route group to one of them: the Vouchers endpoints to the app (`403 vouchers_app_only`), `POST /consumer/events` to the mini program (`403 events_mini_program_only`). A Keycloak whose realm predates the app client gets it from `infra/keycloak/ensure_clients.py` (run by `bin/setup`). `infra/fake-pos/fake_mobile_app.py` plays the Mobile App Backend: Sign-in, the Wallet, a hold and a release, and an app order POS reports that uses the Voucher. Since group B (R9), `RequireMobileAppEntitlement` (after `SetApiTenant`) refuses `genie-mobile-app` for a Tenant without the `mobile_app` entitlement (`403 mobile_app_not_entitled`); the mini program needs only `cdp`. Hungry House has it in both realm files and in the dev portal and Keycloak. A Keycloak imported before group B needs it ticked on the Tenant in the portal.
- **Vouchers** ([slice 7](./slices/07-vouchers.md)) are the Customer API's (`app/Customer/Vouchers`, staff pages included); only issuing to a Segment is in `app/Vouchers`, through the seam `VoucherWallets`. A voucher reservation is a `reservations` row of kind `voucher` with its `member_voucher_id`; `ApplyPosEvent::confirm` uses the copy. A Voucher's terms are checked in Malaysian time (`BusinessDay::TIMEZONE`).
- **Retrying events:** `php artisan pos-events:retry` re-queues failed events (`--failure=<code>`, `--tenant=<id>`); `--stale` re-queues pending ones older than an hour, as the scheduler does hourly.
- **Test helpers** (`apps/cdp/tests/Pest.php`): `fakeGeniePos()` fakes Keycloak's keys and the Organizations (Tenant 3 with the CDP, Tenant 1000 without), `posGet` / `posPost` send a service token with the headers, `posEvent` / `orderCompleted` build events. `fakeOrganizations()` can be called again to change the Organizations mid-test.
- **Faking HTTP after `travel()`:** the JWKS and discovery are cached, so a request after travelling past the cache needs them faked again; tests that travel days deliver their events first.

**Segments (slice 8b)**
- **Inertia 3 keeps a page's state on `router.post`/`put` and `form.post`/`put` by default.** When a visit lands on the same page component with different props (saving a new record, duplicating), pass `preserveState: 'errors'` or `false`, or the form keeps its old values.
- **Inertia page props are reactive proxies:** `structuredClone` refuses them. Copy JSON-shaped props with `JSON.parse(JSON.stringify(...))`.
- **Segment versions cannot be deleted** (`segment_versions_never_change`). To clear test Segments from a dev database, disable that trigger inside the deleting transaction and enable it again.
- **A scratch Tenant for warehouse timings:** write rows for an unused `tenant_id` straight into `raw_cdp` with `generate_series`, run `dbt build --select tag:cdp`, time through `php artisan tinker` inside `CurrentTenant::run()`, then delete the rows and rebuild. 8b's *Result* has the shape used.

**Membership history (slice 8c)** ([result](./slices/08-segments.md))
- **`segments:evaluate`** (every 15 minutes) queues a run of each Segment once the marts' as-of date moves. `composer run dev` has no scheduler: in dev, run it by hand after `python -m sync.cdp`, with the default queue worker running.
- **The `cdp` source reads two databases:** `[sources.cdp.customer.credentials]` and `[sources.cdp.cdp.credentials]`. `bin/setup` adds the second to an existing `.dlt/secrets.toml` and runs `cdp/sql/loader_role_cdp.sql`; with only one, the CDP step fails.
- **`segment_runs` cannot be changed or deleted** (`segment_runs_never_change`). To redo a day in dev, disable that trigger inside the transaction that deletes its runs, deletes the periods entered that day and reopens those exited that day.

**Broadcasting (slice 9)** ([design and result](./slices/09-broadcasting.md), [ADR-028](../../../../adr/028-sms-delivery-in-the-customer-api.md))
- **No iSMS account yet.** `SMS_GATEWAYS=fake` (the default) sends through `FakeSmsGateway`, which keeps the last 200 messages in the cache; the app refuses it in production. iSMS's adapter is built from its documentation and tested only with faked HTTP. The `.env.example` lists the `ISMS_*` settings and the delivery report URL.
- **The Fake phone** (`/dev/fake-phone`, in the sidebar when the fake gateway is on) shows each phone's messages and can reply STOP. Each send's toast links to it.
- **Sending needs the `customer` queue worker** (`composer run dev` in `apps/cdp`): `DeliverSms` jobs run there, and the Broadcast page polls until none is queued.
- **Broadcasts cannot be deleted, nor changed once they have started** (`broadcasts_guard`, slice 10b; a scheduled one can be edited or cancelled). To clear test Broadcasts from a dev database, disable that trigger inside the deleting transaction, delete their `broadcast_audiences` the same way (`broadcast_audiences_never_change`), and delete their `sms_deliveries` and `sms_messages` in `genie_cdp_customer` too.
- **Toasts:** a controller flashes `toast` (`CampaignsController::toast()`); the layout shows it after mount, since a toast fired before the new page's `Toaster` mounts is lost.
- **Broadcast SMS are English only for now** (D15): `BroadcastText::nonEnglish()` and `refusal()`. Unicode stays in `SmsText` and the gateways for when Chinese comes back.
- **One-time codes** go through the SMS gateways in production (`SmsOtpSender`); dev keeps the log sender.
- **Dev data left on 2026-10-27:** Hungry House has the template "Weekend noodles" ("周末面食" archived once SMS became English only, D15), one Broadcast to Birthday This Month, and one Member whose SMS consent was withdrawn by a STOP reply.

**Browser checks**
- **Playwright** is in the npx cache (`~/.npm/_npx/*/node_modules/playwright/index.mjs`); scripts are ESM, so import it by absolute path. Keycloak sign-in is identity-first: the username, then the password.
- **Test IDs:** the CDP's pages mark their controls with `data-test`; call `selectors.setTestIdAttribute('data-test')` before `getByTestId`.
- **Language:** switch it with the topbar's language switch (a POST to `/locale`). A `?locale=` query does nothing.

## How identity works now (2b)

- **`genie-auth` config:** the key `product` (`portal` | `dashboard` | `cdp`) replaces `entitlement`.
- **Opening the Dashboard or the CDP** needs the Tenant's entitlement and at least one of the product's catalogue roles. Both are checked at sign-in.
- **Apps check permissions:** `Identity::can(Permission::…)`. The catalogue is `Genie\Auth\Access\{Product, Role, Permission}`, with `Entitlement` (`dashboard`, `cdp`, `mobile_app`) for what a Tenant buys; `mobile_app` has no staff app. `Identity::isEntitledTo()` checks one. In the CDP, the `mobile_app` gate does, and the Voucher and Reward pages and the Voucher step need it.
- **Every app gets back-channel logout for free in SSO mode:** the route, the `genie_auth_sso_sessions` migration, and middleware in the `web` group. Run the app's migrations.
- **The portal is the source of truth for Tenants and users.**
  - Signing in no longer creates portal users.
  - `portal:adopt-tenant` brings in existing Tenants and Keycloak users.
  - `portal:sync-keycloak` reconciles everything (scheduled hourly).

## The review-log answers (2026-10-29)

The user went through [`decisions-for-review.md`](./decisions-for-review.md) entry by entry (`c3e39b0`). Each *Change* there says *Built*, with its group, once it is. **Built:** A (`5717f43`), D (`ac8da1f`), B (`6465187`), F, as slice 9b, and C without R8, as slice 13e (both 2026-10-30); see the commit table. **Not built yet**, all decided for v1 (the user said "wrap up" after group B):
- **C's free item (R8):** a third `DiscountType`, whose items come from the backoffice's menu API, which does not exist yet; POS adds the item and reports its discount. Deferred by the user to a slice of its own (13e, D1).
- **E:** refunds reverse loyalty: on `OrderRefunded`, take back the earn and give back the points and the Voucher spent on the order. This supersedes the 2026-10-28 note that spent points stay spent.
- **G:** holdout groups per Campaign, recorded at send, with ROI compared against them (ADR-020). *Skipped by the user on 2026-11-02:* no holdouts in v1.
- **H:** push (K6) as a fourth marketing channel: its consent, device tokens from the Mobile App Backend, an FCM/APNs adapter and a fake, and Campaigns and Automations sending by push. Designed as [slice 9c](./slices/09c-push.md) on 2026-11-02 and built the same day, after the user's "go" on D5–D19.

After them: update `pr-readiness.md`, then re-run every baseline row and all four scripts, including `fake_pos.py` and `sso_smoke.py`.

## Ready for the PR to `main` (2026-10-29, before the answers)

**Every slice is built.** Slice 13's last parts are designed in [`slices/13c-member-account-and-reward-shop.md`](./slices/13c-member-account-and-reward-shop.md) (2026-10-29, decisions for the user's review in [`decisions-for-review.md`](./decisions-for-review.md)). **13c** (contract v0.8): `GET`/`PATCH /consumer/members/{id}`, `PUT …/consent` and `GET …/points`, the app's only since group A (`403 account_app_only`; `…/visits` was dropped, R7); `ConsumerClient` maps each backend to its channel, so the app's sign-ups join as `app`. **13d** (contract v0.9, ADR-032): `GET /consumer/rewards` and `POST /consumer/rewards/{id}/exchanges`, app only; staff offer Vouchers for points at `/rewards`.

**Done since:** every slice's follow-ups and deviations were triaged. The bugs are fixed (`dafe300`); the rest are listed in [`pr-readiness.md`](./pr-readiness.md), and those needing a product call are in [`decisions-for-review.md`](./decisions-for-review.md). The walk below passed, and every baseline row and script was re-run. Since then the user has answered the review log and chosen how staging runs the warehouse load (built in group D). What is left: groups C, E, F, G and H (above), then the PR.

### The end-to-end walk as Hungry House (2026-10-29)

1. **Sign-up and earning:** the mini program signed up +601154956033 (Member `01a18690-…-cb5f26fb8f1f`), and POS reported their orders: 216 points.
2. **Segment:** `segments:evaluate` put them in the Prebuilt *New Joiners* (15 Members).
3. **Campaign:** in the browser, staff made the Voucher *E2E RM4 off* and sent Campaign 9 to *New Joiners* with it, now: *Sent*, 15 copies.
4. **Use:** the mobile app signed the same phone in (`200`, the same `member_id`), found the copy in the Wallet (400 sen off a RM21.90 Pickup) and held it, and POS reported the order, which used it.
5. **ROI and analytics:** after the load and `dbt build` as of 2026-10-29, Campaign 9 shows 1 order, MYR 17.91 sales and 212% ROI, and *Loyalty* and *Lifecycle* show the day.

What broke, now fixed:
- **The warehouse load skipped rows** whose transaction committed after a later id was loaded, and Members signed up by a late offline capture (`09f38d9`; see the loader notes under *Environment gotchas*). In dev it showed as `assert_cdp_points_daily_outstanding_is_the_profiles_balances` failing (7,784 points outstanding against 7,901), after the Customer database had been reset under `raw_cdp`.
- **A new Voucher could not be saved,** nor Loyalty settings with a tier or redemption unit typed in: a `type="number"` field's v-model holds a number, and `.trim()` threw. The helpers now take a string or a number, as `Automations/Edit.vue` did.
- **The fake POS reported RM5 off for any Voucher;** it now reports the held discount. The order in step 4 was reported before that fix, so Campaign 9's discount shows MYR 5.00. The CDP keeps the totals POS reports (slice 5, D7).
- **At 390 px wide, the *Campaigns*, *Broadcasts*, *SMS templates* and *Automation* pages scrolled sideways:** their header buttons now wrap, right-aligned.

## Slice 12c — Compare (built)

**Built 2026-10-29** ([design and result](./slices/12-customer-analytics.md); its *Result — 12c* lists the differences).
- **`/segments` is Compare,** readable with `cdp.view`, and the Library (the list and the builder) is at `/segments/library` for `segments.build`. The *Compare* and *Library* tabs show only with `segments.build`.
- **Each Segment's daily run records its figures** over the 91 days to the as-of date: `segment_runs.visits`, `collected`, `visiting_members` and `day_part_visits` (jsonb), from `SegmentFacts::summary()`. The CDP database keeps them; dlt doesn't load them. Runs from before 12c have none, and the page says *Figures after the next run*.
- **The baseline is all the Tenant's Members** (`Rules::everyone()`), counted and summarised live from the marts. When the warehouse can't be read, the page still lists the Segments.
- **Day Parts** are the dbt macro `cdp_day_part` and the `DayPart` enum: Breakfast 05:00–11:00, Lunch to 15:00, Tea to 18:00, Dinner to 22:00, Supper to 05:00. `cdp_member_daily` has `day_part` in its grain, so test fixtures get `lunch` unless they say otherwise.
- **`@genie/ui`'s `BubbleChart`:** its corner names are Unovis annotations. Every CDP table's scroll box is `relative`, so a `sr-only` header can't widen the page.
- **Translations are paused** (see *Points from slice 3b*).
- **Timing:** on a scratch Tenant of 200,000 Members, the Compare page took 1.0 s and a Segment's run gained 0.3–1.3 s as `cdp_reader`.

## Slice 12b — Loyalty analytics (built)

**Built 2026-10-29** ([design and result](./slices/12-customer-analytics.md); its *Result — 12b* lists the differences).
- **dbt:** `cdp_points_daily`, per Tenant and day with points entries, has the points earned, spent, expired and adjusted, and the running outstanding. A data test holds it to the profiles' balances. `cdp_tier_moves` counts Members by day, from-tier, to-tier and reason. `stg_cdp__member_tier_changes` keeps `from_tier` and `reason`.
- **The CDP reads them through `App\Warehouse\LoyaltyHistory`.** `App\Analytics\Loyalty` builds the figures, judged by the programme as it is now, through the Customer API's `ProgrammeTerms`: its rate, its minimum and its tiers with their multipliers. `AnalyticsPage` holds what the Lifecycle and Loyalty controllers share.
- **The page** is *Understand* › *Loyalty*, and the programme settings link to it. When the programme is off, the page says so instead. A tier's *Save as Segment* opens the builder at `/segments/create?tier=…`.
- **Dev data:** the Customer database had been reset before 12b (8 Members, no programme versions), so Hungry House's programme and points-to-cash were turned on again in the settings. It has little points history yet: run `infra/fake-pos/fake_pos.py`, then `uv run python -m sync.cdp` in `data-pipeline` and the dbt build, to add some.
- **Timing:** on 12a's scratch Tenant, with 2.18M points entries, the build took 36 s, and the page's queries took 2–100 ms as `cdp_reader`. The exception is points expiring by month, at 0.85 s.

## Slice 12a — Shared charts and Lifecycle (built)

**Built 2026-10-29** ([design and result](./slices/12-customer-analytics.md); its *Result* lists the differences).
- **Shared charts and KPI cards** are in `@genie/ui` (`a851301`): the Dashboard's `TrendLineChart`, `TrendBarsChart`, `Sparkline`, `TrendLegend`, `KpiCard`, `KpiNoDataCard`, and the new `ShareBar`, `StackedHistogram` and `CohortTriangle`. They carry no copy. A `TrendLegend` item may carry a `color`; a bar series uses the `fill` swatch.
- **Stage history in dbt:** `int_cdp_visit_days` (a table, the one intermediate model that is: one row per Member per day visited, with the Usual Gap as of it), `cdp_member_stages`, `cdp_lifecycle_daily`, `cdp_stage_moves`, `cdp_join_cohorts` and `cdp_tenant_history`. The stage rule is in macros (`cdp_stage_gap_days`, `cdp_stage_last_day`, `cdp_lifecycle_stage`) shared with `cdp_member_profile`, and a data test checks the open period gives the profile's stage.
- **The CDP reads them through `App\Warehouse\LifecycleHistory`,** and `App\Analytics` (`Lifecycle`, `RecencyDistribution`, `JoinCohorts`, `Period`, `BucketRules`) builds the pages. A Rhythm's Members come through `SegmentFacts::matching()`, so they are the Prebuilt Segment's. `ProgrammeTiers` is allowed in `App\Analytics` for the tier mix.
- **Stage colours** are CDP tokens in `apps/cdp/resources/css/app.css` (`--cdp-stage-*`), checked with the dataviz validator. The Lapsing gold is under 3:1 on white, so a stage is always named beside its colour.
- **Browser checks:** Hungry House has data as the owner. The only dev analyst is `analyst@spaceburger.test` (Space Burger, no CDP orders), who sees the empty state; the Pest tests cover the analyst with data.
- **Timing:** a scratch Tenant of 200,000 Members and 2,000,000 orders built in 28 s; the pages' queries took 2–130 ms as `cdp_reader`.

## The API docs pages: Authorize and Try it's fill built (2026-11-11)

The user tested `POST /events` (an `OrderCompleted`) from `/docs/api/consumer` and found getting a token by hand, then typing every ID, too much friction.

**Built (`b11e08ea`):** the pages fetch the service token themselves.
- **The specs:** both declare the token as an OAuth 2 `clientCredentials` flow (`serviceToken`) instead of a bare bearer. `AppServiceProvider::serviceToken()` gives the token URL: the dev realm's in the committed specs (`LOCAL_ISSUER`), the issuer's on staging. Specs 0.5.1 (POS) and 0.17.1 (consumer). `ContractTest` covers both token URLs.
- **Keycloak:** `genie-pos`, `genie-mini-program` and `genie-mobile-app` list the CDP's origin in their web origins (`http://localhost:8002`; `${CDP_URL}` on staging), so the browser's token request passes CORS. `ensure_clients.py` now adds a file's missing web origins to existing clients and changes nothing else; locally it was run.
- **Using it:** Test Request, then Client ID and Secret (the dev values in `infra/keycloak/README.md`), then Authorize. A token lasts 5 minutes, with no refresh token, so a `401` means Authorize again. Checked headless on :8002: the token came back from Keycloak and the CDP accepted it.
- **Staging, before the next deploy:** the realm is imported only once, so add `http://STAGING_HOST:8082` to the three clients' Web origins in the console (`infra/staging/README.md`).
- ADR-026 has an *Added 2026-11-11* note under "no proxy": the CDP's pages also call Keycloak, for Authorize.

**Propo**Built (`e4c61998`, at the user's go, to test Order Payments):** the page fills what only has to be unique, so the loop is Test Request, Authorize, then Send, Send, Send. Only the docs pages change, not the API or its rules.
- **What had to be typed before:** `Idempotency-Key`, `event_id` and `data.pos_order_id` new each time (a repeat is replayed, or dropped as `duplicate`); `tenant_id` equal to `Genie-Tenant-Id`; valid times. Nothing else is checked against the database: `outlet_id` is stored without a lookup, and only a `member_id` must exist (`member_not_found`).
- **Examples:** `POST /events` has one complete batch per event type, picked from the example list on the page: *An order completed, paid by e-wallet and cash*, *An order voided*, *An order refunded in part*. `DocumentPosEvents::examples()` builds them per producer (the mini program's has `channel: mini_program` and a UUID order). Not quite the §4.2 example: the order is a Walk-in (`member: null`), because §4.2's `member_id` does not exist (`member_not_found`), and it lists no reservations, because an unknown one fails the event and is retried. `ContractTest` checks every example against the schemas and the producer's rules.
- **Filled on Send:** the page is the CDP's own copy of Scramble's Scalar view, `resources/views/api-docs.blade.php` (`'view' => 'api-docs'` in both Scramble configs). It shows `event_id`, `tenant_id`, `occurred_at`, `pos_order_id`, `completed_at` and `business_date` empty, and `customFetch` fills what is still empty: new UUIDs (from `crypto.getRandomValues`, as staging's plain HTTP has no `crypto.randomUUID`), the header's Tenant, now, today. A void or refund left empty gets the last order the tab completed (`sessionStorage`); with none, it stays empty and is rejected. Every same-origin `POST` gets an `Idempotency-Key` when it has none. A typed value is kept. What went out is logged in the browser console (`[Try it] sent`). The exported specs keep complete values.
- **Locally only:** Authorize comes filled with `genie-pos` on `/docs/api` and `genie-mini-program` on `/docs/api/consumer` (`try_it.dev_client` in the Scramble configs), and the dev realm's three service clients' tokens last an hour (`access.token.lifespan`). `ensure_clients.py` now also adds a file's missing attributes to existing clients; locally it was run. Staging keeps empty fields and 5-minute tokens.
- **More examples (2026-11-11, the user asked for test cases):** a cash voucher taken as payment after tax (`cash_voucher` RM10 and card, `collected` 4233), a discount voucher before tax (`voucher_discount` 500, the service charge and SST on the discounted subtotal, `collected` 3650). A split bill example (two checks in one batch) was added in `5ed726f7` and removed at the user's request. Every bill follows one rule: 10% service charge, then 6% SST on the subtotal after discounts plus the service charge, rounded to the sen. `examples()` now returns named batches (`summary`, `description`, `events`). `TryItExamplesTest` sends each batch through intake and checks the stored orders, for both producers. Specs 0.5.3 and 0.17.3 (0.5.4 and 0.17.5 after the split bill was removed).
- **Checked headless on :8002:** on `/docs/api`, Authorize, then Send twice gave two `accepted` orders, each processed with its two payments in `pos_order_payments`; the void and the refund examples then went to the second order and were processed. On `/docs/api/consumer`, an `OrderCompleted` as `genie-mini-program` was accepted. Specs 0.5.2 and 0.17.2. ADR-026 has an *Added 2026-11-11* note under "where the settings live".
ce 9d — An opt-out link in every marketing SMS, and opting back in (built 2026-11-02)

**[9d](./slices/09d-opt-out-link.md), ADR-037:** the user asked for a page the link opens, which opts the Member out, with a button to opt back in. Every marketing SMS (Broadcasts, Automations, push's SMS fallback, tests) now ends with `Opt out: {base}/o/{code}`, each Member's own code. Opening it asks, and one tap on *Opt out* opts out, so a link preview or scanner does not (first built as a script that posted at once; changed at the user's request); *Opt in again* turns back on exactly what the page turned off.
- **Decided by the user:** D1 (the link in every marketing SMS) and D5 (opting in undoes the opt-out); D2–D4 and D6–D11 proposed in the design and built as proposed, not yet approved one by one.
- **Staff's room:** 153 less `RM0 ` and the link, which depends on `OPT_OUT_LINK_BASE` (`APP_URL` when empty). A short domain is an operations choice (D4).
- **Text written before:** a due Broadcast that no longer fits is refused, never sent in two parts or without the link (D10); the `genie_cdp` migration lists those and the templates (none on dev).
- **Staging:** run both migrations; set `OPT_OUT_LINK_BASE` once a short domain exists. No grants change: the code is not given to `cdp_loader`.

## Slice 12d — All Transactions, and every order event kept (built 2026-11-02)

**[12d](./slices/12d-all-transactions.md), ADR-036:** every CDP user sees every order under *Understand → Transactions*: a period, four KPIs, and a ledger table with a filter on each column, *Edit Columns*, sort, paging and a CSV export. Each order opens at `/transactions/{id}` with its items, payment breakdown, points, Voucher and, for a Member, their orders so far; the Member link needs `members.view_personal`. A profile's *Visits* rows open the order.
- **Decided by the user:** D1 (IDs now, names later), D2 (live, up to today), D3 (every CDP user) and "Do not throw away order data" (D11, D15); the rest approved with "go build".
- **Order data:** `pos_order_lines`, `pos_order_refunds`, `pos_order_refund_lines`, and on `pos_orders` the service charge, tax, item count, points earned and spent, tier at the order and when points expire, all filled from the stored events. `pos_events` is never pruned, and its personal fields are stripped once processed.
- **Speed:** each page and its KPIs under half a second on 2,000,000 orders, but for the middle page sorted by Day Part (510 ms, reachable only by editing the URL). See the slice's *Result*.
- **The ledger table** (`@genie/ui`, `ledger-table/`) is generic: columns, filters and labels are the caller's, the URL state and queries the app's. The Members list can take it later.
- **The warehouse load is unchanged:** the new columns and tables are not in the `cdp_loader` grants or the dlt source, which names its columns.
- **Staging:** redeploy before 27 November, when the old 30-day prune would first delete events, then run the migration (it adds trigram indexes; `pg_trgm` is already there for the Members list).

## Slice 9c — Push for Broadcasts and Automations (group H) (built 2026-11-02)

**[9c](./slices/09c-push.md), ADR-035:** push is a fourth consent Channel, asked by the mobile app only. The Mobile App Backend registers each phone's FCM or APNs token (`PUT`/`DELETE /members/{member}/devices/{device_id}`, consumer contract v0.17) at sign-in, on a new token and monthly; a weekly `push:inactivate-stale` sets phones not heard from for 60 days inactive. Broadcasts and Automations go by SMS, push, or push with SMS for those push cannot reach (no `mobile_app` entitlement, no push consent, no active phone, every phone refused). The Frequency Cap counts both channels together; the Quiet Hours hold both. Tests go to the Tenant's Test Accounts (Messaging settings) on every channel, replacing slice 9's typed phone.
- **Decided by the user:** D1–D4, D6 (the Mobile App Backend's team provides the credentials), D11 (no `mobile_app` falls back to SMS), D16 (Test Accounts), D20 (weekly, 60 days, inactive not deleted), D21 (FCM and APNs); D5–D19 approved with "go".
- **Dev:** `PUSH_GATEWAYS=fake` (the default). The Fake phone lists each phone's pushes and can *uninstall the app* on one to try the fallback.
- **Staging and production:** run the migrations and re-run the `cdp_loader` grants. Production needs `PUSH_GATEWAYS=fcm,apns` with the Firebase service account and the APNs `.p8` key from the Mobile App Backend's team, and refuses the fake.

## Slice 06b — Refunds give back what the order spent (group E) (built 2026-11-02)

**[06b](./slices/06b-refunds-give-back.md):** a void or refund gives back what the order spent, as well as taking back what it earned. Points held on the order come back in the refund's share (all of them on a void) to the lots they were spent from, with their dates; any past their date expire at once. The Voucher copy comes back on a void or a full refund, and its Campaign loses the credit. A newer completion takes them again.
- **Decided by the user:** D1 (pro rata; the Voucher only on a void or full refund) and D2 (the lots' own dates); D3–D14 approved with "go". Paused mid-build on 2026-10-30 ("wrap up"), finished on 2026-11-02.
- **`point_lot_spends`** records which lots every debit took from and every give-back returned to. Its migration rebuilds the spends made before it by replaying each Member's ledger (`inferred`), and lists any Member whose replay disagrees with their lots (none on dev).
- **Staging:** run the migration (it is forward only; back up `genie_cdp_customer` first), and re-run the `cdp_loader` grants (`reservations.returned_at`). The next load reloads `reservations` once.

## Slices 13f and 13g — Crediting orders, and points offers (built 2026-10-30)

**After 13e, an order's Campaign depended on which copy the app held.** The user compared the options on the [Crediting Stacked Vouchers](https://claude.ai/artifact/5KUe8augECjFHnE1w8BsEK) page and decided them, and [ADR-034](../../../../adr/034-the-cdp-picks-what-an-order-uses.md) records the approach.
- **[13f](./slices/13f-cdp-picks-the-copy.md):** the app holds a Voucher by `voucher_id`, and the CDP picks the copy: Campaign and Automation copies first, the newest first, then bought copies. The Wallet lists each Voucher once with a count. Consumer contract v0.14. **Built** ([result](./slices/13f-cdp-picks-the-copy.md#result-2026-10-30)): `MemberVoucher::scopeCreditOrder()` is the rule; `VoucherHolds::hold()` takes a `voucher_id`; `Wallet` groups by Voucher.
- **[13g](./slices/13g-points-offers.md):** a Campaign's or Automation's offer is a Voucher or points for a complete profile, one per Campaign. Revised the same day: the user said a points grant is "fill up your profile, earn 100 points", earned by the Member's own edit in the app, by the Members a Campaign reached. Then the points boost was removed before release (D24): its results would credit orders that would have come anyway. The Voucher Issue becomes the Offer Issue, `offer_members` records whom a points offer reached, and a profile offer's results are completions, not orders. A *Profile complete* Segment fact. Consumer contract v0.15. **Built** ([result](./slices/13g-points-offers.md#result-2026-10-30)): `Offers::give()` gives either kind, `ProfileOffers::completed()` runs in `SelfService::updateProfile()`, and `OfferPicker.vue` is the form's offer. `PointsOfferSeeder` gives a profile offer to Hungry House's Members whose profile is incomplete. On staging, re-run both `loader_role*.sql` before the first load.
- **Decided by the user:** 13f's D1–D3 and 13g's D1–D4; the rest approved with "go" for each.
- **Dev data:** Campaigns 12 (*Fill in your profile (browser check)*) and 13 (*Double points over RM20 (browser check)*) went to the *Incomplete Profile* Segment from the browser check. When the boost was removed, Campaign 13 lost its offer, and its two boost entries became `adjust` entries, so balances stand.

## Slice 13e — Several copies of a Voucher, and Rewards by Tier (built 2026-10-30)

**Group C without R8, designed and built the same day** (`87462f9`) ([design and result](./slices/13e-reward-copies-and-tiers.md), D1–D11). The user deferred the free item (R8), and chose that a Campaign or Automation gives a copy "whatever how many voucher they already owned" (D2), after first choosing to keep the skip.
- **Several unused copies:** the index `member_vouchers_one_unused` is gone. `VoucherWallets::issue()` inserts a copy for every live Member, so `already_held` is 0 from now on; the Voucher page and a Broadcast's page show it only for older issues that skipped someone. Slice 10b's D5 still holds: a Campaign's later Broadcast skips Members an earlier one gave its Voucher.
- **Holds:** the app names the copy it holds, as before (D4; *superseded by 13f: the app names the Voucher, and the CDP picks the copy*). The Wallet lists each copy with its own `member_voucher_id`, and the app may group them by `voucher_id`.
- **Rewards:** several per Voucher (the unique index is gone), each with `rewards.tiers` (Tier codes, or null for every Member). `Reward::isFor()` checks the Member's Tier from `MemberStanding`. The shop shows only Rewards open to it, with `unused_copies` instead of `held`. An exchange of another Reward is `409 reward_not_for_tier`, and `409 reward_already_held` is gone. A code the programme no longer has matches no one; the staff list says *No current Tier*, and the form drops it on save.
- **Staff:** *Who can exchange it* on the Reward form (*Every Member* or *Only these Tiers*), a *Who* column on the list, and the Voucher picker offers Vouchers that are Rewards already.
- **Seeders:** `RewardSeeder` adds a 10-point Reward of the same Voucher for the top Tier, and `VoucherSeeder` issues only to Members without an unused copy, so the fake mobile app's runs don't pile copies up.
- **Dev data:** Hungry House has Reward 3, *RM3 off, Gold price (browser check)*, at 15 points for Gold, from the browser check.

## Slice 9b — The opt-out page; no opt-out line in SMS (built 2026-10-30)

**Group F, changed again by the user and built the same day (`551ed5d`)** ([design](./slices/09b-opt-out-page.md), [ADR-033](../../../../adr/033-members-opt-out-on-a-cdp-page.md)). The user dropped both STOP and the link ("decide later; just drop the line"), then chose a page in the CDP that "works for both mini-program open new tab, and SMS link. but dont implement SMS link first", where "token validation is enough to identify the user".
- **SMS are `RM0` and staff's text**, 149 characters for staff. `BroadcastText::OPT_OUT` and the composer's `optOut` are gone. The migration `2026_11_04_000000_drop_the_sms_opt_out_line` cut the line from scheduled Broadcasts' text (forward only).
- **STOP is gone:** `StopReplies`, the Fake phone's *Reply STOP* and its route, and the fake gateway's replies. `ConsentSource::StopReply` stays for older rows.
- **The opt-out page:** `GET|POST /o` (`OptOutController`, `opt-out.blade.php`), outside the `web` group, so it has no session, cookie or CSRF check. A Member Token in the POST body (`MemberTokens::verify`: the CDP's key, not expired, issued to a consumer client) withdraws every channel through `SelfService::setConsent` with source `opt_out_page`. Anything else is a `403` page. 30 a minute per IP (`throttle:opt-out`). Consumer contract v0.12, §3.8.
- **Checked:** Pest (`OptOutPageTest`, the migration in `CampaignsTest`); `fake_mini_program.py` posts its Member Token to the page at the end, so each run's Member ends opted out; curl against :8002 (200 with `no-referrer`, `noindex`, `no-store`). Not yet looked at in a browser.
- **Open, before the first real Broadcast:** POS sign-ups who use neither the mini program nor the app cannot opt out (the SMS link, or staff withdrawal on request).

## Slice 10b — Broadcasts belong to Campaigns (built 2026-10-30)

**Asked by the user, designed and approved ("go") on 2026-10-30, and built the same day (`5e2f428`)** ([design](./slices/10b-campaign-broadcasts.md), D1–D14).
- **A Campaign is the offer:** a name and an optional Voucher. **A Broadcast is one message under it:** its own Segment version, text (`body`, composed into `text`) and time, with the status slice 10 gave the Campaign. A Campaign has any number; creating one may add its first in the same form. Automation runs still own their Broadcasts (exactly one owner, a check constraint).
- **Each Broadcast gives the Campaign's Voucher only to Members no earlier Broadcast of it gave it** (D5), keyed `broadcast:{id}`. The Voucher is fixed once a Broadcast starts sending (D7). A Broadcast without text only issues the Voucher (D6).
- **The review** (D8): the form fetches `review: true` as JSON (`BroadcastReview`) and shows the exact SMS, the Segment version, reach, the Voucher, timing, the quiet-hours hold and an upper-bound cost. Saving sends `reviewed_text`, refused if the server now composes another (D9). A template only copies its body into the text box.
- **Routes:** `/campaigns/{campaign}/broadcasts/create|{broadcast}|{broadcast}/edit|{broadcast}/cancel`. `/broadcasts` and `/broadcasts/{id}` redirect to the Campaign's or the Automation's page. The nav's *Broadcasts* became *SMS templates*. `campaigns.cancel` is gone (cancel per Broadcast).
- **Results are per Broadcast** in `cdp_campaign_orders` and `cdp_campaign_results` (`broadcast_id`), summed for the Campaign (D12). dbt links a Broadcast to its issue through `broadcasts.voucher_issue_id`; issue keys were not re-keyed.
- **The migration** (`2026_11_03_000000_broadcasts_belong_to_campaigns`) is forward only. It moved each Campaign's send onto its Broadcast, gave each of slice 9's staff Broadcasts a Campaign named after its template, and renamed `campaign_audiences` to `broadcast_audiences`. It was checked by hand on the dev database (12 Broadcasts, all owned; 247 audience rows moved), not by a test, since `down()` refuses. A dump of the dev `genie_cdp` from before it was taken to `/private/tmp/claude-502/-Users-bx-chiew-dev-work-genie-suite/a4dc6527-38ea-4df5-a21b-aaee4eb086af/scratchpad/genie_cdp-before-10b.dump` (a temporary folder, so it may be gone).
- **The warehouse load:** `broadcasts` now loads `voucher_issue_id` and `updated_at` and merges on `updated_at`. Re-run the grants (`bin/setup`, or `data-pipeline/cdp/sql/loader_role_cdp.sql` as `postgres` with `-v password=…`) before the next load.
- **Dev data** (Hungry House): every earlier Campaign keeps its id, now with one Broadcast; slice 9's staff Broadcast is under Campaign 11, "Weekend noodles"; cancelled Campaign 1 is a cancelled Broadcast.

## Slice 11 — Campaign ROI (built)

**Designed and approved 2026-10-29, and built the same day** ([design and result](./slices/11-campaign-roi.md), D1–D12; its *Result* lists the differences).
- **Credited orders:** an order whose Voucher reservation was confirmed with a copy a Campaign or Automation run issued (`voucher_issues.issue_key`), unless voided. The money is in dbt: `cdp_campaign_orders` (per order, no Member IDs) and `cdp_campaign_results` (per Campaign or run). The CDP reads them through `App\Warehouse\CampaignResults`; `App\Campaigns\CampaignResult` computes ROI, so the list and the pages agree.
- **POS Orders keep `gross`, `promotion_discount` and `voucher_discount`** from `totals`. Older orders were backfilled from their stored completion, or from the confirmed Voucher discount when the event was already deleted.
- **The food cost %** is per Tenant, in `cost_settings` (`genie_cdp`), set at `/results-settings` (`campaigns.manage`). A change restates every Campaign at the next build. With none, gross profit and ROI are empty.
- **Campaign and Automation pages are read-only for `cdp.view`** (D10): the lists, `GET /campaigns/{id}` and the new `GET /automations/{id}` (results by month). **An Automation's edit form moved to `/automations/{id}/edit`.**

- **`raw_cdp` loads every column as nullable** (`_nullable_columns` in `data-pipeline/cdp/source.py`). Without it, dlt copied the CDP's `NOT NULL` onto `raw_cdp`, and adding `pos_orders.gross` failed the load on the rows already there. A dev pipeline that failed that way needs its pending packages dropped (`p.drop_pending_packages()`) and the columns set nullable in its stored schema.
- **`sms_deliveries.updated_at` is kept by a trigger** (`touch_updated_at()`), since Deliveries change in bulk through the query builder. `migrate:fresh` drops tables but not functions, so the migration uses `create or replace`.
- **Results lag a day:** they are as of the last Closed Day. To see today's in dev, build with the var: `run_dbt('build', ['--select', 'tag:cdp', '--vars', '{cdp_as_of_date: "2026-10-29"}'])` from `sync.transform`, which loads `dbt/.env` (bare `dbt build` in `dbt/` needs it sourced).
- **Dev data left on 2026-10-29** (Hungry House): the food cost % is 32; Campaign 8 "ROI check" sent the Voucher "RM5 off (ROI check)" to "Browser check: joined lately" (7 copies; its 7 SMS capped), and one app order used a copy: RM16.90 sales, RM9.89 gross profit, ROI 198%.

## Slice 10 — Campaigns + Automations (built)

**Designed and approved 2026-10-29, and built the same day** ([design and result](./slices/10-campaigns.md), D1–D15; its *Result* lists the differences).
- **Campaigns** (`App\Campaigns`) send a Voucher and/or an SMS to a Segment version, now or later. They replace *New Broadcast* and *Issue to a Segment*.
- **Automations** (`App\Automations`) act on Member Moments that the Customer API records (`App\Customer\Moments`).
- **Quiet hours and the Tenant-wide cap** are kept in `DeliverSms`, from the Messaging Rules (`App\Customer\Messaging\MessagingSettings`).

- **`composer run dev` runs no scheduler.**
  - A Broadcast sent now is queued at once, but one scheduled for later waits for `broadcasts:dispatch` (`campaigns:dispatch` before slice 10b).
  - Automations wait for `automations:run`.
  - Held SMS wait for `sms:release-held`, and Moments for `moments:record`. SMS a dead worker left *sending* are failed by `sms:fail-stuck` after an hour.
  - Run them by hand, or `php artisan schedule:work` in `apps/cdp`.
- **Moments settle for 60 seconds** before an Automation reads them (`MemberMoments::SETTLE_SECONDS`). Run `automations:run` a minute after `fake_pos.py`.
- **`SendBroadcast` (was `SendCampaign`) and `DeliverAutomationRun` retry 5 times,** backing off up to an hour, before the Broadcast or run is marked failed. Until then, its page shows *Sending*. The worker's `--tries=1` does not cap them, since the jobs set their own `tries`.
- **`rhythms:rebuild`** recomputes every Member's rhythm from their orders, for a database that had orders before slice 10's migration. **`rhythms:check`** compares them with the warehouse's and logs the Members that differ.
- **Dev data left on 2026-10-29** (Hungry House):
  - Campaigns 1 to 7 from the browser check.
    - 1 is cancelled.
    - 2 to 5 went to Members who no longer exist.
    - 6 sent the Voucher "RM5 off (seeded)" and "Weekend noodles" to the Segment above.
    - 7 was sent while quiet hours were set to 11:00 to 13:00 (now back to the defaults). Its 7 SMS are held until 13:00 on the 29th, and go out the next time `sms:release-held` runs after that.
  - The `joined` Automation "Welcome", switched on, with the template "Weekend noodles". Each `fake_pos.py` run makes it send.

## Slice 9 — Broadcasting (built)

**Moved up by the user on 2026-10-27** ("let's bring up broadcasting feature asap"), right after 8b. 8c (membership history), 14 (PDPA deletion) and 7 (Vouchers) follow it. **Built 2026-10-27**, with a fake gateway standing in for iSMS until the account exists ([design and result](./slices/09-broadcasting.md); its *Follow-ups* list what the account needs).

- **What the plan says:** B1–B5 and U1–U2 in [`01-product.md`](./01-product.md): SMS through iSMS, email (provider TBD), WhatsApp through the Meta WhatsApp Cloud API, each behind an adapter; templates with personalisation (name, points balance, voucher code), WhatsApp's following Meta's approval; consent per channel at send, and opt-out replies (STOP) honoured; send now or scheduled, with quiet hours per Tenant; delivery status per recipient; sends audit-logged. `02-architecture.md` has the `queue:broadcast` worker and provider webhooks. `apps/cdp/CONTEXT.md` defines *Broadcast* and the per-Member, per-channel send.
- **Questions for the user:**
  - Providers for v1: iSMS and Meta's WhatsApp Cloud API as planned? Which email provider (dev has Mailpit)? Accounts and credentials per Tenant, or Genie's?
  - Who it goes to in slice 9: a Segment's latest version (the Audience Snapshot is slice 10's), a hand-picked list, or a test send only?
  - Templates: personalisation fields in v1, WhatsApp template approval (submitted from the CDP, or registered by hand), and languages.
  - Consent at send: re-read at send time (ADR-023: opt-out must work before the first Campaign), how STOP replies arrive per channel, and the quiet hours.
  - Messaging cost: recorded per send for slice 11's ROI?
- **Answered by the user on 2026-10-27:**
  - **Accounts:** Genie's own, not each Tenant's, with **more than one provider per channel and failover** between them.
  - **Slice 9 is SMS only.** WhatsApp sending, and its templates submitted to Meta from the CDP, come in a later slice.
  - **SMS:** iSMS first, behind a failover chain; the second Malaysian gateway is not chosen yet, so its adapter waits for the account (a fake gateway stands in for tests).
  - **Audience:** a Broadcast goes to a Segment, sent now, to its Members with consent at the send. Slice 10 adds the frozen Audience Snapshot, scheduling and vouchers.
  - **Email:** left out for now.
  - **Opt-out:** every SMS ends with an opt-out line ("Reply STOP…"), and a STOP reply through the gateway's inbound webhook withdraws the Member's SMS consent. Needs a two-way number.
  - **`RM0`:** the CDP adds the prefix Malaysian marketing SMS must start with to every Broadcast, counted in the length; staff cannot remove it.
  - **Personalisation:** the brand (Tenant) or outlet name only. No Member fields (name, points, tier) in slice 9.
  - **Cost:** each send records its parts and the rate used, for slice 11. No quiet hours and no cost estimate before sending in slice 9.
  - **WhatsApp templates (when WhatsApp comes):** written in the CDP and submitted to Meta from it, with their approval status shown; only approved ones can be sent.
- **Design:** [`slices/09-broadcasting.md`](./slices/09-broadcasting.md), approved by the user on 2026-10-27 with D9–D13: delivery in the Customer API, STOP opts out at the latest sender's Tenant, failover only before a gateway accepts, one SMS part, and test sends.
- **What 8b leaves for it:** `SegmentFacts::memberIds()` (a Segment's Members as of the last Closed Day) and `tally()`'s reach per channel, which counts consent from the marts. The send itself must check consent in the Customer API, not the warehouse, since the marts are a day old.

## Slice 8 — Segments (built)

**Slice 8 resumed on 2026-10-27,** after slices 6, 13a and 13b. The user agreed that it may change `data-pipeline/` ("Slice 8, and data-pipeline/ may change"); the first attempt at 8a had been reverted because they had not yet.

**8a is built** (the warehouse path; its *Result* is in [`slices/08-segments.md`](./slices/08-segments.md)): `raw_cdp`, the dbt marts `cdp_member_daily`, `cdp_member_profile` and `cdp_refresh`, the CDP's step of the nightly batch build (ADR-003, "The CDP's step"), the roles `cdp_loader` and `cdp_reader`, and the CDP's read-only `warehouse` connection with `MemberFacts` and `FactsAsOf`. **8a2 is built too:** tier, tier reached, points balance, points earned and redeemed per day, and points expiring (D14; its *Result*). **8b is built too** (its *Result*): the builder, the live panel, versions and the 9 Prebuilt Segments, with the loyalty facts in the catalogue. **8c is built too** (its *Result*): each Segment's membership is recorded daily and loaded into `raw_cdp`. The user's Segments prototype is kept outside the repo (`docs/plans/customer-data-platform/prototype/` is untracked on purpose; do not commit it).

- **Decided with the user (D1–D5):**
  - **D1 (revised 2026-10-22): rules run in the warehouse**, as Gate 2 approved. dbt builds the member-profile mart, and the CDP queries it. The user first chose the CDP database (2026-10-21), then reversed it. Their concern is the builder's **live preview**: the Member list must change as the rules are edited. That works because each edit re-queries the mart; only the facts lag, up to the last refresh (daily, see below). The mart has no personal data, so the preview reads names from the CDP by Member ID. The warehouse path does not exist yet, and this slice builds it: the `raw_cdp` load, the dbt models, a daily refresh (as the CDP's step of the Dashboard's nightly batch build; see D12) and a read-only warehouse connection for the CDP.
  - **D2:** the v1 facts are Visits and spend, where and how, Lifecycle Stage, and profile and consent. Items and categories ordered, tier and points wait.
  - **D3:** Lifecycle Stages use the Dashboard's churn bands.
  - **D4:** rules are an AND of OR-groups, one level only (the user: "one level AND group for now").
  - **D5:** each save that changes the rules creates a version that never changes.
- **Decided with the user on 2026-10-27, after reading `CDP_HANDOFF.md` again (D6–D9 in the design; the file was removed on 2026-10-30, in git at `65049c3`):**
  - **D6:** window facts take one path. They are summed from a per-Member-per-day mart when the query runs, for any N, and count back from the mart's as-of date. This settles "presets or one path" below.
  - **D7:** prebuilt Segments are data that only Genie changes: synced on release as new versions, and duplicated by Tenants who want to change one. The list still needs agreeing.
  - **D8:** membership history is recorded daily in `genie_cdp` and loaded into the warehouse through `raw_cdp`.
  - **D9:** slice 8 splits into 8a (the warehouse path), 8b (the builder and prebuilt Segments) and 8c (membership history). PDPA deletion is slice 14, after slice 8.
- **Also decided on 2026-10-27:** D10 (P1: the live panel shows the count, reach on each channel, and a sample of 20 Members for `members.view_personal` only), D11 (P2: outlet, channel and order-type values are POS IDs until slice 7), D12 (the refresh runs daily at 04:00 Malaysia time, set in config). P3 gave way to the read-only warehouse connection.
- **Still decided from 2026-10-22:** windows are presets in multiples of 7 days (28, 63, 91, 182, 364) plus a custom N (D6). **Birthday:** the full birthday may land in `raw_cdp` (dlt tracks lineage), and marts expose the **birth month only**. Record this as a refinement of ADR-022 decision 3. The birthday Automation (slice 10) reads the CDP database, not the warehouse.
- **Then, also on 2026-10-27, from the Segments prototype (`prototype/Segments · Customer Data Platform.html`):**
  - **D3 is revised.** Lifecycle Stage is judged against a Member's own usual gap: Active, Lapsing, At risk, Dormant, plus Never visited. The Dashboard moves to the same definition later (listed under slice 12).
  - **D7's first set:** 9 general Segments, adding the `usual_gap_days` and `top_outlet_share` facts.
  - **D13:** the prototype's Compare view goes to slice 12.
- **Done on 2026-10-27, before code:** the design's *Refinements*, *Pieces*, *Docs*, *Verification* and *Not in this slice* were rewritten for 8a–8c. `01-product.md` (S1–S3), `02-architecture.md`, `04-slices.md` and `apps/cdp/CONTEXT.md` were updated. The design's *Docs* section lists what is still to change while building: ADR-003, ADR-022 and `data-pipeline/README.md`.
- **The nightly schedule exists now** (it came with `feature/dashboard`): `sync:tenants` in the Dashboard at `SYNC_DAILY_AT` (03:00) queues each Tenant's Sync, then `BuildBatchLayer` runs `python -m sync.batch`, one dbt build at a time (ADR-003). The CDP's refresh is a second step of that batch build (the design's *Refinements*; the user agreed, 2026-10-27).
- **Also settled on 2026-10-27:** under 3 Visits, a fixed 14-day gap stands in for the usual gap (S4 holds), and gender stays out of the warehouse and the builder.
- **Useful facts from this session:**
  - The `segments.build` permission already exists in `genie-auth`. The Marketer role has it but no personal data.
  - The CDP's `warehouse` connection exists since 8a (see *The warehouse (slice 8a)* below).
  - `pos_orders` has the `(tenant_id, member_id, completed_at)` index the facts query needs.

## Slice 6 — Loyalty

**Deferred 2026-10-21, resumed and built 2026-10-27 (`4abdebe`).** Its design and result are in [`slices/06-loyalty.md`](./slices/06-loyalty.md); slice 13b amended D4 and D5 (points are spent only through points-to-cash). The notes below are kept for reference.


The slice is listed in [`04-slices.md`](./04-slices.md): the Points Ledger, earning on the amount collected, tiers, Rewards, points reservations (§3.6), and release (§3.7) unless slice 7 comes first (slice 5, D3). Write its design under `slices/` first, and ask the user about the product questions it raises (earning rate, tiers, expiry, what a Reward is) before designing.

**Points from slice 5** ([`slices/05-pos-integration.md`](./slices/05-pos-integration.md)):
- **Earning hooks into `ApplyPosEvent`:** `OrderCompleted` already resolves the Member and stores the POS Order in one transaction per event, newest `order_version` wins, and `OrderRefunded` is accepted and processed as a no-op until this slice reverses points (§4.3). Points must be credited once per order and follow version changes and voids.
- **The loyalty fields are placeholders:** lookup and sign-up return `tier: null`, `points_balance: 0` and `available_vouchers: 0` (`PosMemberResource`).
- **New checkout endpoints** go under `routes/api.php`, and get service auth, the Tenant, the rate limit and idempotency from the `api` middleware group. Errors are `ApiProblem`s, rendered as `problem+json` by `Problems`. Document them for Scramble and re-export `openapi.json`.
- **A voided order is not a Visit** (the user, 2026-10-21): a Visit is the customer coming in for a meal. Count Visits with `Member::visits()` (non-voided); `Member::orders()` has them all. A voided order earns nothing. **A Visit is one order** (the user, 2026-10-21): orders are not grouped into sittings, since one person usually pays for the whole table.
- **Contract v0.2** is ready for the POS team, with the OpenAPI spec and schemas. Q3, Q7 and Q8 are open, and Q1 and Q2 are partly answered.

**Points from slice 3:**
- **Every CDP page** uses `CdpLayout` and gates on `Identity::can(Permission::…)`. The page title goes to `CdpLayout`'s `title` prop, which the topbar shows as the page's only `h1`; a new section adds its nav item in `CdpLayout`'s `navItems`.

**Points from slice 3b:**
- **The chrome is shared:** `AppShell`, `AppSidebar`, `AppTopbar` and `NavUser` live in `@genie/ui/components/app-shell`, and their CSS in `@genie/ui/theme.css`. A change there reaches the Dashboard and the CDP; recheck both. They carry no copy (`labels` prop) and no routing (each nav item brings `href` and `active`).
- **Shared components carry no copy:** callers pass every visible string, translated with the app's own catalogue. **Translations are paused (from slice 12c):** new strings need no MS or ZH entry, since a missing one shows in English (Laravel's `__()` and `@genie/i18n`'s lookup both fall back to the key). `AppTest`'s catalogue check, which finds single-quoted `__('…')` calls only, is skipped; un-skip it when translations resume and fill the gaps it lists.
- **Running the CDP** for the browser or the smoke test: `composer run dev` in `apps/cdp` (:8002, Vite :5175, and two queue workers), against Keycloak's `cdp` client. The Keycloak README has the steps.
- **Open follow-ups:** the mobile sidebar `Sheet` hard-codes its sr-only title and description in English. The Dashboard's Blade view still links the unused Hanken Grotesk and a second copy of Urbanist. `LocaleId` and `LocaleCookie` are duplicated in the Dashboard and the CDP.

**Points carried over from the plan:**
- **Slices 4 to 13** follow the contract in [`contracts/genie-pos-cdp.md`](../../contracts/genie-pos-cdp.md). It is v0.2 (slice 5) and still awaiting the POS team's review; slice 5 built on it without that review (D1).
- **Charts and KPI cards** moved to `@genie/ui` in slice 12a (`a851301`).

## TODO

The user's list (from 2026-11-11). Ask the user before building any item not yet started.

1. **Refactor `raw_cdp` out of the Dashboard's database `genie_analytics`, into its own `genie_cdp_dwh`.** Not designed yet: write a short design first. Today the CDP's warehouse load writes `raw_cdp` into `genie_analytics`, the Dashboard's warehouse (`ADB_DATABASE`). The CDP's dbt marts are built there too, and the CDP reads them through its read-only `warehouse` connection. Where the database is named today:
   - `apps/cdp/config/database.php` (`WAREHOUSE_DATABASE`, default `genie_analytics`) and `apps/cdp/.env.example`;
   - `data-pipeline/.dlt/secrets.toml.example`, the load's destination;
   - `data-pipeline/cdp/sql/reader_role.sql`;
   - `infra/staging/README.md`: on staging, `WAREHOUSE_DATABASE` and the load's destination are the Dashboard's `ADB_DATABASE`, and the `sync` service gives dbt the same `ADB_*`.
2. **Fix the Vouchers v2 warehouse load, and open its MR to `main`.** Not built. Ship it before, or with, the staging deploy (item 4). Explained with diagrams at <https://claude.ai/artifact/N2do5fCKNPUoUAgG8ShPCD> (source `docs/ecosystem/vouchers-v2-ingestion-bugs.html`, not committed).
   - **The fix, in `data-pipeline/cdp/source.py`:**
     - `pos_orders` gets `reload=1`, so `cash_voucher_paid` reaches `raw_cdp`. The migration changed no order's `updated_at`, and dlt adds a column only when a row carries it.
     - `reservations` gets `where="kind in ('voucher', 'cash_voucher')"` and `reload=2`, so an order that used only a cash voucher credits its Campaign (ADR-041, point 9).
   - **With it:** update `stg_cdp__voucher_uses.sql`'s comment and `tests/test_cdp_source.py`, and add a `cdp_campaign_orders` case in `dbt/models/cdp/_cdp__unit_tests.yml`: an order whose only use is a cash voucher copy, credited with its `cash_voucher_paid`.
   - A first attempt, `720bc149` on `fix/cdp-load-vouchers-v2`, was deleted locally and on `origin` at the user's request (2026-11-11).
3. **A seeder for Vouchers v2 and Campaigns, so staging shows the new features.** Not started. Today's seeders (`apps/cdp/database/seeders`: Member, Voucher, Reward, PointsOffer) make discount vouchers only, and nothing seeds a Campaign. The new seeder should cover a cash voucher, a capped Voucher, a paused Voucher, a Campaign with a Broadcast, and the birthday-month Automation. It should issue through the Wallets code, as `VoucherSeeder` does, so Campaign ROI credits the seeded orders. How staging was seeded on 2026-11-04: a throwaway `dc run --rm` container with dev dependencies, then `rhythms:rebuild --tenant=3`. The existing seeders still work on Vouchers v2, so re-seeding is not needed for the deploy.
4. **A staging deploy runbook for Vouchers v2.** Written (2026-11-12): *Once: the Vouchers v2 deploy* in [`infra/staging/README.md`](../../../../../infra/staging/README.md). Not run yet. It needs item 2 on `main` first: without the `pos_orders` reload, `raw_cdp.pos_orders` has no `cash_voucher_paid` until an order changes, and `stg_cdp__pos_orders` fails. It keeps the warehouse where `raw_cdp` already is on the host (before `d38ae63c`, dbt built in the Dashboard's `DB_DATABASE`), so moving it stays item 1's.

## Still-open product questions

- **Consumer channels:** which mini-program platforms, and whether M9 is in v1. Push (K6) is in v1 as a marketing channel (the user, 2026-10-29; group H).
- **Email provider** (production; dev uses Mailpit). Keycloak's invitations need it too.
- **Deployment model:** pool, silo or both, and data residency. Keycloak works under all of them.
- **Refunds:** decided 2026-10-29: reverse the earn, and give back the points and the Voucher spent (group E).
- **Holdout groups:** in v1 (the user, 2026-10-29; group G), as ADR-020 recommends, because a holdout cannot be created after a Campaign is sent.
- **Later identity work:**
  - rechecking entitlements and roles on token refresh (declined for 2b);
  - custom roles per Tenant;
  - the self-hosted Dashboard's local user management using the shared catalogue ([`deployment-user-provisioning`](../../../deployment-user-provisioning/01-product.md)).

## Later phases (kept from `CDP_HANDOFF.md`)

`CDP_HANDOFF.md` was written in another chat on 2026-10-22 and superseded by ADR-025; it was removed on 2026-10-30 (in git at `65049c3`). These ideas from it still hold for what comes after v1. None is decided for this plan; ask the user before building any of them. Everything here is per Tenant, which the original did not consider.

- **Behavioural events** (page and product views, add to cart, sign-in) come from an **off-the-shelf, self-hosted collector** (RudderStack, Snowplow or Jitsu; not chosen), not one built in-house.
  - **Start collecting early,** even before anything uses the events: behavioural history cannot be backfilled.
  - **Start with 10–20 events,** tied to Segments the business expects to build, in **one tracking plan** (names and properties) that events are checked against. Prefer server-side events; send from the client only what the server cannot see.
  - **Tracking consent** (cookies) is honoured by the collector from the start.
- **Columnar storage** (ClickHouse, managed rather than self-hosted, since the team has not run it) when the events arrive. They are append-only, 100–1,000× the rows of orders, and Segment queries scan many rows but few columns. Events land there directly, never in Postgres, so nothing migrates later. **No query joins two engines:** what it needs from Postgres is copied in first.
- **Every derived table stays rebuildable** from raw events, the identity map and the copied business data. A new derived table comes with its way to rebuild.
- **Identity stitching** (an anonymous visitor, then a Member who signs in):
  - **Two levels.** `member_id` is the Customer API's and is never merged automatically. A separate profile ID groups anonymous IDs, devices and the Member for marketing.
  - **Deterministic rules only** (the same signed-in Member, the same verified phone). No probabilistic matching and no ML.
  - **Facts are never rewritten** by stitching. They keep the IDs they were recorded with; an identity map with `valid_from`, `valid_to` and the `rule` that made each link is joined at read time. So a merge can be undone, and anonymous history joins the profile on its own.
  - **A customer asking to combine two accounts** is a Customer API operation: an alias with an audit trail, not a rewrite of old orders.
  - **PDPA erasure is the only change to facts,** and it must reach every store, the collector's included (slice 14 is the start).
- **Segments:**
  - A fact-level rule used often is **promoted to a column behind the same compiler** (slice 8, D6).
  - **Real-time evaluation** of simple rules comes later and must not change the rule format. **Multi-step journeys** and **real-time triggers** (an abandoned cart) come after that.
- **Shared metrics** (lifetime value, revenue) have one definition, used by the Dashboard's marts and the CDP's alike.
- **If Redis arrives,** the cache and the queues get separate instances: an eviction policy such as `allkeys-lru` on a shared one can evict queued jobs.
- **If a message bus arrives** (Kafka or Redpanda; managed or not): consumers are idempotent on the event's ID, keyed by Member to keep each Member's order, and long-running PHP consumers exit after a fixed number of messages or a memory limit, for Supervisor to restart them. POS's outbox and POS Event inbox already work this way over HTTP.

## Working agreements with this user

- **Their global rule:** give development cost less weight. Prioritise quality, simplicity, robustness, scalability and long-term maintainability.
- **Each slice:**
  1. Write a short design under `slices/` and commit the docs before code starts.
  2. Build.
  3. Verify against the baseline.
  4. Record the result in the same file, then commit.
- **Test with Tenant 3, Hungry House.** It is the dev realm's main Tenant (`owner@genie.test`), `FakeKeycloak::claims()`'s default, and the Dashboard seeder's Tenant 3 (`ceo@hungryhouse.com`). Use it in new fixtures, seed data and manual checks.
- **Ask before committing to a decision the user owns.** Record decisions in the plan docs and ADRs as they are made, not at the end.
- **Glossary:** CDP terms live in [`apps/cdp/CONTEXT.md`](../../../../../apps/cdp/CONTEXT.md), and staff identity terms in the *Staff identity* section of [`apps/dashboard/CONTEXT.md`](../../../../../apps/dashboard/CONTEXT.md).
