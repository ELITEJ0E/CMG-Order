# POS backend

The backend of Genie's POS: a Laravel 13 app that is an **API only**, with no Vite or front end, and one page: the
e-receipt and the buyer's copy of a tax invoice. Its client is the Android app in
[`apps/pos-terminal`](../pos-terminal/README.md) (Flutter). The API is the contract: its OpenAPI documents are exported
to `resources/contracts/` and the app generates its client from them. Why it is built this way:
[ADR-051](../../docs/adr/051-the-pos-is-built-in-genie-suite.md); the plan: [docs/plans/pos/plan.md](../../docs/plans/pos/plan.md).

## The APIs

| API | Path | For | OpenAPI document | Docs page (local only) |
|---|---|---|---|---|
| Terminal | `/api/terminal/v1` | POS devices | `resources/contracts/terminal/openapi.json` | http://localhost:8004/docs/api |
| Admin | `/api/admin/v1` | the POS's back office | `resources/contracts/admin/openapi.json` | http://localhost:8004/docs/api/admin |

- Each is versioned by its path, and has a middleware group of its own (`terminal`, `admin`) in `bootstrap/app.php`,
  which rate-limits (`config/pos.php`): the terminal API by device once signed in, else by address; the admin API by
  Tenant.
- **Terminal sign-in:** a device pairs once with a one-time code from the Back Office (`POST /devices/pair`, throttled
  to 5 tries a minute per address) and gets a **device token**, which it sends as `Authorization: Bearer <token>` on
  every other route (`device` group, `App\Http\Terminal\AuthenticateDevice`). A revoked or unknown token is 401
  `invalid_device_token`; a Tenant without the POS is 403 `pos_not_entitled`. `GET /time` needs no device.
- **Admin sign-in:** the Back Office's service token and `Genie-Tenant-Id` (B3a, `App\Tenancy\SetAdminTenant`).
- Every POST of the admin API, and the pairing, takes an `Idempotency-Key` (a retry replays the first answer, marked
  `Idempotent-Replayed: true`; `App\Http\Api\RequireIdempotencyKey`). Sending commands does not: each command's
  `command_id` is its key.
- **Sync** ([ADR-050](../../docs/adr/050-pos-devices-sync-by-commands-and-an-outlet-change-feed.md)): a device sends
  its changes as commands (`resources/contracts/sync/`: the envelope, a JSON Schema per command type, the order document
  and the shared cases), which the server applies with the same reducer as the device
  (`App\Domain\Order\OrderReducer`, `App\Sync\CommandProcessor`), and reads its outlet's changes from a feed
  (`App\Sync\ChangeFeed`). A counter has one active device at most.
- **Receipts** (B6): `App\Domain\Receipt\ReceiptDocument` is a receipt as data (`resources/contracts/receipts/`),
  laid out by the receipt email (`App\Receipts\ReceiptMail`, queued by `ReceiptRequested`; the address is kept,
  encrypted, only until it is sent) and the e-receipt page `GET /r/{token}` (`App\Http\Receipts\ShowReceipt`: no
  sign-in, `noindex`, throttled per address; the token is made by the device with `OrderCompleted`). Both are Blade
  views with inline CSS in `resources/views/receipts/`. Mail goes to the log mailer in dev, the array mailer in tests.
- Every response carries `Genie-Request-Id`: the request's own when it sends a UUID, else a new UUIDv7. Logs carry it
  too.
- Every error under `/api` is `application/problem+json` (RFC 9457) with a stable `code` and the `request_id`:
  `not_found`, `method_not_allowed`, `validation_failed` (with `errors` by field), `too_many_requests`, `server_error`,
  and whatever an endpoint throws as an `App\Http\Api\ApiProblem` (`app/Http/Api/Problems.php`).
- `GET /api/terminal/v1/time` gives the server's time, so a device can check its clock.

| Terminal (`/api/terminal/v1`) | |
|---|---|
| `POST /devices/pair` | a pairing code for the device token, and where the device is (outlet, counter, Tenant) |
| `GET /device` | where this device is, and `receipt_base_url` for its receipts' QR |
| `GET /catalog` | the outlet's whole catalogue: menu, modifier groups, availability, discounts, reasons, floor plan, settings and staff; `version` is its content hash and the `ETag`, `If-None-Match` → 304 |
| `GET /staff` | the outlet's active staff with their role, permissions and PIN hash, for signing in offline; `ETag`, `If-None-Match` → 304 |
| `PUT /staff/{staff}/pin` | a staff member changes their PIN with their current one; 5 wrong tries lock it for 5 minutes |
| `POST /sync/commands` | up to 100 commands in sequence order, each answered `accepted`, `rejected` (with a code), `duplicate`, `sequence_conflict` or `sequence_gap`; what disagrees with the server's catalogue is applied and flagged |
| `GET /sync/changes` | the outlet's change feed after `cursor`, a page at a time; without one, a snapshot of its open and held orders; with the catalogue's version |

| Admin (`/api/admin/v1`) | |
|---|---|
| `GET /tenant` | the signed-in Tenant |
| `/outlets`, `/outlets/{outlet}` | list, create, show, update (`active` too), `DELETE` deactivates and revokes its devices |
| `/outlets/{outlet}/counters`, `…/counters/{counter}` | list, create, update, `DELETE` deactivates and revokes its devices |
| `POST /outlets/{outlet}/device-pairings` | a one-time pairing code for a counter, good for 10 minutes; refused while the counter has an active device |
| `GET /outlets/{outlet}/devices`, `DELETE /devices/{device}` | an outlet's devices; revoking one stops its token at once |
| `/staff`, `/staff/{staff}` | list, create (with `outlet_ids` and a first PIN), show, update, `DELETE` deactivates |
| `PUT /staff/{staff}/pin` | sets a PIN, with no current one, and ends a lock |
| `/categories`, `/items`, `/modifier-groups`, `/discounts` (and each `/{id}`) | the Tenant's menu: list, create, show, update (`active` too), `DELETE` deactivates; an item's `modifier_groups` carry its own defaults |
| `/modifier-groups/{modifierGroup}/options`, `…/options/{option}` | a group's options: list, create, update, `DELETE` deactivates |
| `/reasons`, `/reasons/{reason}` | the reason lists by kind (`?kind=`): list, create, update, `DELETE` deactivates |
| `/outlets/{outlet}/areas`, `/outlets/{outlet}/tables` (and each `/{id}`) | an outlet's floor plan: areas, and tables on the 1600 × 1100 board's 24 px grid |
| `GET /outlets/{outlet}/availability`, `PATCH …/availability/{item}` | which items the outlet sells now, per channel (`pos`, `kiosk`, `mini_program`, `mobile_app`) |
| `GET`, `PATCH /outlets/{outlet}/settings` | service charge, SST, cash rounding, receipt lines, customer screen theme, order number prefix |
| `POST /catalog/import` | a whole catalogue document (`resources/contracts/catalog-import.schema.json`), checked whole, upserted by code, never deleting; answers created, updated, unchanged and missing per section |

A PIN is 6 digits, not all the same and not a straight run (`resources/contracts/rules/pins.json`); it is kept as a
bcrypt hash (`$2b$`, cost 10), which devices check offline.
- `/up` is Laravel's health check.

After changing an API, export its document again, or the contract test fails. Scramble reads the tables to type the
models, so export against a migrated database: the dev one, or this checkout's test database once a test has run
(`vendor/bin/pest tests/Feature/SchemaTest.php` migrates it):

```sh
php artisan scramble:export              # the terminal API
php artisan scramble:export --api=admin  # the admin API

# against the test database, in a worktree (its database is genie_pos_testing_<folder>; bin/test-databases list)
APP_ENV=testing DB_DATABASE=genie_pos_testing_pos DB_USERNAME=postgres DB_PASSWORD=postgres php artisan scramble:export
```

## Setting it up

`bin/setup` does it all: the database `genie_pos` (schema `pos`, no `public`) on the dev Postgres, its logins
(`pos_owner` migrates, `pos_app` reads and writes rows; `infra/postgres/`), `composer install`, `.env` and the
migrations. By hand, from this folder:

```sh
composer install
cp .env.example .env && php artisan key:generate
DB_USERNAME=pos_owner DB_PASSWORD=dev-pos-owner composer run migrate   # schemas:prepare, then migrate
```

Start it with `bin/dev pos` from the repo root (or `composer run dev` here): the server on :8004, a queue worker, and
Reverb on :8085 (the WebSocket server that nudges an outlet's devices when its change feed or table leases move;
`.env.example` sets `BROADCAST_CONNECTION=reverb` and its dev keys). Devices subscribe to the private channel
`outlet.{outletId}`, signed by `POST /api/terminal/v1/broadcasting/auth`, and still poll: a nudge only says read again.
`bin/dev` alone does not start it. The schedule (`routes/console.php`) prunes kept idempotent answers, old pairing
codes and change feed entries older than 14 days, daily.

### Demo data and pairing a device

`php artisan pos:demo` gives Hungry House (Tenant 3) the prototype's outlet **Mid Valley Megamall** (`MVM`), its
**Counter 1**, its six staff at that outlet, and its catalogue (`database/seeders/catalogs/hungry-house.json`, through
the same import as `POST /catalog/import`: 11 categories, 65 items, 23 modifier groups, 5 discounts, the reason lists,
Main Hall, Outdoor and Private Room with 18 tables, 10 % service charge and 6 % SST). `--banquet` adds the Banquet
Hall preset (`banquet-hall.json`, tables B1 to B32). Run it again to put them back (names, roles, outlets, dev PINs,
every catalogue record the file lists); it leaves what it did not make. It runs only in `local` and `testing`. The dev
PINs (the staff number twice):

| Code | Name | Role | Dev PIN |
|---|---|---|---|
| HH-0142 | Aisyah Rahman | Cashier | 142142 |
| HH-0155 | Ken Tan | Kitchen crew | 155155 |
| HH-0161 | Priya Selvam | Cashier | 161161 |
| HH-0098 | Faizal Rahman | Outlet manager | 098098 |
| HH-0103 | Mei Ling Wong | Assistant manager | 103103 |
| HH-0120 | Hafiz Abdullah | Cashier | 120120 |

In `local`, type **`QWERASDF`** on a device to pair it to Counter 1 without asking the Back Office for a code
(`App\Devices\DevBypass`). It works every time: it ends the counter's earlier device, so a wiped emulator or a reinstalled
app pairs again, and from there it is the real pairing (the Tenant's entitlement, the device token). Run `pos:demo`
first, as it pairs to the demo counter. It means nothing in any other environment, `testing` included. Staff keep their
own PINs from the table above.

`php artisan pos:pairing-code MVM 1` prints a real one-time code for Counter 1 (`--tenant=` for another Tenant), as the
Back Office would; a device trades it at `POST /api/terminal/v1/devices/pair` within 10 minutes.

## Tests

```sh
composer test
```

Pest, in parallel, on the test database `genie_pos_testing` as `postgres`; a linked worktree gets its own copy
(`packages/testing`, `bin/test-databases`). The suites:

- `tests/Feature`: the endpoints (`Admin/`, `Terminal/`, each with its failures and the Tenant scope), the problem
  documents, the request ID, the docs pages, the exported documents against the code, the commands (`Console/`), and
  the schema;
- `tests/Arch`: no `dd`, `dump` or `ray`, no `env()` outside `config/`, and `App\Domain` free of Laravel, since the
  domain rules are plain PHP;
- `tests/Unit`: plain-PHP tests of the domain rules, run against the fixtures in `resources/contracts/rules/`, and of
  the order reducer, against the cases in `resources/contracts/sync/cases/` (with their commands and orders checked
  against the sync JSON Schemas).

`vendor/bin/pint` formats the code.

## Staging

The backend runs on the staging host beside the CDP: `pos` on :8086 (Octane on FrankenPHP) and a worker for the
queue and the scheduler; no Reverb, as no device listens for its nudges yet (they poll). The image is `apps/pos/Dockerfile`; the steps by hand, in the Keycloak console
and on the host, are in `infra/staging/README.md` ("Once: the POS deploy"). `docker/smoke.sh` builds the image and runs
it against a throwaway Postgres on its own Docker network (everything named `d1-smoke-*`, removed at the end): run it
after any change to the Dockerfile, the entrypoints or the Octane config.
