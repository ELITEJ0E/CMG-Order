# Conventions

The rules every app in the suite follows, for people and agents alike. Each rule is short; where there is a reason
worth keeping, it is in the ADR named.

## Data

- **Each product owns its data.** No app reads a table another app builds (ADR-018).
- **Personal data stays in the CDP's own database** (ADR-022).
- **One migration owner per database.** An app's web and workers sign in as a login that reads and writes rows only;
  migrations run as the owner (ADR-044).
- **A new login or grant goes in `infra/postgres/`,** and `bin/setup` applies it.

## Code

- **Shared code lives in `packages/`.** Don't copy code from one app into another.
- **A component more than one app draws lives in `@genie/ui`.** An app keeps its own version only where its prototype
  differs from the design system, and lists it in its deviations file (ADR-048).
- **The period math is in two places:** `packages/genie-period` (PHP) and `@genie/ui/lib/period` (TypeScript). Change
  both together.
- **pnpm, not npm.** One workspace at the repo root.
- **Use each product's terms** as its `CONTEXT.md` gives them, in code and in docs.

## Design

- **Designer files set the look, and are not edited:** `packages/ui/theme/*.tokens.json` and their `*.tokens.css`, and
  the older, unwired token files under `apps/dashboard/resources/css/`. Regenerate the CSS with
  `pnpm --filter @genie/ui tokens:build`.
- **Where a build departs from the designers' prototype on purpose, the app's deviations file says so.** Don't revert
  an item it lists.

## Tests

- **An app's whole suite is `composer test`.** `--parallel` runs 4 workers, each on its own test databases.
- **A linked worktree has its own test databases,** so tests there disturb no one. Drop them with
  `bin/test-databases drop` when the worktree goes.

## Git

- **Stage files by path** (`git add <path>`), never `git add -A` or `git commit -a`: someone else may have uncommitted
  work in the same checkout.
- **Every checkout shares one Postgres, Keycloak, job queue and set of ports.** Migrating, starting or stopping
  servers, and running `bin/demo-tenant up` or `reset` affect everyone.

## Docs

Each kind of content has one home. A fact is written once and linked from elsewhere.

| Kind | Home | Read by |
|---|---|---|
| What the suite is for, and what matters now | `docs/PRODUCT.md` | People and agents |
| Where things are, and how to set up and run | `README.md`, and an area's own `README.md` | People first |
| Which app owns which data; ports, databases, logins, packages | `docs/ARCHITECTURE.md` | People and agents |
| Rules every app follows | This file | People and agents |
| Terms | `CONTEXT.md` per product, listed in `CONTEXT-MAP.md` | People and agents |
| Why a decision was made | `docs/adr/` | People and agents |
| An area's reference: contracts, deviations, runbooks | With the area (`apps/<app>/docs/`, `data-pipeline/docs/`, `infra/staging/`) | People and agents |
| How an agent should behave here | `AGENTS.md` (`CLAUDE.md` is a link to it), `.claude/` | Agents |
| Plans, slice maps and build notes | `docs/plans/`, on the feature branch, while it is built | Agents |

- **A plan is temporary.** It lives in `docs/plans/` on its feature branch, committed so that every worktree and agent
  can read it, and is deleted before the branch merges, so `main` holds no plans. Git keeps the history.
- **What outlasts the build moves out of the plan before it goes:** a port or a login to `ARCHITECTURE.md`, a rule to
  this file, a reason to an ADR, a term to a `CONTEXT.md`.
- **A README says how to use what is there now.** Steps for a change that has already been made don't stay in it.
