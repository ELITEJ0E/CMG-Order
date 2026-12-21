# T1 notes: the Android app's skeleton

*The worker's notes for slice T1 ([slice-T1.md](./slice-T1.md)). After a compaction: read this and the map before any code.*

## Status

Built, not committed. `fvm flutter analyze`: no issues. `fvm flutter test`: 56 tests pass (48 unit and widget, 8
goldens). `fvm flutter build apk --flavor dev --debug --dart-define-from-file=config/dev.json` builds. Run on the
`pos_tablet` emulator; screenshots in [screens-T1/](./screens-T1/). How to run, test and regenerate: the app's
[README](../../../apps/pos-terminal/README.md).

## Machine facts found

- FVM 4.3.2; `fvm install 3.50.2` made a pinned copy beside `stable` (both 3.50.2), and `.fvmrc` pins `"3.50.2"`, not
  the channel.
- Flutter 3.50.2's template imports `package:material_ui/material_ui.dart`: `package:flutter/material.dart` is
  deprecated since 3.47 (Material moved to the `material_ui` package, Cupertino to `cupertino_ui`). gen-l10n knows: it
  imports `GlobalMaterialLocalizations` from `material_ui`.
- `dart:io`'s HTTP client does **not** read Android's network security config (no cleartext checks in the Dart SDK).
  So the cleartext rule is enforced twice: `AppConfig` refuses an `http://` base URL outside a dev debug build, and
  `network_security_config.xml` (HTTPS only; `src/devDebug` allows 10.0.2.2, localhost, 127.0.0.1) covers native code
  (plugins, a card terminal SDK later).
- Dart 3.14 has the `new` constructor syntax (`const new({...})`, `factory parse(...)`), and very_good_analysis 11
  enforces it (`unnecessary_type_name_in_constructor`): the code uses it throughout. `dart fix --apply` converts.
- `dart fix` once removed `buildFlavor: appFlavor` as a "redundant argument" (the analyzer sees `appFlavor` as null);
  it is back, with an ignore comment saying why. Check `dart fix` diffs.
- AGP 9 turns `resValue` off by default ("contains custom resource values, but the feature is disabled"): each
  flavour's launcher name is a `strings.xml` in `src/main`, `src/dev`, `src/staging` instead.
- flutter_test draws shadows hard (`debugDisableShadows`); the goldens turn real shadows on (`_golden` in the test).
- Flutter 3.50 logs "Intent verification failed … will be IGNORED in release builds" for `am start -n` from adb: start
  an installed build with `adb shell monkey -p <id> -c android.intent.category.LAUNCHER 1`.
- `adb` is not on the PATH: `~/Library/Android/sdk/platform-tools/adb`.
- Emulator: a windowed `pos_tablet` was running when T1 started (not this worker's), and was gone by the time of the
  screenshots. This worker started `pos_tablet` headless for them and stopped it (`emu kill`) afterwards.
- On the emulator, against a throwaway `/time` stub on port 8799 (not the dev stack): the app went online, sent UUIDv7
  request IDs every ~10 s, and went offline about 30 s after the stub stopped. Cleartext to 10.0.2.2 works in dev debug.

## Decisions

- **Application ID `app.genie.pos.terminal`** (flavours add `.dev`, `.staging`): a placeholder, to confirm before the
  first release, since it can't change once tablets are enrolled in MDM. Package of `MainActivity` the same.
- **Lints: very_good_analysis 11.1.0** over flutter_lints: it already turns on strict-casts, strict-inference and
  strict-raw-types and ~190 lints, maintained by VGV and current with Dart 3.14. `public_member_api_docs` is off (an
  app, not a library). Generated code (`*.g.dart`, `lib/core/l10n/gen/`) is excluded. riverpod_lint 3.2.0 runs through
  the analyzer's `plugins:` section (checked: it reports).
- **Riverpod 3.5 with code generation** (riverpod_generator 4.0.10): drift (T4) and the OpenAPI client will need
  build_runner anyway, and generated providers give the lint rules and the `ref.mounted` checks. Generated `*.g.dart`
  files are committed, so a checkout builds without running build_runner first (re-run it after changing a provider).
- **go_router 18** with `StatefulShellRoute.indexedStack`: each tab keeps its page state; `/lock` sits outside the
  shell (no navigation). Tapping the open tab again returns it to its start.
- **The default page is Tables** (`/tables`): the prototype signs full service in to Tables (`b28`).
- **The icon package: lucide_icons_flutter 4.0.5** (Lucide 1.81, ~500k downloads a month, 160 pub points, maintained)
  over flutter_lucide (less used). The prototype draws Lucide icons. Tabs: utensils, shopping-bag, inbox,
  sliders-horizontal; lock, graduation-cap, wifi-off, x.
- **The default navigation is the top bar** (`j06`), the side rail (`j01`–`j05`) the alternate, switched in Cash &
  Setup's Counter & modes (Layout: Top bar / Side rail), kept per device. The inventory's Q24 notes the designer's
  summary calls the side rail preferred while the prototype's code defaults to the top bar; the code wins here, as the
  map says, and the setting makes the choice cheap to flip.
- **The online check**: `GET /api/terminal/v1/time` (needs no device token) every **10 s** while the app is in front
  (`AppLifecycleListener`: resume → check now and poll; hide → stop), a **5 s** timeout, and online while the last
  answer is at most **25 s** old (two missed checks and a margin, so one slow answer never flashes the banner). "Offline
  since" is the first failed check after the last answer. Before the first check ends the status reads "Connecting".
  That is 6 requests a minute per tablet, far under the backend's 600 a minute per address. T4's sync status replaces
  this (pending count, last push).
- **Top bar offline status reads "Offline (3)"** with the pending count, as `j06`/`h02`; the rail reads "Offline".
- **Staff chip**: no staff is invented. `signedInStaffProvider` is null until PIN sign-in (T3), and the chip and the
  rail's avatar are hidden while it is. Tests and goldens sign in "Aisyah Rahman".
- **Orders badge and pending sync are 0** (providers T15 and T4 fill); tests use 3.
- **Training**: only the flag (`trainingModeProvider`) and its banner with End training. No way to start it in the UI:
  starting needs a manager PIN (T3/T7).
- **Lock**: a placeholder screen, "POS locked" and Back, outside the shell (T3 replaces it).
- **Placeholder pages**: a white page card with the tab's title and nothing else. Cash & Setup also has the two
  settings that work without the backend: Language (EN / BM / 中文) and Layout. Cash & Setup's dual rail in side
  layout (`j05`) is not drawn yet (T7).
- **Dialog widths**: 440 / 560 / 680 / 848 from the prototype's code (`DLGW4` and the approval dialog); the inventory's
  §6 lists 640 / 760 from the designer's summary. The code's values are used. Full sheet 1040 × min(736, height − 24).
- **Rail labels** shrink to fit (`FittedBox`) where the prototype lets "Takeaway" overflow its 64px by about 2px.
- **`lib/app/`** holds `PosApp` and the router, outside `core/` (which features import) and the features (which the
  router imports), so nothing in `core/` depends on a feature.
- **A default text style** is set once in `PosApp`'s builder (no Material widget sets one: the POS draws its own
  surfaces).
- **Staging and prod URLs** are `.invalid` placeholders until those hosts exist.
- **Orientation**: `sensorLandscape` in the manifest plus `setPreferredOrientations`. Android 16+ ignores orientation
  locks on large screens for target SDK 36+; the outlet's MDM locks rotation.
- **System bars**: `immersiveSticky` (a counter shows the POS only; a swipe brings the bars back). Android shows its
  one-time "Viewing full screen" hint on first start.
- **Fonts**: Urbanist from google/fonts' variable font (commit `69409947a524cb5c9fdc3977270e8bcb3a95a498`, sha256
  `748362d51eb276840e9f0023cd2d98299bf709a95fb3a5ae4ffcb624c638ebb9`), instanced to static 400/500/600/700/800 with
  fontTools (`varLib.instancer --update-name-table`); static files render the same on every Android version. The
  prototype's own embedded font is a 27 KB subset, not used. Chinese falls back to the system CJK font; goldens are
  English only.
- **Languages**: EN is the template ARB, copied from the prototype. Every MS and ZH string carries
  `"x-review": "needs a native speaker's review"` and each file a `@@x-review` note. Default language EN.
- **Clock format**: English "2:31 pm" (the prototype's lower case); MS and ZH the locale's own short time (ZH is
  24-hour, "14:31").

## The theme's tokens and their sources

The prototype's CSS (extracted to the session scratchpad) has several `:root` blocks; the last one wins. Sources: the
v4 `:root` (CSS line ~864), the later `:root` at ~1676 (the `--k-*` lines and tonal), the first `:root` (`--bad-fill`),
the rules named below, and the designer's summary for amber and crimson.

| Token (`PosTokens`) | Value | Source |
| --- | --- | --- |
| text xs / sm / md / lg / xl | 14 / 16 / 18 / 28 / 44; w600 floor, lg and xl w800 | `--t-xs`…`--t-xl`; POS weight floor 600 (CSS ~541) |
| buttons sm / md / lg | 40 / 48 / 56 | `--b-sm/md/lg`, `.k-btn` |
| space | 4px steps (x1…x6 = 4…24) | the 4px grid in the map |
| accent / ink / soft / line | #3A31D8 / #261FA8 / #EEF0FF / #C5CBFF | `--accent*` |
| accent hover / pressed / keycap lip | #433AE3 / #2E26BA / #1D158A | `.k-btn.pri:hover/:active`, the commit keycap |
| ink / muted / subtle | #0F172A / #334155 / #4B5565 | `--ink`, `--ink2`, `--ink3` |
| background (pool) | #E5E9F1 | `--pool` |
| tonal / line / line strong / line soft | #ECEFF6 / #DCE2EE / #C5CDDF / #EDF0F6 | `--k-tonal`, `--k-line*` |
| dialog footer line / top bar edge | #EAEEF5 / #CBD3E2 | `sh()` footer, `.k-dock.top` |
| positive / soft / fill | #066B49 / #DEF7EE / #0FB07A | `--ok`, `--ok-bg`, `--ok-fill` |
| attention ink / soft / line / dot | #92400E / #FFFBEB / #F3CF7A / #F59E0B | `--warn`, `--warn-bg`, `--k-warn-line`, toast dot; amber #B45309 from the summary |
| danger / fill / soft / line / dot | #BE123C (summary), #B01238 (`--bad`) / #E11D48 / #FFF5F7 / #F2B8C6 / #F43F5E | crimson from the summary, `--bad-fill`, `--k-bad-soft/line`, badges |
| navy / deep / raised | #161C30 / #0E1322 / #1C253B | `--slate` (rail, toast, offline banner), dual rail outer, sub-rail |
| on navy / muted / bright / positive / danger | #CBD5E1 / #94A3B8 / #E2E8F0 / #34D399 / #FDA4AF | `.k-lnav` and its status |
| slate scale | Tailwind slate 50–900 | the prototype's slate references |
| scrim | rgba(17,24,39,.46) | the dialog backdrop |
| radii chip / small / card / rail / dialog / sheet | 8 / 10 / 12 / 16 / 18 / 20 | `.k-btn.sm`, `.k-btn`, `.k-lnav`, `sh()`, the wide sheet |
| sizes top bar / rail / banner / avatar | 62 / 88 / 48 / 28 | `.k-dock.top`, `.k-lnav`, `.banner.k-ban`, the staff chip |
| motion press / release | 45 ms cubic(.4,0,.2,1) / 160 ms cubic(.22,1.4,.36,1) | the keycap rules |
| toast duration | 2.6 s, 5 s with an action | `toast()` in the script |

Raw values live in `PosColors`; widgets read roles from `PosTokens.of(context)` only.

## Folder layout

See the README's "Layout". Features: `shell` (frame, top bar, rail, banner, connection), `lock`, `tables`, `order`
(Takeaway and the Order screen), `orders`, `cash_setup`; each with `domain/`, `data/`, `ui/` (`.gitkeep` where empty).

## What T2–T5 build on

- **T2 (API client)**: `terminalDioProvider` (`createTerminalDio`): base URL `<origin>/api/terminal/v1/`,
  Genie-Request-Id (UUIDv7, kept on retries), every failure an `ApiFailure` (`ApiProblem` with `status, code, title,
  detail, requestId, errors`; `ApiUnreachable`; `ApiBadResponse`). The generated client takes this `Dio`; `apiCall`
  wraps a call. A device token interceptor goes into `createTerminalDio`.
- **T3 (lock, PIN)**: replace `LockPage` and `signedInStaffProvider` (null today); the staff chip and the rail avatar
  appear as soon as it returns someone. Training's start (manager PIN) calls `trainingModeProvider.notifier.start()`.
- **T4 (sync)**: feed `pendingSyncCountProvider`; replace or feed `ConnectionMonitor` with the sync status (the banner
  and the statuses read `connectionMonitorProvider`'s `ConnectionStatus`). Drift needs build_runner, already set up.
- **T5 (Order screen)**: `TakeawayPage` in `features/order/ui`; `PosButton` (keycap, sizes, variants), toasts
  (`toastsProvider.show`, `ToastAction.undo`), `showPosDialog` / `PosDialog` / `showPosSheet`, `KeyboardLift`.
- **Hiding the navigation** (checkout T6, split bill T10): add the route's name to `routesWithoutNav` in
  `lib/app/router.dart`; the banner stays.
- **Tests**: `pumpPosApp` (fixed clock, fake connection, in-memory settings, overrides for staff, badge, pending) and
  the golden harness (`flutter_test_config.dart` loads every font; `_golden` turns shadows on).

## Left for later

- Cash & Setup's dual rail in the side layout (`j05`), and everything else of Cash & Setup (T7).
- Release signing, real staging and prod hosts, and confirming the application ID.
- MS and ZH need a native speaker's review.
- Goldens are macOS-made; a Linux CI needs its own or a tolerance.
- Text in the goldens looks a touch heavier than in the prototype's screenshots at the same CSS weights (browser vs
  Skia rendering); worth a look on a real tablet.
