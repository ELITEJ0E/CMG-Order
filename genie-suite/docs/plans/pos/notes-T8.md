# Notes: T8 (order history, voids and refunds)

*Worker's notes. Map: [slice-T8.md](./slice-T8.md). T8a = Parts 1 and 2 (no widgets); T8b builds the screens on it.*

## State

- T8a Part 1 (pos_rules): done, green.
- T8a Part 2 (app data and domain): done, green.
- T8b Parts 3–5 (the screens): done, green. `flutter analyze` clean, `flutter test` 609 (585 + 10 goldens + 14
  screen tests); no existing golden changed. pos_rules untouched.

## Part 1: pos_rules

### Places and signatures

- `lib/src/sync/commands.dart`:
  - `OrderVoided {orderId, reason, businessDate}` (after `OrderCancelled`).
  - `sealed class RefundCommand extends OrderCommand` {`refundId`, `parts` (List<RefundPart>), `reason`,
    `businessDate`, `Money get cash` (cash parts' amount + rounding)}; `OrderRefunded {orderId, refundId,
    lines: List<RefundedLine>, bill: BillTotals, parts, reason, businessDate}` (`maxLines` 100, `maxParts` 20;
    payload key `payments`); `PaymentRefunded {orderId, refundId, part: RefundPart, reason, businessDate}`. Both
    after `TaxInvoiceAddress`, with `readRefundParts(reader, max)` and `readRefundPart(reader)` (PHP's
    `Read::refundParts/refundPart`). Payload types reuse the documents' `RefundedLine` / `RefundPart` (shapes match).
  - `CommandTypes.known` uses the three `typeName`s; `SyncCommand.parse` has their branches.
- `lib/src/refund/refund_calculator.dart` (exported): `RefundCalculator.sale(Bill, BillTotals sold, quantities,
  before, after)`, `tenders(Money total, List<Payment>, Map<String,Money> left)`, and **`saleOf(OrderDocument,
  Charges, Map<String,int> lines)`** (not in the map: the reducer's quantities/before/after bookkeeping for a till
  that builds a refund; the app's `RefundPlan` calls it).
- `OrderDocument.billAt(Charges)` (new, order_document.dart after `refunded`): the server's working of the lines and
  discounts; the reducer's `_billed` and `_calculate` use it, as does `saleOf`.
- `lib/src/sync/order_reducer.dart`: `apply` routes `OrderRefunded` → `_refundSale`, `PaymentRefunded` →
  `_refundPayment` (beside `PaymentTaken`, before `_change`); `_change` gained a `staff` param and routes
  `OrderVoided` → `_void`. New: `_void`, `_refundSale`, `_refundPayment`, `_refund`, `_assertNewRefund`,
  `_assertParts`, `_sameAmounts`, `_amounts`, `_calculate` (before `_assertMode`).
- `DrawerReducer.cashRefunded(drawer, envelope, RefundCommand)`; the "(T8)" line in its doc is gone.
- `recordsAlsoChanged`: a `RefundCommand` on an `OrderDocument` names `changed.refund(refundId).drawerSessionId`.
- `SyncReducers.apply`: `RefundCommand` on a `DrawerSessionDocument` → `cashRefunded` (before the OrderCommand
  branch).
- `JsonReader.has(key)`; `_readOrder` reads a missing `void_reason` as null and a missing `refunds` as [] (call 5,
  B8: feed changes stored before B8).
- Exports: `OrderRefunded`, `OrderVoided`, `PaymentRefunded`, `RefundCommand`, `RefundCalculator`.

### Departures from the map (Part 1)

- **No `order_not_closed` for `PaymentRefunded`.** The map lists it; PHP at HEAD has none (B10 lifted it: open and
  held orders take it at the checkout, closed ones are checked for `refund_beyond_excess`). Ported as PHP; the code
  is not in `rejection.dart` either.
- **The "unsupported list"** in `_change` never had the three (they had no classes): nothing to drop. They are now
  in the switch (`OrderVoided` → `_void`; `RefundCommand()` with the `StateError` arms, as `PaymentTaken`).
- `sync_domain_test.dart`'s "a command type later slices apply is unsupported" used `OrderVoided`: now
  `MemberUnlinked` (T11).
- `sync_case_files_test.dart`: "skips in a file it runs only…" rewritten as "skips no case in a file it runs".

### Tests (Part 1)

- `test/sync/cases/refunds_test.dart` (34 run); status.json's 8 voids and drawer.json's 4 refunds run; split.json's
  PaymentRefunded-only cases run in "applied here already" (the `SplitSet` one is still left out: T10).
- `test/refund/refund_calculator_test.dart` (7), `test/sync/refund_commands_test.dart` (11).
- pos_rules: `fvm dart analyze` no issues; `fvm dart test` **2603 pass, 0 skipped** (was 2505 / 12 skipped).

## Part 2: the app

Built and green.

### Tests (Part 2)
- `test/features/orders/`: `order_history_test.dart` (15), `order_detail_test.dart` (8), `refunds_test.dart` (7),
  `order_history_repository_test.dart` (5). Helpers: `Till.payOrder`; the fake server's history endpoints.
- Final runs: app `fvm flutter analyze` no issues, `fvm flutter test` **585 pass** (baseline 546; 35 new here);
  pos_rules analyze clean, **2603 pass, 0 skipped**.

### Places and signatures
- `lib/features/orders/data/order_history_repository.dart`: sealed `HistoryFailure` (`HistoryOffline`, `HistoryNotFound`,
  `HistoryFailed(ApiFailure failure)`); `HistoryPage {rows, nextCursor}`; `HistoryDetail {json, document}`;
  `OrderHistoryRepository.page(HistoryQuery, {cursor, limit = 50})`, `.detail(id)`; `orderHistoryRepositoryProvider`
  (keepAlive). An unknown type/status/tender or bad time in an item is a `HistoryFailed(ApiBadResponse)`.
- `lib/features/orders/domain/order_history.dart`: `HistoryPeriod {today, lastHour}`, `HistoryChannel {all, pos}`,
  `HistoryStatusFilter {all, paid, voided, cancelled, refunded}` (`.statuses`), `HistorySort {newest, oldest}`;
  `HistoryFilters {query, period, channel, status, sort}` (`active`, `cleared()` keeps the sort, `copyWith`, `sameRows`);
  `historyBusinessDate(BusinessDayState)`; `HistoryQuery.of(filters, businessDate)` (`status` comma string, `search`);
  `HistoryStatus {paid, partRefunded, refunded, voided, cancelled}` (`of(OrderStatus)`, `isOk`); `HistoryItem {name,
  quantity}`; `HistoryRow {id, displayNumber, type, status, tableName, openedAt, closedAt, total, tenders, items}`
  (`time`, `tag`, `itemsLine(String Function(HistoryItem))`, `withDocument`); `HistoryView {filters, rows, loading,
  more, loadingMore, failure}`; `OrderHistory` notifier (`orderHistoryProvider`, autoDispose): `load()`,
  `setFilters(f)`, `search(text)` (300 ms), `clearFilters()`, `loadMore()`; `OrderDetail {document, serverJson}` and
  `orderDetailProvider(orderId)`.
- `lib/features/orders/domain/order_detail.dart`: `OrderLedger.of(OrderDocument, Charges)` {items (`LedgerItem`),
  subtotal, discounts (`LedgerDiscount`), serviceCharge? (null when zero), serviceChargeRate, tax, taxRate, rounding?
  (null when zero), total}; `OrderContext.of(OrderDocument, HistoryRow)` {status, tenders, at, type, tableName,
  `ordered`}; `RefundNote {cash, card, duitNow, eWallet, mixedWithCash, mixedWithoutCash}` (`of(RefundPlan)`);
  `Refundability {allowed, none, training, dayClosed}` and `refundabilityOf(order, day, training:)`.
- `lib/features/orders/domain/refunds.dart`: `RefundPlan.whole(OrderDocument, OutletSettings)` {lines, bill, parts,
  `paidBack`, `tenders`, `isEmpty`, `command(orderId, reason, businessDate)`}; `RefundActions` (`refundActionsProvider`,
  keepAlive): `plan(order) → RefundPlan?`, `refundWhole({order, serverJson, reason, approval}) → OrderDocument`.
- `RecordStore.watchOrders(Set<String> ids)` added (the pending overlay); outbox comment names cash refunds too.
- `test/helpers/fake_sync_server.dart`: `GET /orders`, `GET /orders/{id}`; knobs `historyProblem`,
  `historyUnreachable`, `tableNames`; recorded `historyReads` (query maps), `detailReads`.

### Departures from the map (Part 2)
- `OrderHistory` is a plain `Notifier<HistoryView>` with a `loading` flag, not an `AsyncNotifier`: rows and filters stay
  while a page loads or fails (as T7's `EndOfDay`).
- The domain carries no copy: `itemsLine` takes the formatter, `OrderContext` is data, `refundNote` is the enum
  `RefundNote` (T8b words it with the counter's name), `canRefund` is `refundabilityOf` returning why not (training
  hides the button, a closed day shows the note).
- `RefundPlan.whole` takes `OutletSettings` (charges and cash rounding are all it reads), not the whole context.
- `RecordStore.watchOrders` is new: the overlay watches the documents of rows with pending commands (and keeps watching
  those after they are sent, so a synced refund keeps reading Refunded until the next load).
- Training mode is not checked in `refundWhole`: the local reducer refuses with `training_mode`.

## For T8b

- History: `ref.watch(orderHistoryProvider)` → `HistoryView`; it loads on first read (sync first). Pills call
  `notifier.setFilters(view.filters.copyWith(...))`; the search field `notifier.search(text)` (300 ms pause inside);
  Clear filters `notifier.clearFilters()`; Try again `notifier.load()`; within 5 rows of the end `notifier.loadMore()`;
  after a refund `notifier.load()` (it syncs first). `view.loading` = the spinner in the table's place; `view.failure`
  (`HistoryOffline` → "needs a connection"; `HistoryFailed`, `HistoryNotFound`); `view.loadingMore` the bottom spinner;
  empty states from `view.filters.active` and `view.filters.query.trim()`.
- Rows: `row.displayNumber`, `formatOutletClockTime(row.time)`, "POS", `row.itemsLine((i) => '${i.quantity}× ${i.name}')`,
  `formatRinggit(row.total)`, `row.tag` (`HistoryStatus`, `isOk` green else crimson); null tag never happens for the
  statuses asked.
- Detail: `ref.watch(orderDetailProvider(row.id))` → `OrderDetail {document, serverJson}` (throws `HistoryFailure`).
  Ledger `OrderLedger.of(detail.document, catalog.charges)`; context `OrderContext.of(detail.document, row)`;
  `refundabilityOf(document, ref.watch(businessDayProvider), training: ref.watch(trainingModeProvider))`
  (`allowed` → Refund button; `dayClosed` → the note; `training`/`none` → Reprint alone).
- Refund: `await ref.read(refundActionsProvider.notifier).plan(document)` → `RefundPlan?` (`plan.paidBack` for "Refund
  RM …", `RefundNote.of(plan)` for the note, with the device's counter name for cash). Commit:
  `refundWhole(order: detail.document, serverJson: detail.serverJson, reason: ReasonChoice, approval: Approval)`
  inside `approveAndRun` (`Permission.refund`); a `CommandRejected` carries `code` (`refund_exceeds_paid`,
  `order_not_completed`, `training_mode`, …). Then the toast, `syncNow()` and `orderHistory.load()`.
- Test helpers: `Till.payOrder({quantity, tenders, date})` pays and completes a takeaway sale; `FakeSyncServer`
  serves `GET /orders` and `/orders/{id}` from its records (`historyProblem`, `historyUnreachable`, `tableNames`,
  `historyReads`, `detailReads`).

## T8b: the screens

### Places and signatures

- `lib/features/orders/ui/orders_page.dart`: `OrdersPage` = `OrdersHub(part: history, body: Column[HistoryFilterBar,
  16, Expanded(HistoryTable(onReprint: reprintOrder, onDetails: openOrderDetail))])`.
- `orders_hub.dart`: `enum OrdersPart {incoming, queue, history}`, `OrdersHub({part, body})`: the panel (padding 16,
  white, 1px `0x1F0F172A`, radius 18, inner padding 25/17), "Orders" 28/800 lh 1.2, `_PartSwitch` (Incoming, Queue
  disabled ink3), Find delivery order (sm tonal, disabled). T15 enables the parts.
- `history_filter_bar.dart`: `HistoryFilterBar` (search field, Today / Channel / Status pills with a `_showFilterMenu`
  card under the pill, `ClearFiltersButton` public: sm danger, padding 12, × 16).
- `history_table.dart`: `HistoryTable({onReprint, onDetails})`, `typedef HistoryRowAction`, rows 57 (56 + 1px
  lineSoft), header 44 + 1px `#E5E9F2` (`_HeaderRow.rule`), `_HistoryColumns.of` (Items 38%, others content + 24,
  leftover shared by width: Chrome's auto table layout), loads more within 5 rows of the end, a 24px bottom fade while
  more lies below; states `_EmptyState` / `_FailedState` / spinner in `_StateBox` (fills the table's place, centred,
  min 240); `HistorySpinner` public.
- `order_detail_dialog.dart`: `openOrderDetail(context, ref, row)` (dialog → `RefundRequest {detail, reason, plan}` →
  `approveAndRun<OrderDocument>(Permission.refund, what: refundWhat, run: refundWhole, done: refundDone, refused:
  historyRefundRefused)` → `orderHistory.load()`), `reprintOrder(context, ref, row)` (neutral toast, T12 prints),
  `OrderDetailDialog(row)` (two steps in one dialog; `_OrderLedgerCard`).
- `history_words.dart`: `extension HistoryWords on AppLocalizations` (tags, options, tenders "card and cash", order
  type, the context line, refund notes, refusals).
- Moved (calls 8, 17): `core/widgets/ledger_card.dart` (`LedgerCard`, `LedgerRow`, `LedgerTotalRow` + `padding`,
  `LedgerColors`) from cash_setup's hub_parts; `features/staff/ui/approve_and_run.dart` from drawer_action_flows;
  `features/staff/ui/reason_picker.dart` = T7's `DrawerReasons` renamed `ReasonPicker` (+ `inset`,
  `smallInColumns`). `HubText` / `CheckoutText` folded into `PosTextStyleX.body` / `lineHeight(h)` in pos_tokens.
- Shared widgets changed: `PosDialog` shows its footer when `footerHint` is set even with no actions (Reprint alone);
  `ReasonList.smallInColumns` (default true: T7's 14/700 in two columns; f05 passes false for 16/700).
- Strings: 74 keys in the three ARBs (en, ms, zh translated), `gen-l10n` run.
- Tests: `test/helpers/orders_screen.dart` (`FakeOrderHistoryRepository` with status/search filtering, paging by
  cursor, `failure`, `reads`/`detailReads`; `historyOrderJson`, `historyRowOf`, `plainRow`, `fixtureId` (UUIDv7: the
  commands refuse other IDs), `order0418Json` (f13), `order0415Json` (refunded card + cash), `cashOrderJson`,
  `f04Orders()`, `pumpOrders`, `shownNumbers`); `pumpPosApp` now overrides `orderHistoryRepositoryProvider` with an
  empty fake unless `overrides` gives one. `test/features/orders/order_history_screen_test.dart` (14),
  `test/goldens/t8_golden_test.dart` (10).

### Decisions and departures

- Map defaults (a): whole refunds only, no Void in the history, offline = "needs a connection".
- The ledger's amounts are 18/800 (LedgerRow's own), not the map's 16/800: f13 measures "25.80" 46×15 = 18px.
- The gap ledger → note is 28 (f13), not 12; the empty state's button sits 20 under its line (gap 8 + 12).
- Header line: Chrome draws the CSS 1.5px `#DCE2EE` as 1px (229,233,242); ours is that 1px (pixel rule 7), which also
  puts the row lines on whole pixels as R's.
- The search is its own field (40 tall, 16/600, ink3 icon), not `PosTextField` (44 tall, inkMuted icon); its
  `InputDecoration` zeroes the theme's padding and borders.
- Clear filters pads 12 a side (f11/f12 measure 2px narrower than sm's 14).
- Filter menus are their own card under the pill (`.o08-menu`), not `PosMenuCard`.
- The refund plan is worked out in the dialog's state once per document (`refundActions.plan`), Refund shows once it
  is non-empty.
- Reprint (row and detail) is a neutral toast "Reprinting T1-0418"; the dialog stays open.

### Measured gaps (final; raw numbers in the scratchpad's `t8b/results/t8b-measurements.txt`, tools `t8b/measure.py`,
`t8b/edges.sh`, specs `t8b/spec_*.py`)

- f04: head, segmented switch, filter bar, table edge, header, row lines and fade start exact or ≤1px; title −1;
  row text +1 y; fade's last 4px 4 levels darker. The seg is 60px narrower (no Incoming/Queue counts) and columns
  differ by the data (all POS, T1-numbers): expected.
- f11: pills and Clear filters exact; columns Order +12, Time −2, Channel −3, Items 0, Total −2, Status −3, Actions
  −5 (the T1- numbers widen Order; R's Order cell is "T-0421"): data.
- f12: search text exact (was 12 right, 3 high before the padding fix); the empty state exact (≤1px).
- f13: dialog top/bottom, title, subtitle, ledger rows (5 × 42.8), total row, note, footer and buttons within 1px.
- f05: every row along x=400 within 1px; reason labels 16/700 exact width; Cancel 3px narrower than R (PosButton md
  tonal, shared: left as is).
- t8_* goldens have no reference (detail refunded, cash reason step, approval, offline, empty).

### For later slices (T8b)

- T9: the void flow reuses `approveAndRun` (staff/ui) and `ReasonPicker`; a history Void would go in
  `OrderDetailDialog`'s footer beside Reprint.
- T12: `reprintOrder` is the hook for Reprint (row and detail).
- T15: `OrdersHub(part:)` for Incoming / Queue (enable `_PartSwitch`'s buttons, add counts), the Channel menu's
  online channels (`HistoryChannel`), and Find delivery order.

## For later slices

- T9: `OrderVoided` is applied by pos_rules (`_void`: open only; `void_unpaid_order` approval flag).
- T10: `PaymentRefunded` at the checkout (open/held allowed, no excess check), `RefundCalculator`, the drawer path
  (`recordsAlsoChanged`, `cashRefunded`).

## Verifier fixes (F1 to F5)

- **F1: no code defect, recorded.** f11's Order column is wide because it is as wide as its widest number, and the
  fixture (`test/helpers/orders_screen.dart` `f04Orders`) has counter-2 orders: "T2-0240" measures 63.06 px
  against "T1-0421" 55.76 (7.3 px more) in `_HistoryColumns`, which measures every row's number
  (`history_table.dart:208`). The reference has only "T-04xx" numbers. So the 13 px = 6 (the "T1-" prefix) + 7 (the
  T2- row's wider digits). Measured: Order content 87.06, header "Order" 37.2. Tabular vs proportional digits was
  tried for the Order cell: no pixel changes in f04/f11, so left as is. No code or golden changed.
- **F2:** `order_history_screen_test.dart`: four tests, one per refusal code (`refund_exceeds_paid`,
  `order_not_completed`, `training_mode`, `refund_exists` -> "wasn't recorded (refund_exists)"), through the real
  approval dialog with `RefundActions` overridden by `_Refusing` (throws `CommandRejected`); they check the toast and
  that the row stays Paid.
- **F3:** `refunds_test.dart` group "the business day (call 9)": `PreviousDayOpen` (a Till started 11 Dec, day 10
  open): `refunds.single.businessDate == '2026-12-10'`; closed day (server edit + sync): `StateError`, no refund
  stored, outbox empty.
- **F4:** two screen tests: detail read fails `HistoryOffline` ("Order history needs a connection.") and
  `HistoryFailed` ("Order history didn't load."), inside the dialog, no Refund.
- **F5:** a cancelled order (`_cancelled()`, T1-0413): its "Cancelled" tag in the row, the detail's "Cancelled,
  ordered at 1:30 pm", Reprint only.
- Each broken once and restored: F2 (`training_mode` mapped to `refundNotPaid`), F3 (closed day returns a date; and
  `PreviousDayOpen` given another date), F4 (`is!` HistoryOffline), F5 (Cancelled mapped to Voided): all failed.

## Check fixes

Findings of the emulator check ([check-T8.md](./check-T8.md)): bug 1 and the `catalog-photos/` note.

### Order history stale after sales
- Cause: `OrderHistory.build` reads once and the Orders page stays mounted in the shell's indexed stack, so nothing read again.
- Fix: `OrderHistory.refresh()` (`lib/features/orders/domain/order_history.dart`, after `build`) is `_start(..., sync: true, keepRows: true)`: filters kept, rows kept while `loading` (`_start` has a `keepRows` flag). `HistoryTable` shows the spinner only when `loading && rows.isEmpty` (`history_table.dart` ~69).
- Triggers: (1) tab shown again: `OrdersPage` is now a `ConsumerStatefulWidget` whose `didChangeDependencies` sees its `TickerMode` (go_router wraps each branch in one) go false to true and calls `refresh()` in a microtask (a provider may not change while the tree builds); (2) back online: `ref.listen(connectionMonitorProvider)` in `build` calls `refresh()` when offline becomes not offline and `state.failure is HistoryOffline`. (3) After this device's own sale: not added. Reaching Orders after a sale is a tab switch, which trigger 1 covers; a listener on the outbox would also fire for refunds and for the sync the load itself starts.
- Tests (`test/features/orders/order_history_screen_test.dart`, group "the page stays mounted"): tab shown again reads once with filters kept and nothing read while away; rows stay while it reads; back online from the offline state reads; back online with rows on screen reads nothing.

### Photos kept after unpairing
- Cause: `DeviceRepository.forget()` cleared the token and tables only.
- Fix: `forget()` (`lib/features/pairing/data/device_repository.dart`) also calls a new `clearPhotos` callback, which empties `catalogPhotoDirectoryProvider`'s folder (contents, so the cached directory stays valid) and invalidates `catalogPhotosProvider` (its shelf named the files). A failure is logged, never fails the unpairing. Revocation and `unpair()` both go through `forget()`.
- Tests: `test/features/pairing/device_repository_test.dart` "unpairing ... empties the photo folder". `ApiHarness` (`test/helpers/api_container.dart`) now overrides `catalogPhotoDirectoryProvider` with a temp folder unless a test gives one (else `path_provider` hangs).
