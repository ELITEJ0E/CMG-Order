# Slice B3b: outlets, devices, staff and PINs

*The map for B3b's worker. The plan is [plan.md](./plan.md) (Sync, "Who owns what", C1, C2). Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos`. Read `notes-B1.md`, `notes-B2.md` and `notes-B3a.md` first (B3a gives `CurrentTenant`, `BelongsToTenant`, and the admin API's sign-in). Keep notes in `notes-B3b.md`.*

## Goal

The records every later slice hangs off: a Tenant's outlets and counters, the devices paired to them, and the staff who sign in on those devices with a PIN. The Android app (T3) pairs a tablet, pulls the outlet's staff, and checks PINs offline. Prototype screens: a01–a08 (lock and sign-in), g05 (change PIN), g09 and g15 (clock and staff chip), g16–g18 (manager approval); inventory §1, §3 (`approve`, `pin`, `clock`) and §4.1, §4.11.

## Model (schema `pos`; every Tenant-owned table has `tenant_id bigint` and the `BelongsToTenant` scope; IDs are UUIDv7 strings)

- **`outlets`:** `id` (this is the `outlet_id` sent to the CDP and the pipeline), `tenant_id`, `code` (unique per Tenant), `name`, `timezone` (default `Asia/Kuala_Lumpur`), `active`, timestamps. The charge settings come in B4.
- **`counters`:** `id`, `outlet_id`, `name` ("Counter 1"), `number` (a small integer unique per outlet; B5 makes order numbers per counter from it), `active`.
- **`device_pairings`:** `id`, `tenant_id`, `outlet_id`, `counter_id`, `code_hash`, `expires_at` (10 minutes), `used_at`, `created_at`. The code is 8 characters from an unambiguous alphabet, shown once.
- **`devices`:** `id`, `tenant_id`, `outlet_id`, `counter_id`, `name`, `token_hash` (SHA-256 of a 40-byte random token; the token is shown once), `paired_at`, `last_seen_at`, `revoked_at`, `app_version`, `platform`.
- **`staff`:** `id`, `tenant_id`, `code` ("HH-0142", unique per Tenant), `name`, `short_name`, `role`, `pin_hash`, `pin_changed_at`, `active`, timestamps.
  - `role` is an enum: `cashier`, `kitchen_crew`, `assistant_manager`, `outlet_manager`, as in the prototype's staff.
  - `pin_hash` is **bcrypt, cost 10**, so the Android app can verify a PIN offline with a standard Dart bcrypt.
- **`staff_outlets`:** which outlets a staff member works at.

## Rules (plain PHP in `App\Domain\Staff`, with fixtures)

- **`Permission`:** an enum of what needs a manager or a role. Take it from the prototype's `needApproval` calls (inventory §4.11 lists every action and its reasons): void a sent line, refund, void an unpaid order, open the drawer with no sale, cash pickup, a drawer variance, the service-recovery discount, the staff meal, editing the floor plan, opening an overdue business day, issuing a tax invoice, changing an order once a part is paid. Add a permission only if the prototype gates it.
- **`Role::can(Permission)`:** the matrix. The managers (`assistant_manager`, `outlet_manager`) can do everything gated. Cashiers and kitchen crew need a manager's approval. Record any finer split the prototype implies.
- **`Pin`:** exactly 6 digits. It refuses a PIN with all digits the same (`000000`, used as the wrong-PIN demo) or straight runs (`123456`, `654321`), with typed errors and stable codes.
- **Fixtures:** `resources/contracts/rules/permissions.json` (every role × permission) and `pins.json`, run by the same kind of test as B2's, and listed in the rules README. The Android app copies these rules.

## API

**Admin** (`/api/admin/v1`, B3a's sign-in and the current Tenant):
- `outlets`: list, create, show, update, deactivate.
- `outlets/{outlet}/counters`: list, create, update, deactivate.
- `outlets/{outlet}/device-pairings`: `POST` with a `counter_id` → `201 { code, expires_at }`.
- `outlets/{outlet}/devices`: list. `DELETE devices/{device}` revokes the device; its token stops working at once.
- `staff`: list, create (with `outlet_ids` and an initial PIN), show, update, deactivate. `PUT staff/{staff}/pin` sets a PIN.
- Validation answers 422 problem+json. Every POST takes `Idempotency-Key` (C7). Mirror the CDP's `RequireIdempotencyKey` (`apps/cdp/app`; find it from `bootstrap/app.php`), and keep it app-side unless it is small and clearly shared, in which case it goes to `genie-auth`. Record the call.

**Terminal** (`/api/terminal/v1`):
- `POST devices/pair` (no token): `{ code, name, platform, app_version }` → `201 { device_token, device: { id, name }, outlet: { id, name, timezone }, counter: { id, name, number }, tenant_id }`.
  - The code is single use, and expired or used codes answer 422 `pairing_code_invalid`.
  - The route is throttled hard (it is the one unauthenticated write).
- Every other terminal route goes through `AuthenticateDevice`:
  - a bearer device token → the device, its outlet, its counter and its Tenant made current;
  - `last_seen_at` is touched at most once a minute;
  - a revoked or unknown token → 401 `invalid_device_token`;
  - a Tenant that lost `pos` → 403 `pos_not_entitled`, through B3a's directory.
- `GET device`: who this device is (the same shape as the pairing answer, without the token).
- `GET staff`: the outlet's active staff, `{ id, code, name, short_name, role, permissions[], pin_hash, pin_changed_at }`, with an `ETag` and `If-None-Match` → 304. This is what the app keeps offline. B4 may fold it into the catalogue; keep its shape stable.
- `PUT staff/{staff}/pin`: `{ current_pin, new_pin }`, staff changing their own PIN (g05). A wrong `current_pin` → 422 `pin_incorrect`. The server counts wrong tries per staff member and locks PIN changes for 5 minutes after 5.
- `GET time` (B1) needs no device. Record the call.

## Security notes, to record in ADR-050's draft in the notes

A 6-digit PIN can't be a strong secret once its hash sits on a tablet. Bcrypt at cost 10 costs an attacker about a day per staff member offline. The **device token is the real credential**: the device is revocable, its storage is encrypted (Android Keystore, T3), and the server trusts a device's account of which staff member did what. A PIN is for attributing actions and locking the screen. Record this and the three-tries lock-out on the device (the prototype's) in `notes-B3b.md` for ADR-050.

## Dev support

- **`php artisan pos:demo`:** idempotent. It creates for Tenant 3 (Hungry House):
  - outlet "Mid Valley Megamall";
  - "Counter 1";
  - the prototype's 6 staff, with their codes, names, roles and documented dev PINs (pick ones that pass `Pin`, and list them in `apps/pos/README.md`).
  
  It refuses to run outside `local` and `testing`. Don't run it against the dev database (shared); tests call it.
- **`php artisan pos:pairing-code {outlet code} {counter number}`:** prints a code. The same rule applies.

## Tests

Feature tests for every endpoint and failure above, the tenancy scope (Tenant A never sees Tenant B's outlets, staff or devices, through both APIs), revocation, pairing expiry and reuse, the ETag, `pos:demo` run twice, and the fixtures. Re-export both `openapi.json` files.

## Checks before handing back

- `composer test` in `apps/pos` passes. `vendor/bin/pint --test` is clean.
- `git status` lists only `apps/pos/**` and `docs/plans/pos/notes-B3b.md`, unless a shared middleware went to `genie-auth` (recorded).

## Out of scope

Clocking in and out, and the approvals audit trail: both are commands in B5. Reason lists and outlet charge settings (B4). Any UI.
