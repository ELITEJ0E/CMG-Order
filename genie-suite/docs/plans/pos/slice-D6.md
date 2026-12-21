# D6, the compatibility test: slice map

Plan row: [plan.md](./plan.md) "Deployment", D6. Needs D4 (built). Read first: "How it deploys" (the backend ships first and
accepts every app in the field; additive changes) and [code-index.md](./code-index.md). Size: **more than an hour, so two
slices: D6a (the app saves a release's commands) then D6b (the backend replays them)**. D6b needs D6a's first saved release.

## Goal and out of scope

Goal: every release the app has shipped has a saved copy of the commands that build sends, in
`apps/pos/resources/contracts/terminal/releases/<version>/`, and a Pest test replays each folder against the backend, so a
backend change that would refuse an installed build fails `composer test` before it deploys.

Out of scope: D5 (the version gate; see "Room for D5"); replaying `/sync/changes`, `/catalog` or the other routes (commands
only, as the plan says); the outbox's stored envelopes of older builds (the folders are the record of them); CI (the user's
Mac builds; the tests run in both packages already); the Dart-vs-PHP rule cases (the `sync/cases` already pin those).

## How a release's commands are captured (D6a)

- **Source: a scenario in the app, not the case files.** The cases start from a `state`, so their commands can't be replayed
  in order from nothing; the catalogue's ids are made by the server, so a fixed id in a case never exists there. A scenario
  is a few ordered runs of `SyncCommand` objects that are valid from an empty outlet: open the day, clock in, open a drawer
  and float, an order (dine-in with table, lines, options, discount, round sent, kitchen steps, payment by each tender,
  split, complete), a refund, a merge, a cancel and void with approval, a member, a receipt, a tax invoice request, training
  started and ended, drawer pickup and count, clock out, the day's end.
- **Built through the app's own code**: each `SyncCommand.toPayload()` goes into `CommandEnvelope.of(...).toJson()`
  (pos_rules `lib/src/sync/envelope.dart` `CommandEnvelope`, `toJson`; `commands.dart` `SyncCommand.toPayload`), the same two
  calls `SyncOutbox.submit` makes (`lib/features/sync/domain/sync_outbox.dart`, the `for (final command in commands)` loop), so
  what is saved is what the build serialises. The scenario holds only what a screen picks: the rest is the app's code.
- **Which commands**: every type the app can send. The test fails if a type in the app's `SyncCommand.parse` switch is
  missing from the scenarios (so a new command forces its example into the next release). At least one example each; the
  41 backend types (`CommandTypes::COMMANDS`; the app's `deferredCommands` is empty) minus any the app does not send.
- **Stable**: command ids `0193d000-0000-7000-8000-<12-digit counter>`, sequences from 1 per scenario run, `occurred_at` a
  fixed instant per scenario (`{{now}}` placeholder, see below), order, line, payment ids fixed UUIDv7 like the cases'.
- **Server-owned ids as placeholders**, as the server makes them in each test world: `{{staff}}`, `{{manager}}`,
  `{{item:BUR-001}}` (by catalogue code), `{{option:MOD-002-01}}`, `{{category:SIDES}}`, `{{table:T1}}`, `{{outlet}}`,
  `{{counter}}`, `{{device}}`, `{{today}}` (the business date), `{{now}}`. The saved JSON is otherwise the exact envelope.
  The scenario's catalogue is `PosDemo::CATALOG` (Hungry House; `hungryHouse()` in Pest.php), so codes exist.
- **Layout**: `releases/<version>/manifest.json` (`version`, `build` = commit short hash, `captured_on`, `runs`: the file
  names in order, `types`: the command types covered) and `runs/<NN>-<name>.json`, each `{ "description", "commands": [...] }`.
  Folder `<version>` is the pubspec's (`0.1.0`), not `0.1.0-<commit>`: the commands change only when someone bumps it.
- **Immutable**: capture refuses to overwrite a folder whose content would differ ("bump the pubspec version"), and writes
  nothing if the same. So a build whose commands changed but whose version didn't, fails.

## Who runs it and when

`tool/save-release` (new, beside `install`, shell + `lib.sh`) runs `fvm flutter test test/release/save_release_test.dart`
with `--dart-define=SAVE_RELEASE=1` (the test writes only then; without it, it reads the saved folder and fails if a fresh
capture differs, which makes it also the app's guard). It is run by hand at release time, then the folder is committed.
`tool/install staging` runs the same test without the define among its checks (the tree is clean: the folder is committed),
and dies with "run tool/save-release" when `releases/<pubspec version>/` is missing or stale. `dev` installs skip it.

## The Pest replay (D6b)

`apps/pos/tests/Feature/Terminal/ReleaseCompatibilityTest.php`, a dataset over `glob(resources/contracts/terminal/releases/*)`:
one test per version, so a failure names the build.

- World, as `SyncTest` `beforeEach`: `fakeBackOffice`, `outlet()`, `counter()`, `pairedDevice($counter, ['app_version' =>
  version])`, `staffMember` (twice: staff and a manager; PINs as the helper), `importCatalog(hungryHouse())`, the tables the
  runs name (`{{table:..}}`) as the floor import does; then **no** `openBusinessDay` (a run opens its own). One fresh world per
  run file, so sequences restart at 1.
- Resolve the placeholders to the world's ids, set `occurred_at` to now (KL) and business dates to `businessToday()`.
- Send each run with `sendCommands($token, $commands)` (Pest.php line ~746), with `Genie-App-Version: <version>`.
- Assert: HTTP 200; every result `accepted` (`statuses()`); none `rejected` or `duplicate`; flags allowed only the ones the run
  lists in a `"flags"` key (a refund after close, say), so a new flag surfaces; a second send of the same run is all
  `duplicate` (the idempotency every release relies on); `readChanges` returns a record for every command that changes one.
- Plus `ReleaseFolderTest`: every folder has a manifest whose `types` match its runs, the folder name is a pubspec-shaped
  version, and every current `CommandTypes` type appears in the newest folder (a command added without the app sending it is
  allowed: only the newest release is held to cover the app's types, from the app's side).

## Room for D5

D5 answers `app_update_required` to a build below `POS_MIN_TERMINAL_VERSION` on everything but `/sync/commands` and `/time`.
So the replay must not break when D5 lands, and must prove D5's promise: it sends `Genie-App-Version` from the folder, and a
D5 test sets the minimum above every saved version and replays them all again, expecting acceptance (the sales of an old
build are never refused). The folder name is the version string the app's header carries (D5 decides its exact form: if the
header is `<pubspec>-<commit>`, the manifest's `build` supplies the suffix). The manifest `version` is the one field D5
reads; do not rename it. Retiring a build is deleting its folder, the plan's "then remove" step, one commit.

## Files and symbols

D6a, app (`apps/pos-terminal`):
- new `packages/pos_rules/lib/src/sync/envelope.dart` is read only (`CommandEnvelope.of`, `.toJson`); `commands.dart` `SyncCommand.parse` switch gives the type list.
- new `test/release/release_scenarios.dart` (the runs), `test/release/save_release_test.dart` (capture, compare, coverage), a placeholder helper beside them.
- new `tool/save-release`; edit `tool/install` (the checks near `RELEASES_DIR`, ~line 24 and the `staging` branch) to run the comparison; README "Install on a tablet" one paragraph and "Release steps".
- new `apps/pos/resources/contracts/terminal/releases/0.1.0/` (first capture), and a line in `terminal/README` (there is only `openapi.json` now: add `releases/README.md`).

D6b, backend (`apps/pos`):
- new `tests/Feature/Terminal/ReleaseCompatibilityTest.php`; helper `tests/Support/ReleaseRuns.php` (read folders, resolve placeholders).
- uses `tests/Pest.php`: `terminal()` (l.123, extra headers), `pairedDevice` (l.195), `staffMember` (l.174), `importCatalog`/`hungryHouse` (l.238), `sendCommands` (l.746), `statuses`, `readChanges`; `DATED_COMMANDS` (the dates the helper fills for tests; saved commands carry theirs).
- edit [code-index.md](./code-index.md) (a "Releases" line), `docs/ARCHITECTURE.md` only if it names contracts folders.

## Tests to write

- D6a: capture is deterministic (twice, byte-identical); a changed command with an unchanged version fails; a type missing from the scenarios fails; every saved command parses with `SyncCommand.parse(stored: false)`; the saved files validate against `sync/envelope.schema.json` and `commands/<type>.schema.json`.
- D6b: the replay above for the 0.1.0 folder; a mutation check by hand once (rename a payload field in a reducer: the test fails and names the version); idempotent resend; the manifest checks.

## Decisions (defaults)

1. Source is a hand scenario, not case files. Default: scenario (cases can't be replayed in order).
2. Folder name is the pubspec version, immutable per version. Default: yes; a repeat build of 0.1.0 with changed commands must bump.
3. Placeholders in saved JSON, resolved by the Pest helper. Default: yes, keeps the files the build's own output.
4. Releases already installed before D6 (builds of 0.1.0 made earlier) are covered by the first capture only if their commands match; default: treat 0.1.0 as the first release, captured at D6a's commit; check the emulator's outbox once.
5. Flags: replay asserts no unexpected flag. Default: yes.

## For the user

**Decision:** the app has been installed at `0.1.0` from several commits; D6 saves "0.1.0" from today's code. **Options:** (a) bump the pubspec to `0.2.0` at D6a so the first saved release is exactly what the next install sends; (b) keep `0.1.0` and accept it as saved from today's code. **Recommendation:** (a), as there is nothing real in the field and the folder then matches a build. **If you don't answer:** (a). **Details:** this map, "Decisions" 2 and 4.

## Decided by the coordinator (2026-12-18)

The first saved release stays `0.1.0`: no build has been installed outside emulators, so no installed build sends older 0.1.0 commands. From it on, a change to the commands bumps the pubspec version.
