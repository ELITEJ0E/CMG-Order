# Notes: slice D5

## D5a (backend), built

- `config/pos.php` `min_terminal_version` (env `POS_MIN_TERMINAL_VERSION`, empty = none).
- `App\Http\Terminal\RequireMinimumVersion` in the `device` group after `AuthenticateDevice`; 426 `app_update_required` with `minimum_version`; no header passes; compares the part before `+`; `sync/commands` leaves it out with `withoutMiddleware`.
- `AuthenticateDevice::recordVersion` stores the header in `devices.app_version` at once (any route, also `sync/commands`, also a refused call); ignored when empty or over 50 characters.
- Docs: `DocumentTerminalApi` (header parameter on device routes, 426 on gated routes), `ProblemResponse` (`minimum_version`), `DeviceResource` description; terminal and admin openapi.json re-exported.
- Tests: `VersionGateTest.php`, and in `ReleaseCompatibilityTest.php` the replay with minimum 999.0.0 (all accepted, `sync/changes` 426).
- `.env.example` and docs/ARCHITECTURE.md list no `POS_*` vars, so untouched (outside the brief's folders anyway).

## D5b (app), built

- `core/network/app_version.dart`: `appVersionProvider` (keepAlive, the only `<version>+<build>` formatting) and `AppVersionInterceptor` (`Genie-App-Version` on every request); `deviceDescription` reads the provider, so pairing and the header cannot differ.
- `core/network/update_required.dart`: `UpdateRequiredInterceptor` (sets on a 426 `app_update_required`, clears on a success of any call but `sync/commands`, `time`, `devices/pair`, which the gate exempts and so say nothing about the build) and `appUpdateRequiredProvider` (holds the minimum). Both wired in `createTerminalDio` and `terminalDioProvider`.
- `SyncApi.changes` returns `PullUpdateRequired`; the engine stops the pull with no `_failed`, no `blockedCode`, no backoff timer; `_push` untouched, so the outbox drains.
- Banner: `ModeBanner` order is training, blocked outbox, update needed, offline. The lock screen already draws `ModeBanner` (brand_panel.dart), so it shows the same line with no lock-page change. `bannerUpdateRequired` in en, ms, zh (ms and zh marked `x-review`); `gen-l10n` run.
- Cleared by the next successful gated call (a `sync/changes` after the update), as in the map.
- Not done: calls that need the live backend show their usual failure on a 426 (a 426 is an `ApiProblem`); no feature-by-feature check.
- build_runner also rewrote unrelated hashes in `toasts.g.dart` and `tax_invoice_news.g.dart`; I put them back by hand. `sync_engine.g.dart` hash moved too (left).
- Tests: `test/core/network/app_version_test.dart`, `test/features/sync/update_required_sync_test.dart`, `test/features/shell/update_required_banner_test.dart`; helpers `api_container.dart` and `fake_sync_server.dart` (`minimumVersion`, `appVersions`).
- D5b gap closed: test/features/sync/update_required_device_test.dart, a 426 on GET /device (staff sync refresh) leaves the tablet paired (session, device row, token, cursor, catalogue kept) and sets the banner state. Floor, close and history not covered (need screen scaffolding).
