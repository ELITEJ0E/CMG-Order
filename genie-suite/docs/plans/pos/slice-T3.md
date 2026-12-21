# Slice T3: pairing, the lock screen, PIN sign-in and manager approval

*The map for T3's worker. Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos-terminal`. Plan: [plan.md](./plan.md), "The app" and the T3 row. Read first:*
- *`notes-T1.md`, above all "What T2–T5 build on": `terminalDioProvider`, `ApiFailure`, `signedInStaffProvider`, `LockPage`, the dialogs and toasts;*
- *`notes-T2.md` (`Pin`, `PinHash.check`: run it off the UI isolate; `Role`, `Permission`);*
- *`notes-B3b.md` ("Terminal API": `POST devices/pair`, `GET device`, `GET staff` with its ETag, `PUT staff/{staff}/pin`; the security notes; the dev PINs);*
- *the B5 change in `notes-B5.md`: one active device per counter, and `counter_has_device`.*

*Keep notes in `notes-T3.md`.*

## Goal

A tablet is paired once with a code from the Back Office. After that, staff pick themselves on the lock screen and sign in with their 6-digit PIN, offline included. Gated actions ask for a manager's PIN in the approval dialog that later slices reuse.

The prototype:
- inventory §4.1, §4.11;
- screens `a01`–`a08` and `g15`–`g18` in `reference/screens/`. Look at each.

## Build

- **The API client:** a Dart client generated from `apps/pos/resources/contracts/terminal/openapi.json`, taking T1's `Dio`.
  - Pick the generator (it must handle the document's problem responses and nullable fields; check what's maintained), and record the choice.
  - Generate into a package or folder the app owns. A test or script fails when the generated client is older than the pinned document.
  - A device-token interceptor: the token goes into `flutter_secure_storage` (Android Keystore) and onto every request but `devices/pair` and `time`.
  - A 401 `invalid_device_token` means the device was revoked: clear the token and the local data, and go back to pairing.
- **The local store, started here:** drift (SQLite), schema version 1, with the device (identity, outlet, counter, last numbers from `GET device`) and the staff (from `GET staff`, with the ETag kept for `If-None-Match`).
  - A migration strategy from the start, since T4 adds the catalogue, orders and the outbox.
  - Staff refresh on start and every few minutes while online.
  - The PIN hashes live only here and in memory.
- **Pairing**, the screen before anything else on an unpaired tablet:
  - enter the 8-character code (as `pairing_code_invalid`'s message and the code's alphabet in notes-B3b);
  - pair with an `Idempotency-Key` kept across retries;
  - show the outlet and counter it paired as.
  
  The prototype has no pairing screen: design it from the lock screen's look (its brand panel and card) and record that it's ours. Errors read as the problem's `code`, mapped to EN, MS and ZH strings: `counter_has_device` says to revoke the old tablet in the Back Office first.
- **The lock screen** (`a01`, `a06` offline, `a07` store closed):
  - the outlet, the clock, the connection;
  - the staff list from the local store;
  - the KPIs as placeholders until their data exists (record which slice feeds each);
  - `a02` (previous day not closed) and `a08` (open the business day) as states driven by a provider that B7's data will feed later. Build the screens, with a stub source.
- **PIN sign-in** (`a03`, `a04`):
  - pick a staff member, then the keypad (T1's `PosButton` keycaps);
  - the check runs `PinHash.check` through `Isolate.run`, with a short pressed state while it runs;
  - three wrong PINs lock the keypad until another person is picked (notes-B3b, the prototype's rule).
  
  `signedInStaffProvider` returns the staff member. Lock (the top bar's and the rail's) clears it.
- **The staff chip menu** (`g15`): switch staff (back to the lock screen's picker), change PIN (`PUT staff/{staff}/pin`, online only, with its errors: `pin_incorrect` with `tries_left`, `pin_change_locked` with `Retry-After`, the weak-PIN rules from `pos_rules` checked first), Lock.
  - **Clock in and out** (`a05`) need the sync outbox (T4) and B7's commands: show the entry, disabled with a note, or leave it out. Record which.
- **Manager approval** (`g16`–`g18`): a reusable `requestApproval(context, permission, {reasons})` returning the approver (staff ID) or null. The layout follows `g16`–`g18`:
  - the reason step;
  - the managers who hold the permission (`Role.can`);
  - the PIN pad;
  - the 848px width.
  
  It runs entirely offline. Nothing calls it in T3 except a debug entry: training mode's start, with `start_training_mode`.
- **Strings** in EN, MS and ZH; MS and ZH marked for review as in T1.

## Tests

- **Widget tests:** pairing (success, invalid code, `counter_has_device`); the lock list; a PIN right, wrong, and locked after three; switching staff; approval with and without a reason step, a non-manager not offered.
- **A client test against a stubbed `Dio`** for each endpoint T3 uses, including 304 on staff.
- **A test** that a revoked token returns to pairing and clears the store.
- **Goldens at 1280×800** for `a01`, `a03`, `a04`, `a06`, `g15`, `g16`, `g17` and pairing.

## On the emulator, against the real backend

The dev database has no POS tables yet: the user hasn't agreed to migrate the shared Postgres. Don't migrate it or start the shared stack. Instead:
- Run this worktree's backend on its **test database**, on a spare port:

  ```
  cd apps/pos
  APP_ENV=testing DB_DATABASE=genie_pos_testing_pos php artisan migrate:fresh --force
  … pos:demo …
  php artisan serve --port=8799
  ```

  Pick the env the README's export instructions use. Point a throwaway dev config at `http://10.0.2.2:8799`. Check the test database's name with `bin/test-databases list`. Stop the server when done.
- Pair with `pos:pairing-code`, sign in as Faizal (`098098`), and save screenshots to `docs/plans/pos/screens-T3/`: pairing, `a01`, `a03`, `a04`, `g16`.
- Start `pos_tablet` headless and stop the emulator you started, as in T1.

## Checks before handing back

- `fvm flutter analyze` is clean; `fvm flutter test` passes (the app and `pos_rules`); the dev debug APK builds.
- `git status` lists only `apps/pos-terminal/**`, `docs/plans/pos/notes-T3.md` and `docs/plans/pos/screens-T3/`.
- B7 is being built in `apps/pos` at the same time: don't edit it (running its server on the test database, as above, is fine), or `docs/plans/pos/plan.md`.
