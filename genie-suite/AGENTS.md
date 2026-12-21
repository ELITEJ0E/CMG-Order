Instructions for agents working in this repo. Facts about the repo are in the docs below, which people read too; this
file holds only how to work here.

## Read first
- [docs/PRODUCT.md](docs/PRODUCT.md): what the suite is for, what matters now, what's not being done. Read it before planning work or deciding scope.
- [docs/CONVENTIONS.md](docs/CONVENTIONS.md): the rules every app follows, and where each kind of doc goes. They bind you.
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): which app owns which data, ports, databases and logins, the shared packages, how tests get their databases.
- [CONTEXT-MAP.md](CONTEXT-MAP.md): each product's glossary (`CONTEXT.md`), and how the products relate. Use a product's terms as its glossary gives them.
- [README.md](README.md): the repo's layout, `bin/setup` and `bin/dev`.

## Project Directory
apps/dashboard/ - Dashboard (Laravel + Inertia + Vue), :8000. Glossary in apps/dashboard/CONTEXT.md.
apps/cdp/ - Customer Data Platform (Laravel + Inertia + Vue), :8002, SaaS only. Glossary in apps/cdp/CONTEXT.md. Component tests (Vitest) `pnpm test`, UI tests against the hi-fi prototype `pnpm test:ui`, both in apps/cdp; the test levels: apps/cdp/tests/ui/README.md.
apps/backoffice/, apps/backoffice-api/ - the Back Office (Blade) and the Mini Program's API, copied from genie-backoffice and not yet in bin/setup or bin/dev (docs/ARCHITECTURE.md).
apps/pos/ - POS backend (Laravel 13, API only) on :8004, database genie_pos, for the Android app (Flutter, apps/pos-terminal: outside the pnpm workspace, Flutter pinned with FVM, local dev and tests in its README); glossary in apps/pos/CONTEXT.md, why in ADR-051, plan in docs/plans/pos/plan.md. Not started by bin/dev unless named (`bin/dev pos`); its tests `composer test` in apps/pos.
apps/mini-program/ - POC (plain Node, no dependencies). Not started by bin/dev; see its README.
packages/ - what the apps share (docs/ARCHITECTURE.md, "Shared packages").
data-pipeline/ - dlt (open source, no dlthub) and dbt (`dbt/`: the Dashboard's and the CDP's projects); its notes, the dbt environment included, in data-pipeline/AGENTS.md, which loads when working there.
infra/ - docker, keycloak (the dev realm and dev users, in its README), postgres (logins and grants), staging.
tools/tenant-generator/ - Demo Tenants; run through bin/demo-tenant.
bin/ - setup (re-runnable), dev [app...], demo-tenant, test-databases.

## Agents working together
Several agents may work at once. Every checkout shares one Postgres, Keycloak, job queue and set of ports, so tell the user before you migrate, start or stop servers, or merge. `bin/demo-tenant up` and `reset` write to the shared databases, so tell the user before either; `--dry-run` only reads. Tests are the exception: each linked worktree runs them on its own test databases, so run them freely in a worktree of your own, and tell the user first only in the main checkout or a checkout another agent is using. Stage your own files by path (`git add <path>`), never `git add -A` or `git commit -a`: another agent may have uncommitted work in the same checkout.

## Plans
A plan, its slice maps and its notes are your working files, not the repo's record. They live in docs/plans/ on the feature branch, committed, and are deleted before it merges. Before deleting one, move what outlasts the build to its home (docs/CONVENTIONS.md, "Docs"): a port or a login to docs/ARCHITECTURE.md, a rule to docs/CONVENTIONS.md, a reason to an ADR, a term to a CONTEXT.md.

## Asking the user for a decision
Every decision you need from the user, asked in chat, is at most 80 words, in this shape:
- **Decision:** what needs deciding, in one sentence.
- **Options:** 2 or 3
- **Recommendation:** one option by its letter, and why in a clause.
- **If you don't answer:** what the build does meanwhile.
- **Details:** a link to everything else (context, examples, Affects links, build notes, history).

A call the build has already made is not a decision: it goes in the plan's notes, not to the user.

## Frontend
Keep `packages/ui/theme/*.tokens.json` and their `*.tokens.css` untouched: designers provide them. Regenerate the CSS with `pnpm --filter @genie/ui tokens:build`. The older, unwired token files under apps/dashboard/resources/css/ are designer files too.
A component more than one app draws lives in `@genie/ui` (ADR-048). Don't copy a component from one app into another.
When matching a prototype, don't revert an item listed in the app's `deviations.md`, in its plan folder. Each names the prototype its app follows.
