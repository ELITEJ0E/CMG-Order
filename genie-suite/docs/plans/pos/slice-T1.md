# Slice T1: the Android app's skeleton

*The map for T1's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, creating `apps/pos-terminal`. Plan: [plan.md](./plan.md), "The app" table (stack, layers, look, languages, builds) and the T1 row. Read first:*
- *the inventory's §1 (shell and navigation), §3 (toasts, dialogs and their widths), §4.17 (training and offline), §6 (design tokens): `prototype-inventory.md`;*
- *the screens `reference/screens/j01`–`j06` and `h01`–`h03` (PNG, 1280×800). Look at them;*
- *`apps/pos/README.md`, for the backend you'll call (`GET /api/terminal/v1/time` only, in this slice).*

*Keep notes in `notes-T1.md`.*

## The machine

- Flutter through FVM: `fvm` is installed, with `stable` = Flutter 3.50.2 (Android compile and target SDK 36, minimum 24 by default).
- The Android SDK is at `~/Library/Android/sdk`, platform 37.0, and `fvm flutter doctor` is green.
- An emulator `pos_tablet` exists: Medium Tablet, 2560×1600 at 320 dpi = 1280×800 logical pixels, API 37 arm64, Google Play.

## Build

- **The project.**
  - `apps/pos-terminal`: `fvm flutter create --platforms=android`, with `.fvmrc` pinning 3.50.2. Landscape only.
  - An application ID and package name you pick. Use a neutral placeholder such as `app.genie.pos.terminal`, recorded in the notes as "to confirm before the first release": it can't change once tablets are enrolled.
  - Not in the pnpm workspace. The repo's `.gitignore` or the app's own covers `build/`, `.dart_tool/`, `.fvm/flutter_sdk`, `android/local.properties` and keystores.
  - Strict analysis: `flutter_lints` or `very_good_analysis` with `strict-casts` and `strict-raw-types`; pick one and record why.
- **Flavours** `dev`, `staging`, `prod`: Android product flavours with their own application-ID suffix and app name, and the backend's base URL from `--dart-define-from-file=config/<flavour>.json`.
  - dev defaults to `http://10.0.2.2:8004`, with a documented override for `adb reverse` (`http://localhost:8004`).
  - Cleartext HTTP is allowed only in the dev flavour's debug build (a network security config), never in staging or prod.
- **Layers**, as the plan's table: `lib/` by feature (`shell`, `lock`, `tables`, `order`, `orders`, `cash_setup`; most are empty placeholders now), each with `domain`, `data` and `ui`. Plus:
  - `lib/core/`: theme, l10n, network, config;
  - Riverpod (with code generation or not: decide and record);
  - `go_router`;
  - dio, with a request ID header (`Genie-Request-Id`, which the backend echoes) and problem+json errors parsed into a typed `ApiProblem {status, code, title, detail}`.
- **The theme**, from the prototype's tokens, as a `ThemeData` plus a `ThemeExtension` (`PosTokens`):
  - type 14/16/18/28/44; buttons 40/48/56; the 4px grid;
  - indigo `#3A31D8`, emerald `#066B49`, amber `#B45309`, crimson `#BE123C`/`#E11D48`, the slate scale, the dark navy;
  - keycap motion 45ms press, 160ms spring release.
  
  Take the exact slate and navy values from the prototype's CSS: extract the `<style>` and `<script>` of `docs/plans/pos/reference/*.html` to the session scratchpad with a script, and never read the 1.8MB file whole.
- **Urbanist**, bundled as asset fonts (OFL). Extract it from the prototype's embedded data URI, or fetch the TTFs from github.com/google/fonts (`ofl/urbanist`), with its `OFL.txt`.
- **Lucide icons:** a maintained Flutter Lucide package. Check that it's current and record the choice.
- **The shell:**
  - **Tier 1, the top bar:** Tables, Takeaway, Orders with a count badge, Cash & Setup. On the right: the Online/Offline status, the clock, the staff chip and Lock. Match `j06`.
  - **The side rail:** the 88px dark alternate, matching `j01`–`j05`, switched in a setting (Counter & modes, later). **Top bar is the default**: it is the brief's and the code's default, and most of the prototype's screens show it. Record the inventory's Q24 and this call.
  - **Hidden nav** on screens that hide it (later: checkout, split, lock).
  - **Placeholder screens** for each tab: a title, and nothing that pretends to work.
  - **The offline banner** (`h02`, `h03`): online means the last `GET /time` within a short interval succeeded, polled while the app is in front. Record the interval. The real sync status comes in T4.
  - **The training banner** (`h01`): a stub flag only.
- **Toasts** (with an optional Undo action and a timeout), and a **dialog scaffold**:
  - the prototype's fixed widths (§6);
  - a **keyboard lift**, so a dialog with a text field moves up when the soft keyboard opens and never sits under it;
  - full-height sheets where the prototype uses them.
- **Languages:** EN, MS and ZH through `flutter_localizations` and ARB files, for every string in the shell.
  - The prototype is English. The MS and ZH strings are yours, marked in the ARB `@` metadata as needing a native speaker's review.
  - A language setting in the placeholder Cash & Setup screen is enough to switch.
- **Goldens:** a harness that renders a widget at 1280×800 with Urbanist loaded (real text, not the test font). One golden per shell state: top bar, side rail, offline banner, training banner, a toast, a dialog. Our own goldens, made with `--update-goldens`; comparing with the prototype is the verifier's job.
- **`apps/pos-terminal/README.md`:**
  - local dev (FVM, the emulator, running the backend with `bin/dev pos`, `adb reverse` for a USB tablet, each flavour's run and build command);
  - the tests (unit, widget, golden);
  - how the app is laid out.

## Checks before handing back

- `fvm flutter analyze` is clean; `fvm flutter test` passes; `fvm flutter build apk --flavor dev --debug` builds.
- **On the emulator.** Start it headless (`~/Library/Android/sdk/emulator/emulator -avd pos_tablet -no-window -no-audio &`), install and run the dev build, and take screenshots with `adb exec-out screencap -p > <file>`. Save them in `docs/plans/pos/screens-T1/`: the top bar, the side rail, and the offline banner (the backend isn't running, so offline is what you'll see).
  - Stop the emulator you started (`adb -s <serial> emu kill`) before handing back.
  - Don't start the backend or touch the shared dev stack.
- `git status` lists only `apps/pos-terminal/**`, `docs/plans/pos/notes-T1.md`, `docs/plans/pos/screens-T1/`, and the repo `.gitignore` if you changed it.
- Another worker is building payments in `apps/pos` at the same time: don't touch `apps/pos`, or `docs/plans/pos/plan.md`.
