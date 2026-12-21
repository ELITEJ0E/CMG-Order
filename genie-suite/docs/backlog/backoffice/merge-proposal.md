# Bringing genie-backoffice into genie-suite

**Status:** Backlog. The user has not decided between one repo and two (2026-12-03); the goal is a seamless experience either way ([seamless-suite](../../plans/full-suite/seamless-suite.md)). Proposed 2026-11-25; nothing in it is decided, and nothing is being built from it. Nothing moves until the user decides and the mini-program team agrees. The steps, names and recommendations below are a proposal to consider, not a plan.

## The proposal

Move genie-backoffice (GitLab `genie-group/backoffice`) into genie-suite:

- its four apps go into `apps/`;
- its shared package goes into `packages/`;
- its MySQL data, staging included, is copied into Postgres;
- it deploys from genie-suite's staging setup;
- the old repo is made read-only.

This first step changes nothing customers or staff see. Once it is done, the new Back Office (hi-fi "Back Office Setup Hi-Fi, 24 Nov", in `reference/`) is built in genie-suite, replacing the old portal screen by screen.

## Why

1. **The hi-fi makes the Back Office part of the suite.** It has one sidebar with the Tenant's logo, then Back Office, Dashboard and CDP. It uses the Dashboard's v1.2 tokens, a Setup Guide, slide-ins, and sign-up with a plan. genie-suite already has all of these in `@genie/ui`, `genie/auth` and the Tenant Portal.
2. **Product suite integration needs their data now.** Examples: their stores against the CDP's outlets, and the Mini Program Backend against the CDP's consumer API (ADR-029, ADR-030). One repo and one Postgres make that a join, not a link between two systems.
3. **Their screens get rewritten anyway; their rules don't.** The portal is Blade with inline CSS, and the hi-fi redraws every screen. The domain rules carry across as they are: points earning, payment providers and the credential vault, payment channels per store, outlet tiers.
4. **The repo is young.** 7 commits (the first two squashed), 31 migrations, and no tests beyond Laravel's example test. It only gets more expensive to move later.

## What moves where

| genie-backoffice | genie-suite | Term in `apps/cdp/CONTEXT.md` | Notes |
|---|---|---|---|
| `apps/api` | `apps/mini-program-backend` | Mini Program Backend | Owns the schema: all 31 migrations live here. Also serves the landing site's onboarding. |
| `apps/portal` | `apps/backoffice` | (Back Office, new term) | The old Blade portal. The hi-fi replaces it screen by screen. |
| `apps/mini` | `apps/mini-program` | Mini Program | Today's proof of concept there (Hungry House menu plus the WalletWallet pkpass loyalty card) is set aside in step 1, then folded in (step 1b). |
| `apps/landing` | `apps/landing` | — | Moved as is. Deleted once the hi-fi's sign-up replaces it. |
| `packages/genie-shared` (`genie/shared`) | `packages/genie-shared` | — | Composer path repository, like `genie/auth`. |
| `deploy/` | `infra/` (the staging compose and its README) | — | Each app keeps its own containers. |
| `docs/` (CHANGELOG, CONVENTIONS, ARCHITECTURE, `changelog/`) | `docs/plans/backoffice/history/` | — | Kept as a record. From then on, changes are recorded the suite's way (below). |

The names follow the glossary. They are a proposal like everything else here.

## Step 1: move it, changing nothing users see

**Done when** every page and API call behaves as it does today, from genie-suite, on dev and on staging, against Postgres with today's staging data.

### 1. Freeze

- mini-program team pushes everything, and the last commit is tagged `pre-suite` in genie-backoffice. No commits there after the tag; anything after it would have to be moved by hand.
- The local checkout has uncommitted changes (`scripts/dev.sh`, an untracked `deploy/docker-compose.dev.yml`). Commit or drop them first.
- The freeze lasts until step 1 is live on staging. How long is agreed with mini-program team.

### 2. Tests first, written against today's behaviour

There are no tests to tell us whether the move broke anything. Before moving the code, write feature tests for the flows that matter:

- portal: sign in, edit and save a store (with payment channels), save a menu item with tier prices, payment gateway settings (secrets stay hidden), rewards settings, QR generator;
- Mini Program Backend: menu by store and service type, business payload (`rewards.*`), policies, onboarding, Sanctum sign-in;
- mini: menu, checkout, the free-order Confirm page, payment page;
- landing: onboarding through to the portal handoff.

They run on MySQL in genie-backoffice first, so they record today's behaviour. They then move with the code and must pass on Postgres.

### 3. Move the code

- Copy the code across, without history. The move commit names genie-backoffice's last commit, and the old repo stays readable on GitLab.
- Composer: `genie/shared` through a path repository. npm becomes pnpm: the apps join the root pnpm workspace and their `package-lock.json` files go.
- Each app's `AGENTS.md` and `CLAUDE.md` merge into the suite's: one set of conventions, not two.

### 4. MySQL to Postgres

What I checked:
- no raw SQL;
- no `like` that depends on MySQL ignoring case;
- no MySQL-only column types.

`unsignedInteger` and `->after()` are ignored on Postgres, and `->change()` works there.

- **Database:** a database `genie_backoffice` with schema `backoffice`, prepared by the Mini Program Backend's migrations, as ADR-038 does for the CDP.
- **Apps' own tables:** the apps' sessions, cache and jobs stay in that same database, with each app's table prefix as today.
- **Server:** on staging, the operational Postgres (`cdp-postgres`), not the warehouse's. Ordering should never wait on Sync or dbt (open question 2).
- **Things to check after the switch:**
  - NULL ordering in `orderBy` (about 20 calls);
  - booleans stored as `tinyint(1)` today;
  - the two `json` columns on `mini_configs`;
  - decimal money columns.

### 5. Local wiring

- **`bin/setup`:**
  - creates the database;
  - writes the four `.env` files;
  - generates `GENIE_PAYMENTS_KEY` once and writes the same value to the Mini Program Backend and the Back Office (a different value makes saved credentials unreadable);
  - runs the migrations.
- **`bin/dev`** starts the four apps, each on its own port.
- **Ports** are set when the merge is decided, not before. They must avoid the suite's 8000–8002 and the 8003+ worktree range.
- **`docs/agent-roles.md`** lists the new apps and their owner.

### 6. Staging

- Add the four apps to the suite's staging compose, in the same pattern as the CDP:
  - one image per app;
  - a migrate service that runs once per `up`;
  - workers where an app queues jobs.
- **Uploads need a volume.** The portal saves images to its `public` and `uploads` disks:
  - menu, category, item and modifier images;
  - Mini Program logos and service-type icons.

  The current compose mounts no volume for them, so today they live inside the container.
- The deploy steps go in the "Once" section of `infra/staging/README.md`, as every branch's do.
- The URLs the apps use to reach each other are set for staging: `GENIE_API_URL`, `GENIE_PORTAL_URL`, `GENIE_MINI_URL`, `MINI_DOMAIN`.

### 7. Copy the data, at cutover

1. Stop the old apps; MySQL stays up.
2. Back up MySQL with `mysqldump`, and keep the dump.
3. Create the schema on Postgres with the migrations, not with the copy tool.
4. Copy data only, with pgloader. Leave out `migrations`, `sessions`, `cache*` and `jobs*`.
5. Reset every ID sequence to its table's highest ID.
6. Check the copy:
   - row counts table by table, MySQL against Postgres;
   - booleans, the `json` columns and money columns spot-checked;
   - every saved payment gateway credential decrypts with the carried-over `GENIE_PAYMENTS_KEY`.
7. Copy the uploaded files into the new volumes.
8. Run the step 2 tests' flows by hand on staging.
9. Keep the old stack stopped, not deleted, until the user signs step 1 off.

Staff sign in again (sessions are not copied). Sanctum tokens copy as they are.

### 8. Retire

genie-backoffice becomes read-only on GitLab. Its README points to genie-suite.

## After step 1

These are not part of this proposal. They are listed so the order is clear.

| Step | What |
|---|---|
| 1b | Fold the proof of concept's pkpass loyalty card into `apps/mini-program`, then delete the proof of concept. |
| 2 | One identity: a Business is a Tenant; the Back Office signs in through `genie/auth` and Keycloak; the Back Office takes over Tenants and staff from Keycloak's console (ADR-047), with the landing site's onboarding and the hi-fi's sign-up. The Mini Program's customer sign-in moves to the CDP's consumer API (ADR-030). |
| 3 | Build the hi-fi in `apps/backoffice` with Inertia, Vue and `@genie/ui`, replacing the Blade screens; then delete them. |

## For mini-program team: working in genie-suite

- **One repo, branches and MRs to `main`.** The user merges. Each job has one lane, as `docs/agent-roles.md` describes. It also explains what the checkouts share: one Postgres, one Keycloak, the job queues and the ports.
- **What changes:**
  - Postgres, not MySQL;
  - pnpm, not npm;
  - new screens in Inertia, Vue and `@genie/ui`, not Blade;
  - terms in each app's `CONTEXT.md`;
  - decisions as ADRs in `docs/adr/`;
  - plans in `docs/plans/<area>/`.

  The running `CHANGELOG.md` stops; commits, plans and ADRs record what it recorded.
- **What doesn't change:** each app is its own deployable unit with its own containers. `mini` still reaches data only through the Mini Program Backend.

## Risks

| Risk | What guards it |
|---|---|
| No tests, so a broken flow goes unnoticed | Step 2 writes them first, on MySQL |
| A commit lands in genie-backoffice after the copy | The `pre-suite` tag; the move checks it is still the tip |
| Data changes type on the way to Postgres | Step 7's checks, and the MySQL dump kept |
| Uploaded images lost on a rebuild | Volumes in step 6; files copied in step 7 |
| Saved gateway credentials unreadable | The same `GENIE_PAYMENTS_KEY`, checked in step 7 |

## Open questions

| # | Question | Who | Recommendation |
|---|---|---|---|
| 1 | Merge at all, and when; how long the freeze lasts | the user, with mini-program team | Merge, freeze as short as step 1 allows |
| 2 | Which Postgres on staging | the user | The operational server (`cdp-postgres`), away from Sync and dbt |
| 3 | Where genie-backoffice runs today: host, ports, domains (`mini.genie.app`, `api.genie.app`, `portal.genie.app`), where its uploaded files are | mini-program team | Needed before cutover |
| 4 | Ports, dev and staging | the user | Set once the merge is decided |
| 5 | App names | the user | As in the table above |
| 6 | Who owns the Menu: the glossary has POS as its system of record; the hi-fi sets menus in the Back Office | PM | Not needed for step 1; settle before step 3 |
