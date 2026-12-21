# Cleaning up genie-suite to genie-backoffice's standard

**Status:** Plan, 2026-12-14. Nothing is built yet. It comes before M1 of [`backoffice-merge.md`](../full-suite/backoffice-merge.md): the Back Office is copied into a repo that is already in shape.

## Why

The user finds genie-backoffice's layout clean and would rather not use genie-suite as the base until it reaches the same standard (2026-12-14). Compared on 2026-12-14, genie-backoffice's `origin/main` against genie-suite's `origin/main` (before `feature/pos-plan`, which merges first and adds the POS):

| | genie-backoffice | genie-suite |
|---|---|---|
| Entries at the root | 13 | 23 |
| Tracked files | 562 | 3,932 |
| Files under `docs/` | 31 | 713, of which 646 are plans; 138 of those are agents' notes and slice maps |
| README | A tree of the repo, a table of apps and ports, how to run it | Setup steps only; it doesn't mention the POS, the tablet app, the Mini Program or the pipeline |
| Apps | Every one the same plain Laravel layout | Each with its own extras |
| Rules | `CONVENTIONS.md`, 90 lines, rules first | Spread over `AGENTS.md`, ADRs, glossaries and plans |

**What to take from genie-backoffice:**
- a README that opens with a tree;
- one short `ARCHITECTURE.md` (which app reaches which data, and why);
- one short `CONVENTIONS.md`;
- every app the same shape;
- a root where each entry's purpose is obvious.

**What not to take:**
- **The running changelog.** It is 968 lines that must be read before each change, which doesn't scale; commits, ADRs and plans already record the same.
- **Models written in each app.** 24 models exist in both its api and portal, and 22 of them already differ.

## The standard

### The root

```
genie-suite/
├── apps/            dashboard · cdp · pos · pos-terminal · mini-program (later: backoffice, backoffice-api)
├── packages/        ui · i18n · genie-auth · genie-export · genie-period · testing (later: genie-shared)
├── data-pipeline/
├── infra/           what runs: docker · keycloak · postgres · staging
├── tools/           what developers run: tenant-generator
├── docs/            PRODUCT.md · ARCHITECTURE.md · CONVENTIONS.md · adr/ · plans/ · archive/
├── bin/             setup · dev · demo-tenant · test-databases
├── .claude/  .mcp.json
└── README.md  AGENTS.md  CLAUDE.md (a link to AGENTS.md)  CONTEXT.md  CONTEXT-MAP.md  demo-tenants.yaml  package.json  pnpm-*.yaml
```

`demo-tenants.yaml` stays at the root: 37 files name it.

### An app

A Laravel app has Laravel's own files and nothing else at its top level. Its terms are in `CONTEXT.md`; a README is there only when running the app differs from `bin/dev` (`apps/pos-terminal`, `apps/mini-program`). An app with a frontend adds its build files (`package.json`, `vite.config.ts`, `tsconfig.json`, `eslint.config.js`, `vitest.config.ts`). An app that deploys adds `Dockerfile`, `Dockerfile.dockerignore` and `docker/`. Editor, CI and AI-tool folders live at the root or nowhere.

Inside `app/`:
- `Domain/` holds rules that don't touch Laravel, where an app has them. The POS's `Domain/Order` holds the reducer mirrored in Dart, while `app/Orders` holds the Laravel side.
- Next to it, one folder per feature.

This is how the POS works already. It is written down in `CONVENTIONS.md`, not imposed on the other apps by moving code.

### Docs

- `docs/` holds `PRODUCT.md`, `ARCHITECTURE.md`, `CONVENTIONS.md`, `adr/`, `plans/` and `archive/`, and nothing loose besides.
- An area's own doc lives with the area (`data-pipeline/docs/`, an app's `CONTEXT.md`).

### A plan's life

- **While it is built:** a plan folder holds `plan.md` and its log, plus the slice maps, notes, screenshots and inventories it uses.
- **When it is done:** the commit that marks it done deletes the working files. Git keeps them, and the plan keeps its decisions and log.

`AGENTS.md` gets this rule, so it holds from now on.

## Slices

| Slice | What | Done when |
|---|---|---|
| C1 | **Delete leftovers.** No code changes | The list below is gone; every app's tests and `bin/setup` pass as before |
| C2 | **Tidy the docs** | `docs/` holds only the standard's entries; finished plans hold only `plan.md`, their log and what they still point to |
| C3 | **The README, `ARCHITECTURE.md` and `CONVENTIONS.md`** | A newcomer can find every app, its port, its data and how to run it from the README alone |
| C4 | **One app shape** | Every app's top level matches the standard, or the plan's log says why not |
| C5 | **The data pipeline's root** | Its entry scripts live in a folder; the runner, Dockerfile, docs and staging commands point at them |

Then M1 of the merge.

### C1: delete leftovers

| What | Why it goes |
|---|---|
| `.cursor/` (11 plans, last changed 2026-11-05, and a `verify-genie` skill), `.cursorignore`, `apps/dashboard/.cursor/` | Cursor isn't used; the plans are history |
| `apps/dashboard/.github/` | The repo is on GitLab; these workflows never run |
| `data-pipeline/.tmp_pipelines/` | A test run's leftovers; add it to `.gitignore` |
| `apps/dashboard/docs/*.json` | Two AI Engine handoff samples that nothing references |
| `infra/fake-pos/` | See below |

**`infra/fake-pos/`:** three scripts that play a client against a running CDP, last changed 2026-11-02:
- `fake_pos.py` plays the POS;
- `fake_mini_program.py` plays the Mini Program Backend;
- `fake_mobile_app.py` plays the Mobile App Backend.

| Script | Replaced by | Verdict |
|---|---|---|
| `fake_pos.py` | The real POS: `apps/pos/app/Cdp` delivers its events, and `apps/pos/tests/Feature/Cdp/CdpContractTest.php` holds it to the CDP's contract | Delete |
| `fake_mini_program.py` | The real Mini Program Backend (genie-backoffice's api, coming in by the merge); the consumer API changed on 2026-12-04, after the script | Delete |
| `fake_mobile_app.py` | Nothing yet: no Mobile App Backend exists in either repo. The CDP's Pest tests cover the endpoints it calls | Delete (decision 1) |

The CDP seeders `PointsOfferSeeder`, `RewardSeeder` and `VoucherSeeder` mention `fake_mobile_app.py` in their comments; those lines change in the same commit. The archived midfi handoff keeps its mentions, as history.

### C2: tidy the docs

- **Loose files in `docs/`:**

  | File | Goes to |
  |---|---|
  | `app-index.html` | Archive; only the ai-gateway-refactor plan links to it |
  | `dashboard-missing-marts.md` | `docs/plans/dashboard/` |
  | `data-orchestrator-comparison.md` | `data-pipeline/docs/` |
  | `glossary-data-pipeline.md` | `data-pipeline/docs/`, or merged into the pipeline's glossary |

- **Finished plans:** each plan folder's status is checked with the user, and the working files of finished ones are deleted.

  | Folder | Working files |
  |---|---|
  | `customer-data-platform` | 81, plus `voucher-builder-v11/` (393 files, 367 of them screenshots) |
  | `tenant-generator` | 43 |
  | `full-suite` | 12 |
  | `warehouse-indexes` | 2 |

  The POS plan is being built (43 working files), so its files stay until it is done.
- **`docs/backlog/`:** `merge-proposal.md` is now decided and has a plan; it gets a pointer to its plan and moves to `archive/`. `mini-program-cdp-decisions.md` and `roles-ownership-handoff.md` are checked with the user.
- **The rule in `AGENTS.md`:** a plan's working files go in the commit that finishes it.
- Every link to a moved file is fixed in the same commit (`git grep` for the old path).

### C3: README, ARCHITECTURE, CONVENTIONS

- **`README.md`**, in genie-backoffice's shape:
  - the tree from the standard above;
  - a table of each app: what it is, its port, its database;
  - `bin/setup` and `bin/dev`;
  - links to `PRODUCT.md`, `ARCHITECTURE.md`, `CONVENTIONS.md` and `CONTEXT-MAP.md`.

  The details now in the README (database logins, warehouse logins) move to `ARCHITECTURE.md`.
- **`docs/ARCHITECTURE.md`:** which product owns which data; who calls whom, and with what credential; the databases and their logins; the diagram from the architecture page. It links to ADRs for the why, and repeats none of them.
- **`docs/CONVENTIONS.md`:** the rules every app follows, gathered from `AGENTS.md`, ADRs and plans:
  - one shape per app;
  - `Domain/` and feature folders;
  - no app reads another's tables;
  - one migration owner per database;
  - what is shared through `packages/`;
  - tests;
  - staging files by path.

  `AGENTS.md` keeps the instructions for agents and points to it.

### C4: one app shape

Per app, one commit each:

| App | Changes |
|---|---|
| `apps/dashboard` | `stubs/dbml-to-laravel/` deleted, if the generator isn't used; Prettier files kept only if the other frontend apps adopt them too (decision 3) |
| `apps/cdp` | `.env.staging.example` moves to `infra/staging/` beside the other staging files |
| `apps/pos` | `README.md` folds into `CONTEXT.md` and the root README, unless it says how to run something `bin/dev` doesn't |
| `apps/mini-program` | Kept as is (plain Node, outside Laravel); its README stays |

### C5: the data pipeline's root

Seven entry scripts sit at `data-pipeline/`'s root:
- `eios_pipeline.py`, `eios_hh_pipeline.py`, `mp_api_pipeline.py`, `mp_db_pipeline.py`, `tenant_pipeline.py`;
- `generate_mock_eios.py`, `generate_mock_mp_api.py`.

They are named in up to 17 places: the runner, the Dockerfile, docs, staging commands. They move into a folder (for example `pipelines/` and `scripts/`), with every reference in the same commit. The mock generators are deleted if `bin/demo-tenant` has replaced them. This slice waits until no one has open work in `data-pipeline/`.

## How it is built

- On its own branch and worktree; the user is asked first, as for any worktree.
- Other agents work in this checkout (the POS tablet's files, `AGENTS.md`, `data-pipeline/` on 2026-12-14). A slice that moves a file waits until no one has uncommitted work on it, and stages its files by path.
- Each slice is one or a few commits; after each, the apps' tests and `bin/setup` run as before.

## Decisions

### 1. `fake_mobile_app.py`

- **Decision:** delete it with the other two, or keep it until a Mobile App Backend exists.
- **Recommendation:** delete. It hasn't been run since the consumer API changed, the CDP's tests cover its endpoints, and the mobile app team's backend will be the real check.
- **If you don't answer:** C1 moves it to `tools/` and leaves it for you.

### 2. Laravel Boost

- **Decision:** `laravel/boost` is a dev dependency of the Dashboard only (`boost.json`); genie-backoffice's apps carry only its setup stub. Either every Laravel app uses it, or the Dashboard drops it too.
- **Recommendation:** drop it. `AGENTS.md` and `CONVENTIONS.md` are the agents' instructions, and a second, generated set can contradict them.

### 3. Prettier

- **Decision:** only the Dashboard has `.prettierrc`. Either every frontend app uses it, from the root, or none does.
- **Recommendation:** from the root, for every app.

### 4. Which plans are finished

- **Decision:** for each plan folder in C2's table, whether its working files can go.

## Log
