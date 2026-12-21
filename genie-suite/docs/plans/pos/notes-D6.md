# D6 notes

## D6a (the app saves a release)

- Built: `apps/pos-terminal/test/release/` (`release_scenarios.dart` 8 runs, `scenario_run.dart`, `placeholders.dart`,
  `save_release_test.dart`), `tool/save-release`, a check in `tool/install staging`, README "Release steps" and a line in
  "Install on a tablet", `apps/pos/resources/contracts/terminal/releases/README.md` and `releases/0.1.0/` (first
  release, no pubspec bump: the coordinator's call).
- Each run starts from an empty outlet and is applied through the app's reducers while it is built, so a command the
  reducers reject fails the test, and the saved runs raise no flag (`flags` is `[]` in all eight).
- All 41 `CommandTypes.known` are covered; a test fails on a type no run sends.
- The saved commands are validated against `sync/envelope.schema.json` and `commands/<type>.schema.json` before the
  placeholders go in (placeholders are not UUIDs), and parsed with `SyncCommand.parse`.
- The check is the test's `CHECK_RELEASE=true` define, set by `tool/install staging`: a plain `flutter test` skips it, so
  a command change doesn't break every developer's run before a release. `tool/save-release` sets `SAVE_RELEASE=true`,
  `RELEASE_BUILD` and `RELEASE_DATE`. `build` and `captured_on` are not compared (they change with every commit).
- `json_schema: ^5.2.2` added to the app's dev_dependencies (it was transitive through pos_rules), so the test can import it.
- Additions to the map: placeholders `{{group:CODE}}` and `{{discount:CODE}}`; `flags` in each run file; `{{today}}`
  stands for every value equal to the business date, `{{now}}` for every `occurred_at`.

## For D6b (the Pest replay)

- The world: Hungry House catalogue (`PosDemo::CATALOG`), a cashier and an outlet manager (`{{staff}}`, `{{manager}}`), one
  outlet, counter and device. Map every placeholder by code (README of `releases/`).
- Members offered (CDP) and tax invoices offered must be on: `MemberLinked`/`MemberCaptured` and `TaxInvoiceRequested` are
  sent. `MemberLinked` carries `{{member}}`: swap it for `FakeCdp::MEMBER_ID`.
- Receipt tokens are unique per order; command ids are unique across runs, so all eight runs can replay in one world, but a
  run is valid from an empty outlet: replay each on a fresh outlet, or one business day per run.
- Approvals used: open_business_day, add_float, cash_pickup, open_drawer, close_drawer, void_sent_line, refund,
  void_unpaid_order, issue_tax_invoice, start_training_mode (see the scenario code for each).
- Dates: `{{today}}` for `business_date`; every command's `occurred_at` is `{{now}}`.

## D6b (the Pest replay)

- Built: `apps/pos/tests/Feature/Terminal/ReleaseCompatibilityTest.php` and `apps/pos/tests/Support/ReleaseRuns.php` (folders,
  manifest, runs, placeholder list, id lookup by code, resolve). Nothing in `app/`.
- One test per run file, not per version (a run needs a fresh outlet, and each test is one transaction): the dataset is built
  from the folders on disk, named `<version> <run file>`, so a failure names the build and the run. A second test checks each
  folder's manifest `version` equals its name.
- World: Hungry House with `pos` and `cdp`, `fakeCdp()` (`{{member}}` = `FakeCdp::MEMBER_ID`), a cashier and an outlet
  manager, a supplier with e-invoicing on (tax invoices offered), the device paired with `app_version` = the manifest's, time
  fixed to 2026-12-10 09:00 KL, no business day opened. The Hungry House import already makes the floor, so `{{table:T1}}`..`T9`
  resolve by name with no `floorTable`.
- Each run: `terminal('POST', 'sync/commands', ..., headers: Genie-App-Version)`, HTTP 200, every result `accepted` and as many
  as sent, `OrderFlag` codes equal the run's `flags`, a resend all `duplicate`, then `readChanges` answers 200.
- Not done: asserting `readChanges` carries a record per command (only that it answers); the manifest `types` check and "newest
  folder covers every `CommandTypes`" (the map's `ReleaseFolderTest`; D6a's test covers the app side).
- Room for D5: the header comes from the manifest `version`; D5's test can set `POS_MIN_TERMINAL_VERSION` above it and reuse
  `ReleaseRuns` and `releaseWorld()`/`releaseCommands()` (defined in the test file; move to Pest.php if D5 needs them).
- Result: 0.1.0, 8 runs, all commands accepted, no flags, resends all `duplicate`; no refusal.
