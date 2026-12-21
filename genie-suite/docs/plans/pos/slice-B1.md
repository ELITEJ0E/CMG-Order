# Slice B1: the POS API skeleton

*The map for B1's worker. The plan is [plan.md](./plan.md) ("The backend", C7). Work in the worktree `/Users/bx.chiew/dev/work/genie-suite-pos`, branch `feature/pos-plan`. Keep notes in `notes-B1.md` beside this file.*

## Goal

`apps/pos`: a Laravel 13 app that is an **API only**, with no Inertia, Vite, Blade pages (bar the docs page), `package.json` or front end. It is wired into the suite the way `apps/cdp` is, and nothing else is in it yet. When it's done, `composer test` passes in `apps/pos` on this worktree's own test databases, and the exported OpenAPI document is pinned.

## What to build

1. **The app.** `composer create-project laravel/laravel` (Laravel 13) into `apps/pos`, then remove the front end: `resources/js`, `resources/css`, `vite.config.*`, `package.json`, the welcome view and its route. Set composer `name` to `genie/pos`, with a description. Requirements match the CDP's versions (`apps/cdp/composer.json`):
   - `php ^8.3`, `laravel/framework ^13.17`, `dedoc/scramble ^0.13.49`, `laravel/tinker`;
   - dev: `pestphp/pest ^4.7`, `pestphp/pest-plugin-laravel ^4.0`, `laravel/pint`, `mockery/mockery`, `nunomaduro/collision`, `fakerphp/faker`;
   - `autoload-dev` maps `Genie\\Testing\\` to `../../packages/testing/`;
   - `extra.pest.plugins` = `Genie\\Testing\\ParallelProcesses`;
   - scripts `test` (`config:clear`, then `artisan test --parallel`), `migrate` and `migrate-fresh` (schema prepare, then migrate);
   - `dev`: `php artisan serve --host=localhost --port=8004` with `queue:listen`, through `concurrently` only if the CDP's form needs pnpm. Otherwise a plain serve is fine, since the app has no package.json; record the call in the notes.
   - No `genie/auth` yet (B3).
2. **Database.** Postgres `genie_pos`, schema `pos`:
   - `config/database.php`: `pgsql` with `search_path` `pos`, as the CDP's `config/database.php:99`.
   - A `schemas:prepare` command, mirroring `apps/cdp/app/Database/PrepareSchemas.php` (100 lines; one connection only here).
   - `.env.example`: `DB_DATABASE=genie_pos`, `DB_USERNAME=pos_app`, port 54321, as the CDP's.
   - `phpunit.xml`: `DB_DATABASE=genie_pos_testing` as `postgres`/`postgres`, mirroring `apps/cdp/phpunit.xml`. The Unit suite holds `tests/Unit` only; the `packages/testing` tests stay in the CDP's.
   - `tests/bootstrap.php`: `WorktreeDatabases::apply(dirname(__DIR__), ['DB_DATABASE'])`, as `apps/cdp/tests/bootstrap.php`.
   - `tests/TestCase.php`: `ParallelDatabases::register($app)`, as `apps/cdp/tests/TestCase.php` (without `withoutVite`).
3. **Logins and setup.**
   - `infra/postgres/roles/genie-postgres.sql`: add `pos_owner` and `pos_app`, documented in its table, created only when their passwords are passed, as the others are. `genie_pos` lives on `genie-postgres` (the Dashboard's server).
   - `infra/postgres/grants/app.sql`: add its table row (`genie_pos` | `pos_owner` | `pos_app` | `pos`).
   - `bin/setup`:
     - add `genie_pos genie_pos_testing` to `DATABASES` (line 18);
     - add an `app.sql` line in `grant_apps` (lines 49–51 pattern);
     - pass `pos_owner_password=dev-pos-owner` and `pos_app_password=dev-pos-app` to the roles script (around line 117);
     - add a step "Setting up the POS" after the CDP's (lines 128–153 pattern: `composer install`, `.env`, the missing-keys loop, `key:generate`, `migrate_as pos`, `composer run migrate`);
     - extend the header comment.
   - `bin/dev`: `pos) echo "apps/pos 8004 #a5b4fc" ;;` in `app_info` (line 27). Don't add `pos` to the default app list (line 42). Update the usage comment and the error message.
   - **Edit these scripts, but don't run `bin/setup`, `bin/dev`, or any migration against the dev database `genie_pos`**: that is the shared Postgres. Tests may run.
4. **Errors.** RFC 9457 problem+json for everything under `/api`, mirroring `apps/cdp/app/Http/Api/{Problems,ApiProblem}.php` and `bootstrap/app.php:109-112`:
   - 404 `not_found`, 405 `method_not_allowed`, 422 `validation_failed` with `errors`, 429 `too_many_requests`, 500 `server_error` (no detail outside debug);
   - `ApiProblem` for domain errors with a `code`.
5. **Routes.**
   - `routes/terminal.php` under `api/terminal/v1` (middleware group `terminal`, empty for now apart from `throttle`), and `routes/admin.php` under `api/admin/v1` (group `admin`, the same).
   - One endpoint: `GET /api/terminal/v1/time` → `{ "now": RFC 3339 UTC with milliseconds }`. Devices check their clock skew against it.
   - Keep Laravel's `/up` health route.
   - Every response carries `Genie-Request-Id`: echoed from the request when it's a UUID, otherwise a new UUIDv7. Middleware, tested.
6. **API docs (ADR-026).**
   - Scramble with the Scalar renderer pinned to 1.74.0, as `apps/cdp/config/scramble.php` (203 lines; take only the parts that apply).
   - Two documents: `terminal` at `/docs/api` and `admin` at `/docs/api/admin`, local only.
   - Error responses documented as problem+json (the CDP's `app/Http/Api/Docs/ProblemResponse.php`).
   - Export to `resources/contracts/terminal/openapi.json` and `resources/contracts/admin/openapi.json`.
   - A contract test failing on drift, mirroring `apps/cdp/tests/Feature/Api/ContractTest.php` (149 lines).
7. **Arch tests** (`tests/Arch`):
   - no `dd`, `dump`, `ray` or `env()` outside `config/`;
   - `App\Domain` (empty now: add a `.gitkeep` or a placeholder test) must not use `Illuminate`, since B2 puts the plain-PHP rules there.
8. **Feature tests:** `/time`, the request-ID header, each problem shape (unknown route, wrong method, validation through a test-only route, a thrown `ApiProblem`), the docs pages answering locally, and the schema `pos` existing after migrate.
9. **Docs.**
   - `apps/pos/README.md`: what it is, how to set it up and test it, the port, the APIs.
   - A line for `apps/pos/` in the root `AGENTS.md` project directory: "POS backend (Laravel 13, API only) on :8004; client unconfirmed; plan in docs/plans/pos/plan.md".

## Checks before handing back

- `cd apps/pos && composer test`: everything passes.
- `vendor/bin/pint --test`: clean.
- `bash -n bin/setup bin/dev`.
- `git status` shows only `apps/pos/`, `bin/setup`, `bin/dev`, `infra/postgres/`, `AGENTS.md` and `docs/plans/pos/notes-B1.md`. `vendor/`, `.env` and `storage/` are ignored.

## Out of scope

Auth (B3), domain rules (B2), any table beyond Laravel's own (decide whether to keep Laravel's default `users`, `cache` and `jobs` migrations: keep `cache` and `jobs`, and drop `users` and `password_reset_tokens`, since POS staff come in B3; record the call), staging compose, Reverb, Octane.
