# Verify D5b (app side of the version gate)

PASS. No blocking findings.

## 1. Header
AppVersionInterceptor sits in createTerminalDio ahead of the token interceptor, so every call carries Genie-App-Version, pairing and time included. Pairing's description now reads the same appVersionProvider (device_description.dart), so there is one source. Tests: app_version_test "every request carries the version and build"; update_required_sync_test "every call carries the version, pairing included".

## 2. Other gated calls on a 426
Revocation is only 401 invalid_device_token (device_token.dart). A 426 never reaches it. UpdateRequiredInterceptor only reports and rethrows, so each caller sees an ordinary ApiProblem.
- GET /device (device_repository.refresh): called from staff_sync (start, 60s-style timer, resume, reconnect) and the engine. It catches ApiFailure and tries again at the next tick, so there is no unpair, lock-out or wipe. The staff list is not refreshed while 426 lasts (local data stays).
- Sync conflict path (sync_engine ~431): refresh() fails with 426, so _failed runs: sets failure='app_update_required' and backs off (backOff list). No block, no tight loop.
- _refreshDevice (tax invoices): failure is logged and let go.
- Catalogue refresh after a pull: ApiFailure is logged, local catalogue kept. The pull itself 426s first anyway.
- Floor, end of day, members, history, availability, staff PIN: user-initiated, a generic ApiProblem goes to FloorFailed, CloseFailed, HistoryFailed or the repository's own failure. Nothing unpairs or wipes. The user sees a failure toast whose text is generic (not the update line). The banner still shows.
- time and pairing are ungated.
Untested: no test that a 426 on GET /device (app start, staff_sync) leaves the session paired and the cashier unlocked. The reasoning above is from reading code only. Also untested: the history, floor and close failure paths with a 426.

## 3. Sync engine
- PullUpdateRequired is its own answer. _pull returns false without _failed, so there is no backoff, no failure and no retry timer. The push has already run in _run, so the outbox drains. The next try is the periodic timer. The cursor is not touched, and tests cover it ("cursor stays", "orders made after the 426 are still sent", "outbox drains, nothing blocked").
- Minor: a failure/retryAt set earlier is not cleared on a 426 pull (state left by a prior failure). Cosmetic.
- Banner clears on any gated success (the interceptor's onCurrent). sync/commands, time and devices/pair are excluded (tested in app_version_test). Note: a successful GET /device clears it, which is right.
- Risk (low): _ungated matches options.path exactly. The real-stack sync test covers the pull, so path form is exercised for sync/changes. Not exercised for GET /device.

## 4. Banner
Order in mode_banner.dart: training, blocked, update, offline. The lock screen has ModeBanner via brand_panel.dart, with a test ("the lock screen shows the line too"). ms and zh strings carry x-review "needs a native speaker's review", as the repo's convention.

## 5. Generated files
sync_engine.g.dart: only the hash line changed, and sync_engine.dart changed (a new case), so the move is genuine. I did not run build_runner: it writes files, which I may not do. Not confirmed it would give the same hash. No golden run (no golden is expected to move, as the banner only draws when update is required).

## 6. Tests
- test/core/network test/features/sync test/features/shell: All tests passed (+205).
- Full run with --exclude-tags golden: All tests passed (+1723, 1 skipped).
- Not run: golden-tagged tests, build_runner, emulator.
