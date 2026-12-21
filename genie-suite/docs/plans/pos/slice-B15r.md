# Slice B15r: practice orders stay on the tablet

*The map for B15r's worker, a rework of B15 (1cd1cdff). Work in `/Users/bx.chiew/dev/work/genie-suite-pos`, `apps/pos`, plus one new folder of case files under `apps/pos-terminal/packages/pos_rules/test/practice/` (Contracts). Built **after B14a commits**: B14a is changing `OrderReducer`, `CdpOutbox`, `DatabaseContext`, `ChangeFeed`, `CommandProcessor`, `FeedPageResource`, `routes/console.php`, `SyncCases`, `CaseContext` and every case file, so the line numbers below are B14a's working tree as of 2026-12-14 and will shift: find each place by the method or the text quoted, not the number. Read first:*
- *the plan's Log, the line "Decided by the user (2026-12-14, second round)"; [slice-B15.md](./slice-B15.md) (the calls this reverses) and [notes-B15.md](./notes-B15.md) (every file and contract B15 changed: "Signatures and places", "Contract changes");*
- *ADR-050: Decision 3 (one reducer, two copies), 5 (refuse only what cannot be applied), 7 (the feed), the Conflicts line "Training is a device's own session", the Consequences line on keeping every command;*
- *`apps/pos/resources/contracts/sync/README.md` (the Training section, the codes, the context keys, the case file table), `resources/contracts/receipts/README.md`;*
- *`git show 1cd1cdff --stat` for the full list; `notes-B14a.md` (what B14a added on training: `TaxInvoiceRequested` in the training refusal, a case in `tax-invoices.json`).*

*Keep notes in `notes-B15r.md`. After a compaction, read your notes and this map before any code.*

## Goal

The user (2026-12-14): "practice orders should live in POS app only, and is able to be cleared." B15 built the opposite: a server-side training ledger. B15r takes the practice orders off the server and keeps what is left of training there: the **training session** (who trained, at which counter, when, on whose approval) and the **mode** it puts the device in. After B15r the server never holds a practice order, refuses any command that names one, and has no code that handles one. The rules of a practice order still exist, but only on the tablet. Their cases move to `pos_rules`, and T16 builds them with the clearing.

## What stays, what goes

| B15 built | After B15r |
|---|---|
| `TrainingStarted` / `TrainingEnded`, `TrainingReducer`, `training_sessions`, `devices.training_session_id`, `Terminal::$trainingSessionId`, the three session codes | **Stay** (call 1) |
| A device in training touches no real order, drawer or business day (`training_mode`, both copies); a clock-in is accepted | **Stays** (call 3) |
| `RefuseInTraining` on close, floor, 86, lease, member lookup and sign-up | **Stays** (call 4) |
| `training_session_id` on `OrderOpened` and on the order document; `training` on the receipt document | **Stay in the schemas**: the tablet's documents carry them. On the server they are always null and false (call 5) |
| `training_orders`, `TrainingOrder`, `OrderStore`'s training routing, its prune | **Go** |
| `changes.visible_to_device_id`, the per-device feed and snapshot, short pages | **Go**: a session goes on the outlet feed for every device (call 6) |
| The reducer's practice rules (TR- series, no drawer, no day or table flags, no member, e-receipt or tax invoice, another device's training order) | **Go from PHP**. They live in `pos_rules` alone (call 7) |
| `ReceiptDocument`'s `url` null for training, `PosEvents`' throw, `CdpOutbox`'s guard, the pipeline's docblock | **Go**. One tripwire is left, in `OrderStore::save` (call 8) |
| Admin: the session list with order counts, and a session with its orders | **The list stays without the counts; the show goes** (call 9) |
| `training-orders.json`, and the training cases in `merge.json`, `tax-invoices.json`, `receipts.json` | **Split**: the server-run refusals go to a new `training-mode.json`, and the practice cases move to `pos_rules` (call 7) |

## Calls already made (with why)

1. **The server keeps the training sessions.** They are not orders. They are the only trace that a counter rang practice, they record the manager's `start_training_mode` approval (flagged `approval_missing` when it is missing, ADR-050's rule), and the server needs the device's mode to refuse its real commands while it trains (call 3). The user allowed for this ("training sessions may still be recorded on the server for the manager's approval"). The session carries no count or total of what was rung. Practice lives on the tablet, and a device-reported count of practice sales is no audit of a real sale hidden among them. Sessions are kept for good, as B15 had it.
2. **The server refuses an order command that names a training session: `training_mode`, from any device.** Only `OrderOpened` can name one (`training_session_id`). Any later command on a practice order names an order the server never stored, so it is `order_not_found` with no new code. Why refuse, and why this code:
   - ADR-050 refuses what cannot be applied. The server has nowhere to keep a practice order, and taking it as a real order would count practice as sales, the one outcome training exists to prevent. So it is refused, not flagged.
   - `training_mode` already means "practice and real records never mix", and the tablet already handles it.
   - The field stays in the shared schema (call 5), so the payload is well formed and the refusal is about mode, not shape. A new code would be one more code for a command the app never sends. Treating the field as malformed would mean dropping it from the shared schema the tablet's reducer reads.
   - Detail: "Practice orders stay on the tablet: the server takes no training order."
3. **A device in training still touches nothing real, on both copies.** The server keeps refusing `training_mode` for a real order's command, `OrderOpened` without a session, a merge with a real order, drawer commands and `BusinessDayOpened` from a device whose session is open. A clock-in or clock-out is still accepted. The tablet's reducer refuses the same commands locally, so it never queues one, and the server's refusal is the same rule run on the second copy. These cases stay shared.
4. **`RefuseInTraining` stays.** The server still knows the device's mode. Closing the day, `PUT /floor`, `PUT /availability/{item}`, a table's lease and a member signed up are real effects, and none of them belongs to practice. It is a backstop: the app hides these actions in training. The server learns of a session only when `TrainingStarted` syncs, which is good enough for a backstop.
5. **`training_session_id` stays on the order document and on `OrderOpened`, and `training` stays on the receipt document. The schemas are shared.** The tablet keeps practice and real orders in one document shape, and the practice cases in `pos_rules` are validated against the shared `order.schema.json` and `receipt.schema.json`. So when the backend later changes the order document's shape, the practice cases fail at once on the Dart side instead of drifting. On the server the field is always null and `training` always false; the schemas say so. Dropping the field would mean un-widening every case file (B14a and B4b widen them too), a migration over `orders.document` and `changes.document`, and a second, device-only schema. The `display_number` pattern keeps its optional `TR-` lead, for the tablet's documents.
6. **A training session goes on the outlet's feed for every device, like a clock entry.** The snapshot holds the outlet's open sessions. `changes.visible_to_device_id`, the per-device filter, the per-device snapshot and the short pages all go. Why:
   - With practice orders gone, nothing on the feed needs hiding. Seeing that counter 1 is in training is harmless, and maybe useful.
   - ADR-050's rule "every accepted command appends its record to the outlet's feed, and every device reads every change" holds again with no exception.
   - The training tablet's record store gets the echo and snapshot it expects. Without its open session in a snapshot, a tablet that re-snapshots (a cursor expired, a re-sync) would drop its own session and leave training mode while the server still applies its commands in training.
   - Considered: keeping sessions off the feed (the tablet holds its own). The record store would then delete the session at the next snapshot, and ADR-050's rule would gain an exception.
7. **The practice-order rules leave PHP, and their cases move under `apps/pos-terminal/packages/pos_rules/test/practice/cases/`.** Why:
   - The server never applies a practice order. Any PHP code for one is dead code that every later backend slice must keep in mind: B14a has already had to add `TaxInvoiceRequested` to the training refusal, and B4b plans a training case and a `training_orders` backfill. That is the "filter in every slice" cost B15 meant to avoid, now with no runtime use at all.
   - Kept in `apps/pos/resources/contracts` and marked device-only, the cases would sit where backend workers widen every order document by script, but no PHP test could check them and no PHP reducer could generate their expected documents. They would rot unseen.
   - In `pos_rules` they belong to the one implementation that runs them, and their documents are checked against the shared schemas (call 5), so a backend shape change fails them loudly at the next Dart run.
   - The PHP case runner needs no skip mechanism.
   - What PHP keeps of the mode is one check in `assertMode` and the `OrderOpened` refusal. Their cases stay shared.
8. **One tripwire.** `OrderStore::save` throws a `LogicException` for an order with `isTraining()`. Every order the server keeps passes through it, so nothing of practice reaches `orders`, the feed, the CDP, the pipeline, the e-receipt page or tax invoices. The throws in `PosEvents::order()` and the guard in `CdpOutbox::record` go. Both had become redundant copies of the reducer's refusal.
9. **The admin read keeps the session list, without the counts.** `orders`, `sold` and `open_orders` come off each list item. `GET outlets/{outlet}/training-sessions/{session}` goes: its only content beyond a list item was the session's orders. The list item already has every field of the session.
10. **Practice clearing is the tablet's (T16).** The tablet deletes practice orders 30 days after they were opened (the user's 30 days, now applied to the tablet). It drops a session's open and held practice orders at End training, since they can no longer be finished. It keeps the rest until someone clears them. A Clear action in Counter & modes deletes every practice order on the tablet; who may use it is the decision below. It is offered only while no session is open, so no order is cleared from under a trainee mid-payment. Nothing about clearing reaches the server. Considered: clearing everything at End training. That is simpler, but it leaves nothing for a trainer to review and makes the user's "able to be cleared" pointless.

## Domain (pure PHP, `App\Domain`)

**`App\Domain\Order\OrderReducer`** (in B14a's working tree):
- Class docblock (≈ 96–101, "Training (B15): …"): rewrite to say that a device in training touches no real order (`training_mode`), and that an `OrderOpened` naming a training session is `training_mode` because practice orders stay on the tablet (B15r).
- `apply()`, the `OrderOpened` branch (≈ 129–134): replace the comparison with the terminal's session by two refusals. A non-null `$command->trainingSessionId` is `training_mode` with call 2's detail. A real `OrderOpened` from a device whose terminal has a session is `training_mode` ("The counter is in training mode: it opens no real order").
- `apply()`, the training-order refusal of member, email or QR receipt and tax invoice commands (≈ 151–152): delete it.
- `open()` (≈ 318–366): delete `$training`. Number with `OrderNumber::format()` and `orderNumbered()` without the flag, and always add `dayClosed` and `tableFlags`, as before B15. Keep `trainingSessionId: $command->trainingSessionId` in the constructor call (always null by now).
- `takePayment()` (≈ 790–791) and `refund()` (≈ 1051–1052): drop the `! $order->isTraining()` conditions. `refund()` may lose the leading `Order $order` parameter B15 added if nothing else reads it.
- `seat()` (≈ 1295) and `move()` (≈ 1345): call `tableFlags` unconditionally again.
- `merge()` (≈ 1197–): keep `assertMode` on both orders and delete the "two of the session" comment.
- `assertMode()` (≈ 1438–1450): delete the first check ("another device's training order is not found"). Keep the second, `$order->trainingSessionId !== $terminal->trainingSessionId` → `training_mode`. Its docblock says that on the server every order is real, so this refuses every order command from a device in training. The expression stays as it is because the Dart copy runs it unchanged, and `merge.json`'s two mode cases rely on it.
- `dayClosed()` (≈ 1458–1461): delete it and call `StaffChecks::dayClosed` directly in `cancel`, `void`, `takePayment`, `complete` and `refund`, as before B15.
- **`OrderNumber::training()`** (21–28): delete. **`OrderContext::orderNumbered`** (40–42) and its implementations: drop the `$training` parameter and the docblock sentences on training (46, 54–55).
- **`Order`** (37–40 docblock, 96, 113–117): keep `$trainingSessionId` and `isTraining()`, and say the field is the tablet's, always null on the server (B15r).
- **`OrderOpened`** (15–17 docblock, 31, 47): keep reading the field and update the docblock.
- **`ReceiptDocument::of`**: keep `'training' => $order->isTraining()` (75; always false on the server) and change its comment. Line 143 becomes `$token === null ? null : …`. Rewrite the docblock sentence (40).
- **`PosEvents::order()`** (72–74): delete the training throw.
- **`RejectionCode::TrainingMode`** (117–121, 170): docblock and message: "The counter is in training mode, or the command names a training session: practice orders stay on the tablet, and practice and real records never mix."
- Unchanged: `TrainingReducer`, `TrainingSession`, `TrainingDocument`, the training commands, `DrawerReducer::apply` (50–52) and `BusinessDayReducer::open` (37–39), whose refusals stay.

## Storage

Migration **`2026_12_10_0000NN_keep_practice_orders_on_the_tablet.php`**. NN is the next free number at build time: 000016 is B14a's, and B4b takes 000017 if it is built first. 000015 stays as committed.
- `up()`:
  1. Delete the `commands` rows whose `order_id` or `source_order_id` is in `training_orders` (B15's `TrainingOrder::pruning()` did the same).
  2. Delete the `changes` rows with `record_type = 'order'` and `visible_to_device_id` not null: the practice orders' changes. Training sessions' changes stay and are read by every device from now on.
  3. Drop the foreign key and the column `changes.visible_to_device_id`.
  4. Drop `training_orders`.

  The docblock says why (the user's decision) and what step 2 does: it leaves gaps in an outlet's change numbers, so a device whose cursor is behind one gets `cursor_expired` and takes a snapshot. That is acceptable: no device in the field has rung practice, and on the dev stack only if 000015 has been run there and an order was rung.
- `down()`: recreates `training_orders` and the column with its key, empty, exactly as 000015 defined them. No data is restored.
- `orders.document` and `changes.document` keep `training_session_id` (000015's backfill stands; call 5).

Models: delete `App\Models\TrainingOrder`. Take `visible_to_device_id` out of `Change`'s docblock (13, 23). `Device` (27) keeps `training_session_id`, with its docblock now naming the mode only.

## The sync path

- **`OrderStore`**: in `lockForUpdate()` (≈ 35–41), drop the fallback to `training_orders` and the docblock sentence. In `save()` (≈ 54–56), replace the routing with the tripwire, `if ($order->isTraining()) throw new LogicException("Order {$order->id} is a training order: practice orders stay on the tablet (B15r).")`. Delete `saveTraining()` (≈ 150–170), the import (21) and the class docblock sentence (25–26).
- **`CommandProcessor`** (B14a's working tree):
  - Class docblock (≈ 77–79): a training session is the device's mode, on its row, and its changes go on the outlet's feed like any other.
  - `order()` (≈ 215–217, 238–239): delete `$training`. `enterDay` and `openedDay` run as before B15. A refused `OrderOpened` has only share-locked the day, which is harmless. `markIfClosed` stays as is.
  - `merged()` (≈ 280): the `append` loses its `visibleTo` argument.
  - `training()` (≈ 353–370): `append` without `$after->deviceId`, so the change nudges the outlet like any other. Rewrite the docblock.
  - Delete `visibleTo()` (≈ 373–377).
- **`ChangeFeed`** (B14a's working tree):
  - Class docblock (≈ 30–33): delete the training paragraph.
  - `append()` (≈ 56–85): drop `?string $visibleTo` and the column, and always call `notifier->mark`.
  - `snapshot(Outlet $outlet)` (≈ 96–160) goes back to one argument. Delete the device's session and training orders. Add the outlet's **open training sessions** (`TrainingSession` where `outlet_id` matches and `ended_at` is null, ordered by `started_at`, `id`) as `TRAINING_SESSION` changes after the clock entries, and say so in the docblock.
  - `after(Cursor, int $limit)` (≈ 163–195): drop `$deviceId`, the selected column and the filter. Delete the `TrainingOrder` import.
- **`SyncController::changes`** (≈ 63–100): `snapshot($outlet)` and `after($cursor, $limit)`. In the docblock, delete "for a device in training mode, also its open training session …", "Another device's training changes are skipped …" and "a page may hold fewer changes …". Add the outlet's open training sessions to the snapshot's list.
- **`FeedPageResource`** (≈ 25–40): `training_session` stays in `type`. In the snapshot sentence, replace "for a device in training, its open training session and that session's live training orders. A training session's or training order's change reaches its own device only." with "and its open training sessions".
- **`DatabaseContext`** (≈ 42–44 docblock, 145–150): `orderNumbered()` reads `Order::query()` only. Delete the `TrainingOrder` import (32) and the sentence on training orders. `terminal()` (61) is unchanged.
- **`CdpOutbox::record`** (33–34): delete the comment and `$after->isTraining() ||`.
- **`PipelineReads`** (≈ 52–55): rewrite the docblock: practice orders never reach the server (B15r).
- **`TrainingStore`**: unchanged. It has no order routing; that was in `OrderStore`.
- **`routes/console.php`** (11, 21–24): take `TrainingOrder::class` out of the `PruneCommand` list and its clause out of the comment. B14a adds `TaxInvoice` and `EinvoiceOutboxRow` to the same line, so edit it as it stands after B14a.

## Online guard

`RefuseInTraining` and its six routes stay (call 4). Its docblock: "(B15; kept in B15r: the server still knows the device's mode)". Nothing else changes.

## Admin read

- `routes/admin.php` (80): delete the `show` route.
- `App\Http\Admin\TrainingSessionController`: delete `show()` (≈ 56–72). In `index()`'s docblock and `@response`, delete `orders`, `sold` and `open_orders`.
- `App\Training\TrainingSessions`: delete `SOLD` (28), `find()` (65–68) and `detail()` (70–88), the count query in `items()` (≈ 102–112) and the three keys (126–128), plus the `TrainingOrder` and `OrderStatus` imports. The docblock (18–21) becomes "who trained, at which counter, on whose approval, when". The list is still filtered by `from` and `to`, paged by keyset, and tells whether the device is revoked.

## What each consumer does with training after B15r

| Consumer | Training session | Practice order |
|---|---|---|
| Sync commands | Applied, flagged when unapproved | `OrderOpened` with a session: `training_mode`; any later command: `order_not_found` |
| Outlet feed, snapshot | On every device's feed; open sessions in the snapshot | Never there |
| Orders, payments, reports, Z-reports, end of day, history, floor, Queue | — | Never there (nothing to filter: the tripwire guards the one write path) |
| CDP, pipeline, e-receipts, tax invoices | Never | Never (by construction; no guards) |
| Admin | The list (who, when, approval, device, counter) | Nothing |
| A device in training's real commands | Refused `training_mode` (orders, drawer, day); clock accepted | — |
| Online calls from a device in training | 409 `training_mode` (`RefuseInTraining`) | — |
| Retention | Kept for good | The tablet's 30 days (T16) |

## Contracts

`resources/contracts/sync/`:
- **`cases/training-orders.json`** is split, then deleted:
  - **Stay on the server**, in a new **`cases/training-mode.json`** (`record: order`; "What a device in training may do to orders, and the server's refusal of any training order (B15r)"): case 1 "a payload's session not the device's", case 2 "a real order from a device in training", case 3 "a training order from a device not in training" and case 31 "a device in training touches no real order", all `training_mode` on both copies. Use training-orders.json's context but drop any practice order from `orders[]`. The one rule where the two copies differ, "a training order is refused even in its own session" (the terminal in session S, `OrderOpened` naming S: `training_mode` on the server, accepted on the tablet), gets no shared case, since a case holds one answer. The feature test in Tests covers it, and so does the practice case 0 on the Dart side.
  - **Move to `apps/pos-terminal/packages/pos_rules/test/practice/cases/orders.json`**: cases 0, 4–28, 30 and 32, with training-orders.json's `description` (reworded "device-only: practice orders never reach the server") and its `context`. Add `tax-invoices.json` case 15 ("a training order takes no tax invoice"), with that file's context for it.
  - **Drop** case 29 ("another device's training order is not found"): a tablet only ever holds its own practice orders.
- **`cases/merge.json`**: case 16 ("two training orders of the session merged") moves to `pos_rules/test/practice/cases/merge.json`, in merge.json's shape and context. Cases 17 and 18 stay, since `assertMode` refuses them on both copies.
- **`cases/tax-invoices.json`**: case 15 moves, as above.
- `cases/drawer.json` 25–26, `day.json` 11, `clock.json` 12 and **`cases/training.json`** stay unchanged.
- `receipts/cases/receipts.json` case 11 ("a training order's receipt") moves to `pos_rules/test/practice/cases/receipts.json`. Every other `expected` keeps `"training": false`.
- The moved files are data only. Nothing runs them until T16 (no Dart test scans `test/practice/`). Their documents keep the shape as at B14a's commit: T16 brings them up to date (B4b's `provider_name`, anything later), and validating them against the shared schemas tells T16 what is missing.
- **Schemas** (descriptions only, no shape change):
  - `commands/OrderOpened.schema.json` (5, 44–53): "the tablet's practice orders name the device's open session; the server refuses any that does (`training_mode`): practice orders stay on the tablet (B15r)".
  - `order.schema.json` (78, 446–455): `training_session_id` is "the training session a practice order was rung in, on the tablet only (B15r); null on every document the server holds or sends". In `display_number`, "TR-… on the tablet's practice orders only".
  - `receipts/receipt.schema.json` (62–64, 399): `training` is "true only for a practice order's receipt, built and printed on the tablet; false from the server".
- **`sync/README.md`**:
  - Intro (8–10): keep `training_session`.
  - `OrderOpened`'s row (56).
  - The codes: `order_not_found` (220) loses ", as does another device's training order". `training_mode` (270) becomes "a real order's command, a real `OrderOpened`, a drawer command or `BusinessDayOpened` from a device in training; any `OrderOpened` naming a training session (practice orders stay on the tablet, B15r)".
  - **The Training section** (337–363), rewritten. Keep the session paragraph. "Training orders", "Its own numbers", "No money, no day, no table", "No member, no e-receipt, no tax invoice" and "Seen by its device only" become two bullets: **Practice orders never reach the server** (the tablet applies them with its own copy of the reducer and keeps and clears them itself; the rules and cases are in `pos_rules/test/practice/`; the server refuses any `OrderOpened` naming a session, `training_mode`) and **A device in training touches nothing real** (as now). Then a line saying that sessions go on every device's feed and the snapshot holds the outlet's open ones.
  - Context keys (380–393): `terminal.training_session_id` stays. `orders[].training_session_id` goes from the shared list; it is a practice-case key.
  - The case file table: the `training-orders.json` row (428) becomes the `training-mode.json` row. The `merge.json` row (420) reads "a training with a real order" (without "training orders merged"). If B14a's `tax-invoices.json` row names training, change it too.
- **`receipts/README.md`** (19–21): "`training` is true only on the tablet's practice receipts (printed TRAINING, no `url`), and is always false from the server (B15r)."
- **`pipeline/README.md`** (54–): "Training orders never reach the server (B15r)."
- **`SyncCases`**: in `FILES` (43), `training-orders` becomes `training-mode`. `SCHEMAS` and the training reducer stay.
- **`CaseContext`**: `orderNumbered` (116–120) loses `$training`. `receiptTokenTaken` (173) and `tableTaken` (198) no longer skip training orders. Delete `isTraining()` (217–225). `terminal()` (35) still reads `training_session_id`.
- OpenAPI exports refreshed: **terminal** (the feed's docs) and **admin** (one path gone, three keys gone).

## Tests

- **Unit:** `ReducerCasesTest` and `SyncContractsTest` run the changed files. `ReceiptDocumentTest` runs one case fewer. In `PosEventsTest`, delete "maps no training order …" (≈ 70). `PipelineDocumentsTest` is unchanged.
- **`tests/Feature/Terminal/TrainingTest.php`**, rewritten around what the server still does. Keep the helpers `trainingStarted`, `trainingEnded` and `openWith` / `dineInWith(trainingSessionId:)` in `tests/Pest.php`; they build the refused command.
  - **Rewrite** "a cashier starts training with a manager's approval…" (126): the session row and the device's mode; the session on the **outlet's** feed, read by the training device and by another device alike; ended, the mode is cleared and the ended session is on the feed.
  - **Keep** "a cashier starts training without a manager: applied, flagged approval_missing" (150).
  - **New**: "an OrderOpened naming a training session is training_mode, from the device in it and from a device not in training: no `orders` row, no change on the feed, the device's next sequence taken".
  - **Rewrite** "the training device's snapshot …" (209): every device's snapshot holds the outlet's open sessions and no ended one. From the training device, a real order's command, a real `OrderOpened`, `DrawerOpened` and `BusinessDayOpened` are `training_mode`; a clock-in is accepted.
  - **Rewrite** "nothing of training reaches the CDP …" (226): keep only "the member lookup and sign-up are 409 `training_mode` from a device in training" (`fakeCdp()`).
  - **Rewrite** "a training order holds no table …" (273): keep only "from the training device `PUT /floor`, `PUT /availability/{item}`, the lease and the close are 409; from another device they pass".
  - **Delete** 159 (the ledger), 184 (numbers), 195 (another device cannot see the session; replaced by the first test), 238 (e-receipt), 247 (refund and void), 301 (kitchen), 312 (merge) and 328 (retention).
- **`tests/Feature/Admin/TrainingSessionsTest.php`**: in "the list…" (64), drop the counts. Keep the revoked device (90), the filters (98) and paging (113). Delete "a session with its training orders' documents" (136). Rewrite "another outlet's or Tenant's session is not found…" (148) to isolation of the list only: another Tenant's outlet is 404, and another Tenant reads none.
- **Delete** `PipelineReadTest` "a training sale and its refund are never served…" (≈ 304) and `CdpOutboxTest` "a training sale queues nothing…" (≈ 427).
- **`OrderStore`**: a unit or feature test that `save()` throws for an order with a training session (the tripwire).
- **`SchemaTest`**: keep the 000015 test (≈ 281), but check it still runs with the new migration on top: it may need to roll back B15r's migration first. **New**: B15r's migration on a database holding a practice order, its two commands and its change, a session and its change. Up: the order, its commands and its change are gone, the session and its change stay, and the column and table are gone. Down: the empty table and column are back.
- **`ContractTest`**: the refreshed exports (the admin show path gone).

## For later slices (put in `notes-B15r.md`)

**The Dart catch-up to B15 (pos_rules, after T6), as B15r leaves it.** This replaces notes-B15.md "For later slices" and slice-B15.md's list of the same name.
- **Must:**
  - `training_session_id` on every order document (null) and on `OrderOpened`.
  - `TrainingStarted`, `TrainingEnded` and `TrainingReducer` (checks in notes-B15.md's order), the `training_session` record and document, and the three session codes plus `training_mode`.
  - `terminal.training_session_id` in the context.
  - The mode refusals exactly as PHP has them after B15r: `OrderOpened` with any session is `training_mode` (T16 later accepts the terminal's own); a real `OrderOpened` from a device in training is `training_mode`; `assertMode` runs in `apply` and in `merge`; `BusinessDayReducer`, and the drawer reducer once it is ported, refuse in training.
  - `training` (false) on the receipt document, wherever the Dart side builds one.
  - Run `training.json` and `training-mode.json`. Add the training cases of each file already run (`day.json`; `clock.json`, `drawer.json` and `merge.json` whenever their files are run).
  - The app's record store gains `RecordType.trainingSession` with its stored table, so its `switch`es stay exhaustive. Raise `feedShape`, so every device re-reads a snapshot holding the outlet's open sessions. The device's mode is the stored open session whose `device_id` is its own.
- **No longer:**
  - TR- numbers and the practice rules (no drawer, day or table flags; member, email/QR receipt and tax invoice refused on a practice order; another device's practice order). These are T16's and device-only.
  - `training-orders.json`: it no longer exists.
  - `orders[].training_session_id` in the shared context.
  - "A feed page may be short or empty with `has_more`": pages are full again. Reading on while `has_more` stays right.
  - The record store keeping practice orders.
  - `nextOrderNumber` counting by mode: real numbers read only `storedOrders`, which never holds a practice order.

**T16, training mode in the app** (needs B15r, T6, T7; screens h01, h02, g14):
1. **The practice rules in `pos_rules`**, device-only. Port them from B15's PHP at 1cd1cdff (`OrderReducer`'s training branches, `OrderNumber::training`, `ReceiptDocument`'s `url`, `CaseContext::orderNumbered`'s mode), leaving out "another device's training order is not found". `OrderOpened` accepts a session equal to the terminal's. Run `test/practice/cases/{orders,merge,receipts}.json` with the sync case runner pointed at that folder: bring their documents to the shape of the day, validate them against the shared schemas, and use `orders[].training_session_id` as their context's mode. Add a "Practice orders" paragraph to the pos_rules README: device-only rules, their cases here, and why.
2. **A practice store** apart from the outlet's records: a drift table `practice_orders` (id, `training_session_id`, `counter_id`, `business_date`, `number`, `status`, `opened_at`, document). Practice commands are applied by the reducer with the usual envelope (`command_id`, staff, approval, `occurred_at`) but no device sequence, and never enter the outbox, so they leave no gap. Context: the terminal with its open session, and practice orders for the number series (per counter and business date: the device's open day, else the outlet's today). `replaceSnapshot`, `RecordStore.prune` and `refold` never touch the table.
3. **Start and end.** Counter & modes (g14) and the Order screen's Training mode button use `requestApproval(startTrainingMode)`, then send `TrainingStarted` through the outbox. The banner's End training needs no PIN and sends `TrainingEnded`, then drops the session's open and held practice orders. A refused `TrainingStarted` refolds the session away, so the mode goes off with a toast. Replace T1's stub `trainingModeProvider` and T3's debug row.
4. **In training:**
   - Orders, the floor and the Queue show practice orders only: every one kept on the tablet, newest first; an ended session's are read-only, since the reducer refuses them `training_mode`.
   - Hidden: members, email and QR receipts, the tax invoice, the drawer actions, opening and closing the day, the floor editor, 86 and table leases.
   - No drawer kick and no kitchen ticket (the user's answer). A practice round shows on the tablet's own Queue, marked Training.
   - The receipt prints a TRAINING header and no QR.
   - The Paid card says "Training mode (nothing charged)" and the customer screen "Training mode (nothing is charged)".
   - Card and QR never go to the acquirer (T14).
   - h02's "n orders waiting to sync" counts only the outbox (real commands), never practice orders.
5. **Clearing**, per decision 1: Counter & modes shows "Clear practice orders (n)" when any are kept and no session is open, and it deletes every practice order on the tablet. Automatic: practice orders opened over 30 days ago are deleted at start-up and after each pull. Unpairing or revoking the device wipes the table with the rest of its data.

**T12, T15:** a practice order prints no kitchen ticket and never reaches another device or the kitchen display, since it never leaves the tablet. T12 prints the customer receipt with TRAINING and no QR when `receipt.training` is true.

**For the coordinator:**
- **Order with B4b.** Build B15r before B4b. Then B4b's map drops "A training order is checked the same way, and its flags stay in its document" (slice-B4b.md line 28), the `training_orders.document` backfill (line 51) and the case "a training order with an unknown code" (line 94). If B4b goes first, its training case moves with the rest into `pos_rules/test/practice/cases/orders.json`, and B15r's migration drops `training_orders` whatever B4b wrote to it.
- **notes-B15.md**: add a line at the top of its "For later slices": "Superseded by slice-B15r.md (For later slices): practice orders stay on the tablet." Brief the Dart catch-up worker from slice-B15r.md, not notes-B15.md.
- **ADR-050 lines:**
  - Decision 3, after "hold the PHP and the Android app's Dart copy (`pos_rules`) to the same answers.": add "The tablet's copy also applies practice orders in training mode, which the server never sees (B15r); their rules and cases are the tablet's alone (`pos_rules/test/practice`)."
  - Decision 7: "and from B15 `training_session` (a training change is on its device's feed only)" becomes "and from B15 `training_session` (a device's training session: who trained, when, on whose approval)". In the snapshot's list, after "open drawer sessions and clock entries", add "and training sessions".
  - The Conflicts line "**Training is a device's own session** (B15): …" becomes: "**Training is a device's own session** (B15, B15r): opened by `TrainingStarted` with a manager's `start_training_mode` (applied and flagged without it), ended by `TrainingEnded`, and kept by the server as the record of who trained when. Practice orders never leave the tablet: it applies their commands with its own copy of the reducer, sends none, keeps them apart from the outlet's records and clears them (after 30 days, or by hand). The server refuses an `OrderOpened` naming a training session (`training_mode`). While a session is open the device touches no real order, drawer or business day."
  - Consequences: delete "A training order's commands are deleted with it after 30 days (B15)." Add "A sale rung in training mode never reaches the server: the session (who, when, approved by whom) is all it records of practice (B15r)."
  - Considered options, a new item: "**Practice orders on the server, in their own ledger** (B15, reversed by B15r): an audit of what was rung in training, but the user decided practice stays on the tablet and can be cleared."
- **Plan lines:**
  - The B15 row: "**Training mode.** A device's training session (a manager's approval to start, anyone to end), recorded by the server as who trained when; the device touches nothing real while it lasts. Practice orders stay on the tablet (B15r) | h01".
  - A new row after it: "**B15r** | **Practice orders stay on the tablet** (the user, 2026-12-14): the server keeps training sessions only, refuses any training order, drops `training_orders` and the per-device feed; practice cases move to `pos_rules` | [slice-B15r.md](./slice-B15r.md)".
  - The T16 row: "**Training mode** on the tablet: start (a manager's approval) and end a session, the banner, practice orders applied by `pos_rules` and kept on the tablet only (their own store and number series `TR-T1-0001`, never sent), nothing printed to the kitchen, emailed or sent; cleared by hand and after 30 days | B15r, T6, T7 | h01, h02, g14".
  - "Where to pick up": the Dart catch-up's items as in the list above; the "Open from B11" clause "B15 must keep training orders out of `CdpOutbox::record`" goes; the dev-stack line gains B15r's migration.
  - The Log on commit.

## Not in B15r

- Any Dart code (the catch-up and T16).
- Clearing (T16; decision 1).
- A Back Office screen for sessions (genie-backoffice reads the list).
- Editing 000015: it stays as committed.

## Decisions for the user

**1. Who may clear the practice orders on a tablet?**
- **Options:**
  - **(1)** Anyone signed in, as anyone may end training.
  - **(2)** A manager, or anyone with a manager's approval: the same `start_training_mode` approval that starts training, with no new permission.
- **Recommendation:** (2). Ending training is always safe, but clearing deletes the only trace of what was rung in training, and the server no longer has a copy. A sale hidden as practice is the classic training fraud, so whoever may start training is the one who may wipe it. It costs one approval prompt, which the app already has.
- **If you don't answer:** (2). B15r is built the same under either option; this decides T16 only.

## Checks before handing back

- `composer test` passes in `apps/pos` and `vendor/bin/pint --test` is clean. `ReducerCasesTest`, `SyncContractsTest`, `ReceiptDocumentTest`, `TrainingTest`, `TrainingSessionsTest` and `SchemaTest` pass with only the changes above.
- `git grep -n -i "training_order\|TrainingOrder\|visible_to_device\|visibleTo\|OrderNumber::training" apps/pos` finds only migration 000015 and B15r's own migration.
- `git grep -n "isTraining" apps/pos/app` finds only `Order`, `ReceiptDocument::of` (`training`) and the tripwire in `OrderStore::save`.
- The OpenAPI exports are refreshed (`php artisan scramble:export` for terminal and admin; the pipeline's is unchanged).
- Every case moved from `training-orders.json`, `merge.json`, `tax-invoices.json` and `receipts.json` is in `pos_rules/test/practice/cases/` or listed as dropped (case 29) in the notes. Count them: 28 + 1 + 1 + 1 moved, 4 in `training-mode.json`, 1 dropped.
- `git status` lists only `apps/pos/**`, `apps/pos-terminal/packages/pos_rules/test/practice/cases/*.json` and `docs/plans/pos/notes-B15r.md`.
- Don't touch the rest of `apps/pos-terminal` (T6 is being built there), `docs/plans/pos/plan.md`, ADR-050, `slice-B4b.md` or `notes-B15.md` (the coordinator does those), or the untracked `apps/pos/CONTEXT.md`. Stage nothing.
- **The test database may be shared.** If the coordinator says a T-slice worker is running the backend on the test database, message the coordinator before your **first** test run ("B15r: ready to run tests") and wait for the go-ahead.
- **B15r's migration reaches the dev stack only through the coordinator**, after telling the user (with 000015, if it has not been run there yet).
- Commit message for the coordinator: `refactor(pos): B15r, practice orders stay on the tablet`.
