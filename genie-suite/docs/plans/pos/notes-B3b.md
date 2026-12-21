# B3b notes: outlets, devices, staff and PINs

*Worker's notes for slice B3b ([slice-B3b.md](./slice-B3b.md)). What a later slice (B4, B5, T3) needs: class names,
API shapes, decisions (each with why), the dev PINs, and the security notes for ADR-050.*

## Progress

- [x] Domain: Role, Permission, Pin, PinHash + fixtures
- [x] Migrations, models
- [x] Idempotency middleware
- [x] Admin API
- [x] Terminal API, AuthenticateDevice
- [x] Commands pos:demo, pos:pairing-code
- [x] Docs, exports, README
- [x] Tests, pint

## Classes (all under `apps/pos/app`)

**Domain (`App\Domain\Staff`, plain PHP):**
- `Permission` (enum, 16 cases; see "Permissions").
- `Role`: `Cashier`, `KitchenCrew`, `AssistantManager`, `OutletManager` (values `cashier`, `kitchen_crew`,
  `assistant_manager`, `outlet_manager`). `can(Permission): bool`, `isManager(): bool`,
  `permissions(): list<Permission>`, `label(): string`.
- `Pin::fromString(string): Pin` (throws `InvalidPin`, a `RuleViolation` whose `->error` is a `PinError`),
  `Pin->digits`, `Pin->hash(): string`.
- `PinError` (enum of codes): `pin_not_six_digits`, `pin_all_same_digit`, `pin_sequential`; `message()`.
- `PinHash::make(Pin): string` (`$2b$10$…`), `PinHash::check(string $pin, string $hash): bool`; `COST = 10`,
  `PREFIX = '$2b$'`.

**Devices (`App\Devices`):**
- `DeviceToken::generate()` (`posd_` + base64url of 40 random bytes, 59 characters), `DeviceToken::hash()` (SHA-256
  hex).
- `PairingCode`: `ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ'` (no 0/O, 1/I/L), `LENGTH = 8`,
  `LIFETIME_MINUTES = 10`, `generate()`, `normalize(string): ?string` (upper-cases, drops spaces and hyphens; null
  unless 8 of the alphabet), `hash()`.
- `Pairing` (service): `issue(Counter): IssuedPairingCode {code, expiresAt}`;
  `pair(string $code, string $requestHash, array $about): PairedDevice {device, token, replayed}`.
- `CurrentDevice` (scoped, like `CurrentTenant`): `set(Device)`, `has()`, `get(): Device`.

**Staff (`App\Staff`):** `PinChange::change(Staff, string $currentPin, Pin $newPin): Staff`; `MAX_FAILURES = 5`,
`LOCK_MINUTES = 5`.

**Models (`App\Models`, all `BelongsToTenant`, UUIDv7 but `IdempotencyKey`):** `Outlet` (`counters()`, `devices()`,
`staff()`, `deactivate()` revokes its devices, `activate()`), `Counter` (`outlet()`, `devices()`, `deactivate()`
revokes its devices, `activate()`, `MAX_NUMBER = 999`), `Device` (`outlet()`, `counter()`, `isRevoked()`, `revoke()`;
no Laravel timestamps), `DevicePairing` (pruned 7 days after expiry), `Staff` (table `staff`; `role` cast to `Role`;
`outlets()`; `assignOutlets(list<string>)`; `setPin(Pin)` sets the hash and `pin_changed_at` and clears the lock),
`IdempotencyKey` (pruned after 72 hours).

**HTTP:**
- `App\Http\Terminal\AuthenticateDevice`, in the middleware group `device` (= `AuthenticateDevice`,
  `RequireIdempotencyKey`), which B4/B5's terminal routes use.
- `App\Http\Api\RequireIdempotencyKey` (in `admin` and `device`; acts on POST only), `App\Http\Api\Timestamp`
  (`format()`, `nullable()`: UTC, milliseconds, `Z`), `App\Http\Api\PinInput::from(string $field, mixed $value): Pin`
  (422 with the PIN rule's code and `errors[$field]`).
- `App\Http\Admin\*Controller`, `*Resource`; `App\Http\Terminal\*Controller`, `DeviceIdentityResource`,
  `PairedDeviceResource`, `TerminalStaffResource`, `TerminalStaffCollection` (the ETag).
- Docs: `App\Http\Api\Docs\DocumentTerminalApi` (the device token's security scheme, and its 401/403, on routes that
  run `AuthenticateDevice`), `RouteMiddleware::runs(Route, class)`, `ProblemResponse::addTo()` (adds or merges a
  problem response's codes at a status). `DocumentProblems` documents `Idempotency-Key` and its 400/409 on every POST
  that runs `RequireIdempotencyKey`.
- Problems (`App\Http\Api\Problems`): a `RuleViolation` that escapes → 422 with its `errorCode()`; a
  `UniqueConstraintViolationException` (a race past validation) → 409 `conflict`.

## API shapes

Timestamps are RFC 3339 UTC with milliseconds (`2026-12-10T06:29:52.000Z`), as `GET /time`; columns hold seconds.
Lists are `{ "data": [...] }`, not paginated (an outlet has a handful of counters, devices and staff).

**Terminal** (`/api/terminal/v1`):
- `POST devices/pair`, no token, `Idempotency-Key` required: `{ code, name, platform, app_version }` →
  `201 { device_token, device: { id, name }, outlet: { id, name, timezone }, counter: { id, name, number }, tenant_id }`.
  422 `pairing_code_invalid` (unknown, expired, used, or its counter or outlet deactivated since); 422
  `counter_has_device` while the counter has an active device (added in B5, ADR-050: a counter numbers its orders); 403
  `pos_not_entitled`; 429 after 5 tries a minute per address.
- `GET device` → the same without `device_token`.
- `GET staff` → `{ data: [{ id, code, name, short_name, role, permissions: [Permission], pin_hash, pin_changed_at }] }`,
  the device's outlet's active staff, ordered by name then ID. A strong `ETag` (SHA-256 of the body),
  `Cache-Control: no-cache, private`; `If-None-Match` → 304 with no body.
- `PUT staff/{staff}/pin` `{ current_pin, new_pin }` → 200, the staff member as in `GET staff` (so the device gets the
  new hash). 404 unless the staff member is active and works at the device's outlet. 422 `pin_incorrect` with
  `tries_left` and `errors.current_pin`; 422 `pin_*` with `errors.new_pin`; 429 `pin_change_locked` with
  `Retry-After` (seconds left).
- Every route but `time` and `devices/pair`: `Authorization: Bearer <device token>`; 401 `invalid_device_token` (with
  `WWW-Authenticate: Bearer`), 403 `pos_not_entitled`.

**Admin** (`/api/admin/v1`, B3a's service token and `Genie-Tenant-Id`; `Idempotency-Key` on every POST):
- Outlet `{ id, code, name, timezone, active, created_at, updated_at }`. `GET/POST outlets` (list by code),
  `GET/PATCH/DELETE outlets/{outlet}`. `code` matches `^[A-Z0-9][A-Z0-9-]*$`, at most 20, unique per Tenant;
  `timezone` an IANA zone, default `Asia/Kuala_Lumpur`.
- Counter `{ id, outlet_id, name, number, active, created_at, updated_at }`. `GET/POST outlets/{outlet}/counters`,
  `PATCH/DELETE outlets/{outlet}/counters/{counter}` (scoped: another outlet's counter is 404). `number` 1–999,
  unique per outlet, default the highest + 1.
- `POST outlets/{outlet}/device-pairings` `{ counter_id }` → `201 { code, expires_at }`; 422 `outlet_inactive`;
  `counter_id` must be an active counter of that outlet (else 422 `validation_failed`).
- Device `{ id, outlet_id, counter_id, name, platform, app_version, paired_at, last_seen_at, revoked_at }`.
  `GET outlets/{outlet}/devices` (latest paired first, revoked ones too), `DELETE devices/{device}` → 200, the device.
- Staff `{ id, code, name, short_name, role, outlet_ids, active, pin_changed_at, pin_locked_until, created_at,
  updated_at }`: never the PIN or its hash; `outlet_ids` sorted; `pin_locked_until` only while locked.
  `GET/POST staff` (list by code; POST takes `outlet_ids`, at least one of the Tenant's, and `pin`),
  `GET/PATCH/DELETE staff/{staff}`, `PUT staff/{staff}/pin { pin }`. `code` as an outlet's, unique per Tenant.
- `PATCH` of an outlet, a counter or a staff member takes `active` too; `DELETE` deactivates and answers 200 with the
  record. Nothing is deleted.

## Dev PINs (`pos:demo`: Tenant 3, outlet MVM "Mid Valley Megamall", Counter 1)

Each is the staff number twice, which passes `Pin`. Also in `apps/pos/README.md`.

| Code | Name | Short name | Role | Dev PIN |
|---|---|---|---|---|
| HH-0142 | Aisyah Rahman | Aisyah R. | cashier | 142142 |
| HH-0155 | Ken Tan | Ken T. | kitchen_crew | 155155 |
| HH-0161 | Priya Selvam | Priya S. | cashier | 161161 |
| HH-0098 | Faizal Rahman | Faizal R. | outlet_manager | 098098 |
| HH-0103 | Mei Ling Wong | Mei L. | assistant_manager | 103103 |
| HH-0120 | Hafiz Abdullah | Hafiz A. | cashier | 120120 |

Codes, names and roles are the prototype's `STAFF`; short names follow its staff chip ("Aisyah R."). `pos:pairing-code
MVM 1` prints a pairing code.

## Permissions

Every `needApproval` gate in the prototype's script; each case's docblock names its screen:
`void_sent_line`, `void_unpaid_order`, `refund` (a part refund too), `change_part_paid_order`, `open_drawer` (no sale),
`cash_pickup`, `add_float`, `close_drawer`, `apply_manager_discount` (the service-recovery discount), `staff_meal`,
`issue_tax_invoice`, `start_training_mode`, `open_counter_settings`, `edit_floor_plan`, `open_business_day` (an
overdue one), `close_business_day`.

`Role::can()`: both manager roles can do all of them; cashier and kitchen crew none (they need a manager's approval).
The prototype implies no finer split: every gate asks for "a manager", and its approvers are both manager roles. The
fixture `permissions.json` lists all 64 role × permission cases.

## Decisions (each with why)

- **Permissions from every gate**, not only the map's list: `add_float`, `close_business_day`, `start_training_mode`
  and `open_counter_settings` are gated in the prototype too (the map's rule: add one only if the prototype gates it).
- **`close_drawer`, not "a drawer variance":** the prototype's close-drawer step asks a manager's PIN for every close; a
  variance only adds a reason.
- **PIN hashes are `$2b$`, cost 10**, not PHP's `$2y$`: the same algorithm, the prefix Dart's and Java's bcrypt
  accept. `password_verify` checks `$2b$`; Laravel's `Hash` refuses it ("unknown" algorithm), so PINs go through
  `PinHash`, never `Hash`.
- **`Pin` rules:** exactly 6 ASCII digits (full-width digits and a trailing newline are refused). "All the same" and
  "a straight run" mean a uniform step of 0 or ±1 between digits, so `012345` and `987654` are runs and `890123`
  (wrapping) is allowed. `pins.json` has the codes, and hash cases T3 checks with its own bcrypt.
- **`counters` and `staff_outlets` carry `tenant_id`** (the map listed it only on some tables), with composite foreign
  keys `(tenant_id, outlet_id) → outlets(tenant_id, id)` and likewise for staff, so the database refuses a row joining
  two Tenants' records. `Staff::assignOutlets()` writes the pivot's `tenant_id` (a `withPivotValue` relation breaks
  eager loading).
- **Pairing replay:** `device_pairings` also has `device_id` and `request_hash` (SHA-256 of the `Idempotency-Key` and
  the body). A retry with the same key and body within the code's 10 minutes gets the same device and a **new** token
  (the first stops working), marked `Idempotent-Replayed: true`: the server never keeps a token to replay it. Another
  key or body, an expired code, or a revoked device is 422 `pairing_code_invalid`. So the pairing takes an
  `Idempotency-Key` but not the `idempotency_keys` table (there is no Tenant until the code is found).
- **`RequireIdempotencyKey` stays app-side**, a copy of the CDP's: it hangs on the app's `CurrentTenant`, `ApiProblem`
  and `IdempotencyKey` model, so it is not small and clearly shared. Nothing went to `genie-auth`.
  `RequireIdempotencyKey::keyFrom()` is public, for the pairing.
- **PIN lock in staff columns** (`pin_failures`, `pin_locked_until`): a wrong current PIN is 422 `pin_incorrect` with
  `tries_left`; the 5th wrong one locks changes for 5 minutes and answers 429 `pin_change_locked` at once; a right PIN,
  or the Back Office setting one, resets the count and ends the lock. Counted per staff member across devices, in a
  row-locked transaction, so two devices can't both use the last try.
- **A weak new PIN is checked before the current one**, so it costs no try.
- **The terminal's PIN change takes no `Idempotency-Key`** (a PUT; the key middleware acts on POST). Its effect is
  idempotent: if the answer is lost, T3 re-fetches `GET staff` and checks the new PIN against the fresh hash.
- **Deactivating an outlet or a counter revokes its devices**, in one transaction: a closed counter's device must stop
  at once; reactivating does not bring them back (pair again).
- **`PATCH` takes `active` (true or false); `DELETE` deactivates** and answers 200 with the record, for outlets,
  counters and staff. A device's `DELETE` revokes; revoking twice is fine.
- **Codes are upper case** (`^[A-Z0-9][A-Z0-9-]*$`, at most 20): clients upper-case before sending; the API refuses
  rather than rewrites.
- **Rate limits:** the pairing 5 a minute per address (`POS_PAIRING_ATTEMPTS_PER_MINUTE`), on top of the terminal
  limit; the terminal limit is per device once signed in (an outlet's tablets behind one NAT don't share it), else per
  address. `AuthenticateDevice` and `SetAdminTenant` run before the throttle so it can key on them; idempotency runs
  after route-model binding.
- **`last_seen_at`** is written only when a minute old or more (`AuthenticateDevice::SEEN_EVERY_SECONDS`).
- **`GET staff`** is ordered by name then ID, so its ETag is stable; `Cache-Control: no-cache, private` so no proxy
  serves one device's hashes to another.
- **`pos:pairing-code` has `--tenant=3`**, so another Tenant's counter can be paired in development.
- **`GET time` is unchanged**: no device needed (a device checks its clock before pairing).
- **Pruning:** `routes/console.php` schedules `model:prune` daily for `IdempotencyKey` (72 hours) and `DevicePairing`
  (7 days after expiry).
- **Tests reset scoped instances per request** (`tests/TestCase::call`), as separate processes would, so a test's
  second request doesn't inherit the first's Tenant or device. `tests/Pest.php` has `admin()`, `terminal()`, `pair()`,
  `outlet()`, `counter()`, `staffMember()`, `pairedDevice()` and `assertProblem()` (moved there from `ProblemsTest`).
- **Scramble reads the tables** to type the models, so the export needs a migrated database: in a worktree, after a
  test run, `APP_ENV=testing DB_DATABASE=genie_pos_testing_pos DB_USERNAME=postgres DB_PASSWORD=postgres php artisan
  scramble:export` (README).

## Security notes for ADR-050's draft

- **The device token is the real credential.** 40 random bytes, shown once (at pairing), kept by the server only as
  SHA-256, revocable at once (`DELETE devices/{device}`, or deactivating its counter or outlet), and kept on the tablet
  in encrypted storage (Android Keystore, T3). The server trusts a signed-in device's account of which staff member did
  what.
- **A PIN is for attributing actions and locking the screen, not a strong secret.** A 6-digit PIN has 10⁶ values (a
  few fewer after the weak-PIN rules). Its bcrypt hash (cost 10, roughly 50–100 ms a guess on one core) sits on every
  tablet of the outlet, so whoever has a tablet's storage can find a PIN offline in about a day per staff member. That
  is accepted because the hashes are only reachable with a paired device's token or its decrypted storage, already the
  stronger credential.
- **Lock-out on the device (the prototype's):** three wrong PINs lock the keypad until another person is picked. T3
  enforces it offline; the server never sees sign-in attempts.
- **Lock-out on the server:** five wrong current PINs on a PIN change lock changes for 5 minutes, per staff member,
  across devices; the Back Office's `PUT staff/{staff}/pin` ends it. Forgotten PINs are reset in the Back Office (the
  prototype's change-PIN screen says so).
- **Pairing codes:** 8 characters from 31 (about 2⁴⁰), single use, 10 minutes, SHA-256 at rest, the route throttled to
  5 tries a minute per address. Wrong, expired and used codes answer alike (`pairing_code_invalid`), so the answer says
  nothing about which codes exist.
- **What is never shown:** a PIN by either API, a PIN hash by the admin API, a device token after pairing, a pairing
  code after issuing it.

## Left over / for later slices

- B4 may fold `GET staff` into the catalogue; keep its item shape as above.
- B5 records approvals and clock-ins; it will use `Role::can()` and `CurrentDevice`.
- A unique-code race past validation answers 409 `conflict`; the OpenAPI documents list 409 for POSTs (with the
  idempotency codes) but not for PATCH.
- No scheduler runs in development; pruning is only scheduled.
