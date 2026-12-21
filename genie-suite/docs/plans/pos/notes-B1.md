# B1 notes: the POS API skeleton

*Worker's notes for slice B1 ([slice-B1.md](./slice-B1.md)). What a later slice needs: signatures, paths, decisions.*

## What is where

| What | Where |
|---|---|
| Routing, middleware groups, exception rendering, commands | `apps/pos/bootstrap/app.php` |
| Terminal API routes (`api/terminal/v1`, group `terminal`) | `apps/pos/routes/terminal.php` |
| Admin API routes (`api/admin/v1`, group `admin`) | `apps/pos/routes/admin.php` (empty) |
| Rate limiters `terminal`, `admin`; Scramble registration | `apps/pos/app/Providers/AppServiceProvider.php` |
| Rate limits (requests a minute) | `apps/pos/config/pos.php`: `pos.terminal_api.requests_per_minute` (600), `pos.admin_api.requests_per_minute` (300) |
| Problem documents | `App\Http\Api\Problems::handles(Request): bool`, `Problems::render(Throwable): JsonResponse` |
| Domain errors | `new App\Http\Api\ApiProblem(int $status, string $errorCode, string $detail, array $extensions = [], array $headers = [])` |
| Documenting an endpoint's own errors | `#[App\Http\Api\RespondsWithProblem(int $status, string $code, string $when)]` on the controller method (repeatable) |
| Errors every operation documents (429, 500) and the `Genie-Request-Id` parameter | `App\Http\Api\Docs\DocumentProblems` (operation transformer, both APIs) |
| 422 in the docs | `App\Http\Api\Docs\ValidationProblem` (exception-to-response extension) |
| Problem schema in the docs | `App\Http\Api\Docs\ProblemResponse::make(Components, int $status, array<code, when>)` |
| Request ID | `App\Http\Middleware\AssignRequestId` (global, `HEADER = 'Genie-Request-Id'`, `Context` key `request_id`) |
| `GET /time` | `App\Http\Terminal\TimeController` (invokable) |
| Schema command | `App\Database\PrepareSchemas` (`schemas:prepare`; static `prepare(Connection): 'created'\|'ready'`) |
| Scramble configs | `config/scramble.php` (terminal, the default API), `config/scramble-admin.php` (what differs) |
| Exports | `resources/contracts/{terminal,admin}/openapi.json`; `php artisan scramble:export [--api=admin]` |
| Test base | `tests/TestCase.php` (ParallelDatabases), `tests/RefreshPosDatabase.php` (schemas:prepare then migrate:fresh), `tests/Pest.php` (Feature uses both) |
| Domain namespace | `app/Domain/` (`.gitkeep`); `tests/Arch/ArchTest.php` keeps it free of `Illuminate` |

Problem codes so far: `not_found` (404), `method_not_allowed` (405, with `Allow`), `validation_failed` (422, `errors` by
field), `too_many_requests` (429, with `Retry-After`), `service_unavailable` (503), `server_error` (500; detail is the
exception's message only when `app.debug`). Any other 4xx HTTP exception gets its status phrase as a snake-case slug
(`content_too_large`, `unsupported_media_type`).

## Decisions (each with why)

- **Users, password resets and sessions migrations dropped, with `App\Models\User`, its factory and `config/auth.php`**:
  POS staff come in B3, and the framework's default auth config fills in until then. Kept `cache` and `jobs` (throttle
  and queue use the database driver in dev).
- **Sessions off: `SESSION_DRIVER=array`** (default in `config/session.php` and in `.env.example`): the APIs are
  stateless and nothing reads a session.
- **Docs pages without the `web` middleware group**, only `RestrictedDocsAccess`: no session or cookie is needed, and
  there is no sessions table. Local only: no `viewApiDocs` gate is defined, so staging and production get 403.
- **Scramble's own Scalar view (`scramble::scalar`)**, not the CDP's custom `api-docs` view: the CDP's view exists for
  its Try it event fillers, which the POS doesn't have.
- **`proxyUrl => null` in the Scalar renderer config**: Scramble 0.13.55 (what `^0.13.49` resolves to now) merges its
  defaults into the renderer config and fills in `https://proxy.scalar.com`; null keeps it off, as ADR-026 wants.
- **`composer run dev` uses `pnpm exec concurrently`** (server :8004 + `queue:listen --tries=1`), as the CDP's does:
  `pnpm exec` from apps/pos resolves the repo root's `concurrently` (root package.json), which bin/dev already needs,
  so no package.json is needed here. No scheduler yet: nothing is scheduled.
- **`laravel/pao` kept, `laravel/pail` dropped** from require-dev: pao is the agent-readable test output the CDP and
  the skeleton both use; pail is a log tail the POS's dev script doesn't run.
- **`DB_CONNECTION` default `pgsql`** in `config/database.php` (the POS runs only on Postgres); the skeleton's other
  connections kept, as the CDP keeps them.
- **`schemas:prepare` has no "move out of public" path**: the POS was never migrated into public, so anything there
  stops the prepare with an error instead of being moved.
- **Rate limits by IP for now** (`terminal:<ip>`, `admin:<ip>`): no device or staff identity until B3, which should key
  them by device and staff member.
- **Local disk not served** (`config/filesystems.php` `'serve' => false`): the routes are the APIs only.
- **Removed from the skeleton**: `routes/web.php`, the welcome view, `resources/js`, `resources/css`, `vite.config.js`,
  `package.json`, `.npmrc`, the Boost `AGENTS.md`/`CLAUDE.md`, the example tests, `app/Http/Controllers/Controller.php`
  (unused), and the front-end lines of `.gitignore`. `routes/console.php` is an empty header.
- **AuthenticationException is not mapped yet**: nothing throws it. B3 adds `401 unauthenticated` (and its 403) to
  `Problems::render` and to `DocumentProblems`.

## Versions resolved

laravel/framework 13.46.0, dedoc/scramble 0.13.55, pestphp/pest 4.7.8, pest-plugin-laravel 4.1.0, phpunit 12.5.33
(skeleton laravel/laravel v13.11.0).

## Left over

- **The CDP's docs test will fail when its Scramble moves past 0.13.49**: its `config/scramble.php` doesn't set
  `proxyUrl`, and newer Scramble fills in `proxy.scalar.com` (its test asserts it's absent). Same fix: `'proxyUrl' =>
  null`. Not touched here (outside the slice).
- Staging compose (`infra/docker/docker-compose.yml`: a `pos-db-init`, the passwords in `infra/docker/.env`) is out of
  scope, as the map says.
- This worktree's test database `genie_pos_testing_pos` is on the shared Postgres: `bin/test-databases drop` when the
  worktree goes.
- `apps/pos/.env` (ignored) was made from `.env.example` with a key, so the tests find the server (DB_HOST/DB_PORT come
  from it). Nothing was migrated against `genie_pos`.
