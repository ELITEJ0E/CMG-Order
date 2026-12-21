# Genie POS terminal

The point-of-sale app for the counter's Android tablet (Flutter, landscape, 1280×800 logical pixels). Its backend is
`apps/pos` (the terminal API at `/api/terminal/v1`). The plan is [docs/plans/pos/plan.md](../../docs/plans/pos/plan.md);
the screens it follows are the POS Hi-Fi Prototype in `docs/plans/pos/reference/`.

This app is not part of the pnpm workspace and has no Composer or Node dependencies: Flutter only.

## Set up

- **Flutter through FVM.** `.fvmrc` pins Flutter 3.50.2. Run `fvm install` once in this folder, then use `fvm flutter`
  and `fvm dart` for every command (plain `flutter` may be another version).
- **The Android SDK** at `~/Library/Android/sdk` (`fvm flutter doctor` should be green). `adb` is in
  `~/Library/Android/sdk/platform-tools`, the emulator in `~/Library/Android/sdk/emulator`.
- **The emulator** `pos_tablet`: Medium Tablet, 2560×1600 at 320 dpi (= 1280×800), API 37. With a window:
  `~/Library/Android/sdk/emulator/emulator -avd pos_tablet`; headless: add `-no-window -no-audio`. Stop it with
  `adb -s emulator-5554 emu kill`.
- `fvm flutter pub get` also generates the translations (`lib/core/l10n/gen/`).

## Run

Each build is one of three flavours, each with its own application ID (so they install side by side) and its own config
file, which sets `FLAVOR` and `API_BASE_URL`:

| Flavour | Application ID | Config | Backend |
| --- | --- | --- | --- |
| dev | `app.genie.pos.terminal.dev` | `config/dev.json` | `http://10.0.2.2:8004`: the dev machine, seen from the emulator |
| dev, USB tablet | same | `config/dev-usb.json` | `http://localhost:8004`, through `adb reverse` |
| staging | `app.genie.pos.terminal.staging` | `config/staging.json` | the staging VM over plain HTTP, `http://192.0.2.37:8086`, until it has HTTPS (D2) |
| prod | `app.genie.pos.terminal` | `config/prod.json` | placeholder `.invalid` host until the first release |

The flavour and the config must agree: the app refuses to start otherwise. Plain `http://` is accepted only by a dev
debug build; every other build needs `https://`.

```sh
# The backend on :8004 (from the repo root; it needs bin/setup's stack)
bin/dev pos

# On the emulator
fvm flutter run --flavor dev --dart-define-from-file=config/dev.json

# On a tablet over USB: forward the tablet's localhost:8004 to the dev machine's
adb reverse tcp:8004 tcp:8004
fvm flutter run --flavor dev --dart-define-from-file=config/dev-usb.json

# Builds
fvm flutter build apk --flavor dev --debug --dart-define-from-file=config/dev.json
fvm flutter build apk --flavor staging --release --dart-define-from-file=config/staging.json
fvm flutter build apk --flavor prod --release --dart-define-from-file=config/prod.json
```

A staging or prod release build is signed with its flavour's own key and refuses to build without it ("Release
signing"); debug builds, and dev releases, use the debug key.

Without the backend the app runs offline: the status reads Offline and the offline banner shows. It checks
`GET /api/terminal/v1/time` every 10 seconds while in front, and calls itself offline when no check has succeeded for
25 seconds.

To start an installed build from the command line, use its launcher intent (Flutter 3.50 warns that it ignores an
explicit `am start -n` from outside the app in release builds):
`adb shell monkey -p app.genie.pos.terminal.dev -c android.intent.category.LAUNCHER 1`.

## Test

```sh
fvm flutter analyze                              # very_good_analysis, strict casts, inference and raw types
fvm flutter test                                 # unit, widget and golden tests
fvm flutter test --exclude-tags golden           # without the goldens
fvm flutter test --update-goldens test/goldens   # remake the goldens after an intended change
```

`fvm flutter test` runs the app's tests only; each package has its own, run with `fvm dart test` in
`packages/pos_rules` and `packages/terminal_api` (`fvm flutter analyze` here covers them all).

- **Unit tests**: config, the API client and its failures, the connection check (in fake time), settings, the clock
  format, the staff name forms.
- **Widget tests** pump the whole app with `pumpPosApp` (`test/helpers/pump_app.dart`): a 1280×800 screen, a fixed
  clock (2:31 pm), a fixed connection, settings in memory, a signed-in "Aisyah Rahman".
- **Goldens** (`test/goldens`, tagged `golden`) draw the shell's states at 1280×800 with the real fonts
  (`test/flutter_test_config.dart` loads every font in the font manifest) and real shadows. They are made on macOS;
  text rendering differs slightly on Linux, so a Linux CI needs its own goldens or a tolerance.

## Install on a tablet

`tool/install` builds the app on this Mac and installs it on the tablet over Wi-Fi, or USB if it's plugged in
(docs/plans/pos/plan.md, "Deployment", D4). Install again whenever `apps/pos-terminal` changes; a backend deploy alone
needs nothing on the tablet. A staging install also checks that the saved release (`tool/save-release`, "Release steps")
is what the app sends, and stops when it isn't.

```sh
tool/install staging    # from a commit: the checks, a release build with the staging key, on config/staging.json
tool/install dev        # the working tree as it is: a debug build that reaches this Mac's backend (bin/dev pos)
tool/install dev --skip-checks         # without analyze and the tests
tool/install staging --device <serial> # when adb sees more than one tablet (`adb devices`)
```

Each run finds the tablet, runs `analyze` and every test (the app's and both packages'), builds an AAB with
`versionCode` = minutes since 2026-01-01 (always higher, so Android takes the update from any branch) and
`versionName` = `pubspec.yaml`'s version plus the commit (`0.1.0-1a2b3c4d-staging`; `.dirty` on an uncommitted dev
build). bundletool then cuts the APKs that tablet needs from the AAB and installs them, the app starts, and a line goes
to `build/releases/installs.tsv`, beside a copy of each staging AAB. bundletool (pinned, checksum verified) is
downloaded once to `~/.cache/genie/bundletool/`.

**No tablet yet?** With no tablet connected, the script installs on the running emulator (`pos_tablet`, "Set up"), and
`dev` reaches the Mac's backend from it the same way. A tablet, once connected, takes precedence. The emulator is shared
with every checkout, and an install raises the app's `versionCode`, so a later `flutter run --flavor dev` on it
reinstalls the dev app and loses its data; install `staging` there to leave the dev app alone.

An update keeps the app's data, unsent sales included. Android refuses one signed with a different key, and the script
stops there rather than uninstall, which would delete them.

**Once per tablet: wireless debugging** (Android 11 or later; the tablet and this Mac on the same Wi-Fi):

1. On the tablet, Settings → About tablet → tap Build number seven times, to unlock Developer options.
2. Developer options → Wireless debugging → on, then "Pair device with pairing code". It shows an address and a code.
3. On the Mac: `~/Library/Android/sdk/platform-tools/adb pair <address> <code>`.

From then on, with Wireless debugging on, adb finds the paired tablet on the network by itself (mDNS), so
`tool/install` needs no address. Android turns Wireless debugging off when the tablet changes network, and on some
tablets after a restart: turn it back on. Over USB, accept the "Allow debugging" prompt once instead.

**The dev build talks to this Mac's backend.** It is built on `config/dev-usb.json` (`localhost:8004`), and the script
forwards the tablet's port 8004 to the Mac's with `adb reverse`, over Wi-Fi as over USB. The forward lasts as long as
adb's connection to the tablet; after a reconnect, run `adb reverse tcp:8004 tcp:8004` (or the script) again. Its
`versionCode` is higher than `flutter run`'s, so `flutter run --flavor dev` on that tablet afterwards reinstalls the
app and loses its data.

The staging build points at `config/staging.json`: the staging VM over plain HTTP on :8086 until it has HTTPS and a domain (D2).
Only staging and a dev debug build may use plain HTTP (`AppConfig`, and `src/staging`'s network config allows that one host).

## Release steps

A release saves what the app sends, for the backend to replay (docs/plans/pos/plan.md, D6):

1. Bump `version` in `pubspec.yaml` when any command the app sends changed. A saved version never changes.
2. `tool/save-release` runs the scenarios in `test/release/` and writes
   `apps/pos/resources/contracts/terminal/releases/<version>/` (its README lists the layout and the placeholders). It stops
   when that version is saved and differs, and writes nothing when it is the same.
3. Commit the folder, then `tool/install staging`, which checks the saved release is what the app sends.
4. Deploy the backend first. A new command type needs a scenario that sends it: the test fails until there is one.

## Release signing

Android identifies an app by its application ID and the key it is signed with, and takes an update only with the same
key. Staging and prod each have their own key, made once with `tool/create-signing-keys`:

- The keys and their passwords live in `~/.config/genie/pos-terminal-signing/` (`$GENIE_POS_SIGNING_DIR` to use
  another folder): `staging-release.p12`, `prod-release.p12` and `key.properties`. Outside the repo, so every checkout
  and worktree signs with the same keys; readable by you only.
- `android/app/build.gradle.kts` signs each staging or prod release with its key, and fails a release build without
  one before it starts. Debug builds, and dev releases, use this Mac's debug key.
- **Back the folder up off this Mac** (a password manager or an encrypted drive) as soon as it is made. A lost key
  means every tablet on that flavour must uninstall the app, deleting its data and any sales not yet sent. On a new
  Mac, restore the folder from the backup; never make new keys for a flavour that is already installed somewhere.
- The prod key becomes Google Play's upload key, or the vendor store's signing key, once prod distribution is chosen
  (plan.md, "Deployment").

## Code generation

Riverpod providers (`@riverpod` → `*.g.dart`) and the drift database (`*.drift.dart`) are generated and committed.
After changing a provider or a table:

```sh
fvm dart run build_runner build --delete-conflicting-outputs   # or: watch
```

## The local store

The tablet keeps what it needs offline in SQLite through drift (`lib/core/database/`): `AppDatabase`, with its tables
in `tables.dart` and `sync_tables.dart`. At schema version 2 it holds:

- the paired device (`Devices`: identity, outlet, counter, last sequence and order number, the business day as last
  sent, the staff list's ETag) and the outlet's staff (`StaffMembers`, with the PIN hashes, which live only here and
  in memory);
- sync's own state (`sync_state`: the last sequence number issued, the feed's cursor and the shape it was read in,
  when it last pushed and pulled, and why the outbox is blocked, if it is);
- the outbox (`outbox`: each command's envelope as sent, its sequence, status `pending`, `accepted` or `rejected`,
  and the server's code, message and problems for a rejected one);
- the records (`orders`, `business_days`, `drawer_sessions`, `clock_entries`): each the document as the device sees
  it (`document`, the server's with the pending commands folded on), the server's last (`server_document`), and the
  columns the screens query;
- training mode's practice orders (`practice_orders`), apart from the records and never sent. A migration that rewrites
  stored order documents must do these too;
- the catalogue (`catalog`: `GET /catalog`'s document whole, with its version and ETag).

The menu's photos are kept beside it, a file each in the app's support folder (`catalog-photos/`), so they show
offline too: `CatalogPhotos` downloads what the stored catalogue lists after each catalogue change and sync, and
deletes what it no longer lists (`lib/features/catalog/data/`).

A revoked device clears every table (`clearAll()`) but the unsent commands and the records they change
(`clearAll(keepUnsent: true)`): pairing again at the same outlet sends them; pairing at another discards them, after
the pairing screen asks. Practice orders and an unsent start or end of training always go.

drift runs in modular generation (`build.yaml`), so each file's code is its own `*.drift.dart` library. Times are
stored as ISO text. `main()` opens the file in app storage (`AppDatabase.open()`, drift_flutter); tests use
`AppDatabase(NativeDatabase.memory())`.

**Changing the schema.** Each released version's schema is saved in `drift_schemas/app_database/`, and
`test/drift/app_database/` holds the generated schema helpers and the migration test. To add a table or a column:

1. Change the tables and bump `schemaVersion` in `app_database.dart`.
2. Run `fvm dart run drift_dev make-migrations`. It saves the new schema (`drift_schema_vN.json`), writes
   `app_database.steps.dart` and the test helpers for the new version.
3. Write the step in `onUpgrade`: `stepByStep(from1To2: (m, schema) async { … })`, with the schema of that
   version (never the live table classes, which will have moved on).
4. Run `fvm flutter test test/drift`: the migration test upgrades each saved version to the current one and checks
   the result against the current schema.

## Sync

How the tablet and the server agree (ADR-050): each change is a command, applied at once to the tablet's own copy of
its record by the same reducers the server runs (`pos_rules`), and kept in the outbox until the server answers. The
server's documents come back through its change feed. Code in `lib/features/sync/`.

- **Submit** (`SyncOutbox.submit`): in one transaction, each command takes the next sequence number
  (`sync_state.last_issued_sequence`), is applied to its record, and is stored; then the engine is nudged. A command
  the reducers refuse throws `CommandRejected` and stores nothing.
- **The engine** (`SyncEngine`): one run pushes, then pulls. It runs on a submit, when the connection comes back, when
  the app comes to the front, on Sync now, and every 15 s while in front, paired and not offline; a failure backs off
  2, 5, 15, 30, 60 s.
  - *Push*: pending commands in batches of 100. Accepted (or a duplicate of an accepted one): kept as `accepted` until
    the pull after it. Rejected: marked with its code, and its records folded again without it (a record the server
    never had and nothing changes is deleted). `sequence_gap`: renumber the unsent from `next_sequence`.
    `sequence_conflict`: renumber from `GET /device`'s `last_sequence` + 1, once; a second one blocks the outbox, as a
    batch refused 422 does (the banner says so; pushing stops, pulling goes on).
  - *Pull*: never over a push without an answer. From the stored cursor, page by page, each page in one transaction:
    a server document replaces `server_document`, and the pending commands are folded onto it for `document`. A
    snapshot (no cursor, or after `cursor_expired`, which pushes first, or `invalid_cursor`) replaces the records but
    those with pending commands. A type this app does not know is skipped. Then accepted rows go, final records older
    than 48 hours are pruned (not those with pending commands), rejected rows after 14 days, and a changed
    `catalog_version` fetches the catalogue.
- **The catalogue** (`CatalogRepository`): fetched on the first sync, when the feed's version changes, and on Sync now,
  with `If-None-Match`; a new one also refreshes the staff list.
- **The business day** comes from the records once the first pull is done (before it, from the device row). Opening it
  is a `BusinessDayOpened` with the manager's approval, so it works offline.
- **The order book** (`orderBookProvider`, `order_book.dart`): what every order screen reads and submits through. It is
  the outlet's orders, or while this counter's training session is open its practice orders (`PracticeStore`: the same
  reducers, nothing kept to send); null until the session has been read, and then nothing sells. An action keeps the
  book it began with, and each store refuses the other's orders in its own transaction. No screen names the record
  store or the outbox for an order (`order_doors_test.dart`).
- **Order numbers** (`nextOrderNumber`): one more than the larger of the server's last and the counter's highest in
  the store on that date.

A debug build's Cash & Setup has *Test sale* (a held takeaway order of the menu's first item) until the order screens
come. Tests run the engine against `test/helpers/fake_sync_server.dart`, a protocol fake that runs the reducers as the
server (`test/helpers/till.dart` pairs a tablet with it).

## The API client

The client for the terminal API is generated from the backend's OpenAPI document into the workspace package
`packages/terminal_api`, with [swagger_parser](https://pub.dev/packages/swagger_parser): plain Dio calls and
`fromJson`/`toJson` models, no build step. `openapi.json` there is a pinned copy of
`apps/pos/resources/contracts/terminal/openapi.json`; `lib/src/generated/` is committed and never edited by hand.

```sh
packages/terminal_api/tool/client.sh update   # copy the backend's document and regenerate
packages/terminal_api/tool/client.sh check    # fail when the generated code is not what the pinned document gives
```

`check` also notes when the backend's document has moved on from the pinned copy. The package's test runs
`swagger_parser --check`, so `fvm dart test` there fails on a stale or hand-edited client. Whoever changes the
contract runs `update` in the same change.

The app builds the client on its Dio (`lib/core/network/api_client.dart`), which adds the request ID, turns any
non-2xx answer (a 304 included) into an `ApiFailure` (`ApiProblem` keeps a problem's `code`, its other members and
`Retry-After`), and puts the device token (`DeviceTokenInterceptor`, the token kept in `flutter_secure_storage`)
on every request but `devices/pair` and `time`. A 401 `invalid_device_token` unpairs the tablet: the token and the
local store are cleared and the app goes back to pairing.

## Layout

```
lib/
  main.dart                 start: orientation, config, settings, ProviderScope
  app/                      PosApp (MaterialApp.router) and the router
  core/
    config/                 AppConfig: flavour and base URL from --dart-define-from-file
    database/               the local store (drift): AppDatabase and its tables
    network/                dio client, Genie-Request-Id, ApiFailure (ApiProblem from problem+json),
                            the device token and its secure storage
    theme/                  PosColors (raw), PosTokens (ThemeExtension), buildPosTheme
    l10n/                   ARB files (EN, MS, ZH) and the generated AppLocalizations
    settings/               this device's settings (language, layout), in shared preferences
    time/                   the clock providers and the time format
    widgets/                PosButton, toasts, dialogs and sheets, the page frame, the PIN pad
  features/<feature>/       shell, pairing, lock, staff, tables, order, orders, cash_setup
    domain/                 models and state, no screens
    data/                   API calls and storage
    ui/                     screens and widgets
config/                     one JSON per flavour
tool/                       install (build and install on a tablet), create-signing-keys, and their lib.sh
assets/fonts/urbanist/      Urbanist, static weights 400–800, with its licence (OFL.txt)
test/                       mirrors lib/; helpers/ has pumpPosApp and the fakes; goldens/ the images
packages/pos_rules/         the money and order rules in pure Dart, a copy of the backend's (its README)
packages/terminal_api/      the generated terminal API client and its pinned openapi.json
drift_schemas/              each schema version of the local store, for the migration tests
```

The app is a pub workspace (`workspace:` in `pubspec.yaml`): `fvm flutter pub get` here resolves the app and
`packages/*` together, with one `pubspec.lock`.

## Fonts and icons

- **Urbanist** (SIL Open Font License 1.1, `assets/fonts/urbanist/OFL.txt`). The files are static instances of the
  variable font in google/fonts, `ofl/urbanist/Urbanist[wght].ttf` (commit `69409947a524cb5c9fdc3977270e8bcb3a95a498`),
  made with fontTools: `fonttools varLib.instancer 'Urbanist[wght].ttf' wght=700 --update-name-table -o
  Urbanist-Bold.ttf`, and the same for 400, 500, 600 and 800. Chinese text falls back to Android's system CJK font.
- **Lucide** icons through the `lucide_icons_flutter` package (ISC licence).
