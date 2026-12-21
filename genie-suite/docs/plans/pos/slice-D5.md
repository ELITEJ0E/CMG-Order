# Slice D5: the version gate

Map for D5 ("Deployment" in plan.md; D6's "Room for D5" in slice-D6.md). Not built. Size: about 2 hours; split D5a, D5b.

## Goal and out of scope

The app says which build it is on every call; the backend remembers the last build each device ran, shows it in the
admin API, and tells a build below the minimum to update, on every call except the ones that carry its sales.
The cashier sees that an update is needed and keeps selling.

Out of scope: forcing or performing the update (D3/D4 install by hand), a per-Tenant or per-device minimum, a
maximum version, a changed `/api/terminal/v1` path (ADR-051: additive changes, then remove), refusing pairing,
anything in the Back Office UI (the admin API only lists the version).

## The rule

- Refused below the minimum (status 426, `app_update_required`, problem+json): every route in the `device` group
  (apps/pos/routes/terminal.php lines 35-75) except `POST sync/commands`: `device`, `catalog`, `staff`, `sync/changes`,
  reports, leases, floor, availability, members, orders, business-days, `broadcasting/auth`.
- Always accepted: `POST sync/commands`, `GET time` and `POST devices/pair` (both outside the `device` group already).
  Plan line 204 and slice-D6 "Room for D5" say it: the sales of an old build are never refused.
- An old build's outbox: sent in full, in order, as today. Every command the build has ever queued is replayed by
  D6's saved releases, so the backend must keep accepting them until the folder is deleted (the plan's "then remove").
  The gate never looks at the commands, never rejects one, and never blocks a push. What an old build loses is
  pulls (`sync/changes` refused), so it sells from its last catalog and its outbox drains. Totals disagreements stay
  flagged, not refused (plan line 204).
- No header (an old build that never sent one, a bare `curl`): treated as unknown, not as below the minimum, and the
  device record keeps its pairing-time `app_version`. Default; see decision 3.
- Comparison: PHP `version_compare` on the part before `+` (the build number is ignored). Ordering by build number
  is not needed: the commit suffix of the manifest's `build` plays no part.

## Where the minimum lives

`config/pos.php` key `min_terminal_version` from env `POS_MIN_TERMINAL_VERSION`, default `null` (no gate), beside the
other `POS_*` keys (config/pos.php lines 8-40). One value for the whole service, set by whoever deploys the backend
(the staging and prod env files, infra/staging); it is not per Tenant because the backend is one service for every
Tenant and one app build serves them all (ADR-051 point 2). Add it to `.env.example` and docs/ARCHITECTURE.md
(env list, if POS_* vars are listed there).

## D5a: backend (about 1 hour)

- **Header form**: `Genie-App-Version: <pubspec version>+<build>`, the same string the app sends at pairing today
  (device_description.dart `deviceDescription`, `0.1.0+1`; backend rule `app_version` max 50 in
  PairDeviceController.php line 49). D6's manifest `version` is the part before `+` (`0.1.0`), so the replay
  sends `Genie-App-Version: 0.1.0` and must gate identically. Slice-D6 left this form open; this settles it.
- **Middleware**: new `App\Http\Terminal\RequireMinimumVersion`, a sibling of `AuthenticateDevice.php`. Put it in the
  `device` group (bootstrap/app.php line 54) after `AuthenticateDevice` (it needs `CurrentDevice` to record), and
  skip it on `sync/commands` with `->withoutMiddleware(RequireMinimumVersion::class)` on that route (terminal.php
  line 40), so the exemption sits next to the route and a new route is gated by default.
  1. Read the header; if present and different from `device->app_version`, `forceFill(['app_version' => ...])->save()`
     at once (not behind `SEEN_EVERY_SECONDS`, which throttles only `last_seen_at`). This runs on `sync/commands` too,
     so the record is kept even where the gate is off: put recording in `AuthenticateDevice::handle` (after `touch`)
     and the refusal in the new middleware.
  2. If config minimum is set, a header is present, and `version_compare(core, min, '<')`: throw
     `new ApiProblem(426, 'app_update_required', 'This app is out of date: update it.')` with an extra member
     `minimum_version` (check `ApiProblem` and `Problems::render`, Problems.php line ~77, for extension members; if
     none, add one `extensions` array, small).
- **Contract change**: terminal `openapi.json` (`php artisan scramble:export`): the `Genie-App-Version` header
  parameter on the device routes, a 426 response with `app_update_required`, `minimum_version` on the problem. The
  contract changes additively, so releases/ needs no new folder. Check the contract drift test fails until exported.
- **Admin API**: `DeviceResource.php` line 38 already lists `app_version` and `Device.php` already has it; nothing new
  but its description (now "the last seen", not the paired). Check admin openapi.json for the wording and re-export.
- **Migration**: none (`devices.app_version` exists, 2026_12_10_000003_create_devices_tables.php line 25).
- **Tests** (Pest, apps/pos/tests/Feature/Terminal, new `VersionGateTest.php`; helpers `terminal()`, `assertProblem`,
  `pairedDevice`, `sendCommands` in Pest.php): below the minimum gets 426 on `device`, `catalog`, `sync/changes`;
  at and above passes; no minimum passes; no header passes; the header is recorded and shows in the admin list;
  `+build` ignored; `sync/commands` and `time` and pairing accepted below the minimum.
- **D6 replay stays green**: in `ReleaseCompatibilityTest.php` (releaseWorld line 23, releaseCommands line 54, header
  at line 75) add a test that sets `config(['pos.min_terminal_version' => '999.0.0'])` and replays every folder
  from `ReleaseRuns::versions()`, expecting every result `accepted`. Reuse the existing dataset; no move to Pest.php
  needed unless a second file wants `releaseWorld()`.

## D5b: app (about 1 hour)

- **Send**: new `AppVersionInterceptor` in lib/core/network/ (copy of `RequestIdInterceptor`, request_id.dart), header
  `Genie-App-Version`, value from `PackageInfo` in the same `<version>+<build>` form. Move that formatting out of
  `deviceDescription` into one provider (`appVersionProvider`, keepAlive, tests override it like `deviceDescription`) so
  pairing and the header cannot differ. Register it in api_client.dart's `dio.interceptors.addAll` (line 34).
- **Detect**: `ApiProblem.code == 'app_update_required'` with status 426, like `invalidDeviceTokenCode`
  (device_token.dart line 10, `onError` line 47-55). Add `DeviceTokenInterceptor`-style hook, or better a small
  `UpdateRequiredInterceptor` that sets `appUpdateRequiredProvider` (a keepAlive notifier holding the minimum, mirror
  of `DeviceRevocations`, device_token.dart line 62); cleared when any call succeeds with no 426 (the next
  `sync/changes` after an update; an updated build starts with a fresh process anyway).
- **What the cashier sees**: not a blocking route: unlike a revoked device (router.dart `redirectFor` sends it to
  pairing, which loses state), an out-of-date build must keep selling. Show it as the mode banner's existing
  "blocked" line pattern: `ModeBanner` (features/shell/ui/mode_banner.dart lines 33-85, `bannerSyncBlocked`) gains an
  `update required` state with its own l10n string (core/l10n/arb/app_en.arb, `bannerUpdateRequired`: "Update the
  app. Sales still sync.") and the lock screen shows the same line so the device is seen at shift start. It takes
  precedence over offline, after training. Plan row says "screen": see decision 1.
- **What still works**: everything local and the push. In `sync_engine.dart` the pull treats a 426 as
  `PullUnanswered` -> `_failed` (line 577); make `SyncApi.changes` (sync_api.dart line 120-138) return a distinct
  `PullUpdateRequired` so the engine stops pulling without recording a failure and without blocking the push
  (`_Push.blocked` is for the server refusing commands, line 131; do not reuse it). `_push` is unchanged, so the
  outbox drains. Calls that need the backend live (members lookup, table leases, reports, end-of-day) show their usual
  offline/failed message on the 426 (check `ApiFailure` handling per feature; a 426 is an `ApiProblem`, so the
  catch-all paths already treat it as a failure).
- **Tests** (apps/pos-terminal/test): the header is on every request but is the same string as pairing sends; a 426
  on pull shows the banner and the push still sends and empties the outbox; the banner clears after a 200; the
  engine does not set `blockedCode`; widget test on `ModeBanner` and the lock screen; l10n `gen` regenerated
  (`fvm flutter gen-l10n`). Update `docs/plans/pos/code-index.md` (core/network and shell lines).

## Files and symbols

- apps/pos: `app/Http/Terminal/AuthenticateDevice.php` (`handle`, `touch`), new `RequireMinimumVersion.php`,
  `bootstrap/app.php` (group `device`, line 54), `routes/terminal.php` (line 40 `sync/commands`), `config/pos.php`,
  `app/Http/Api/ApiProblem.php`/`Problems.php`, `app/Http/Admin/DeviceResource.php`, `resources/contracts/terminal/openapi.json`,
  `tests/Feature/Terminal/ReleaseCompatibilityTest.php`, new `VersionGateTest.php`.
- apps/pos-terminal/lib: `core/network/api_client.dart`, `request_id.dart` (pattern), `device_token.dart`,
  `features/pairing/data/device_description.dart`, `features/sync/data/sync_api.dart` (`changes`),
  `features/sync/domain/sync_engine.dart` (pull, line ~577), `features/shell/ui/mode_banner.dart`,
  `features/lock/ui/lock_page.dart`, `core/l10n/arb/app_en.arb`.

## Decisions (defaults)

1. Banner plus lock-screen line, not a blocking screen: the plan's own words are "keeps selling", and ADR-050's outbox
   exists so sales are never lost; a screen that stops the till defeats D6. Default: banner. Plan's "screen" is read as
   "state".
2. Status 426 with stable code `app_update_required`; the contract's problem format and "stable `code`" are in the
   terminal OpenAPI description. Plan names the code, not the status; 426 is the one that means it.
3. Missing header is accepted (no gate). Every build after D5 sends it; builds before D5 were emulator-only
   (slice-D6 line 111: no build installed outside emulators).
4. Pairing is never refused: a tablet that cannot pair cannot be told anything, and it records the version.
5. Minimum is service-wide env, null by default; no ADR needed (an operational knob, like the `POS_*` limits).

## For the user

None. The plan fixes the code, the exemptions and the env name; the rest is above as defaults. (If a hard stop is
wanted for a security-fixing release, that is a later "also refuse commands past a second minimum" slice, which the
plan's "never refuse sales" rule currently forbids.)
