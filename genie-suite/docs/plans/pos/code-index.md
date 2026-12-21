# POS: where things live

Last updated at c3c2e5a2 (2026-12-17, T17a; T10's places are only in notes-T10.md). Update at each slice commit from the worker's notes.

A slice-map writer starts here and from the previous similar slice's map (`slice-<id>.md`), then reads only the lines
it needs. Paths are committed files (`git ls-files`); work marked *in progress* is uncommitted in the working tree.

## 1. apps/pos (Laravel 13, API only, :8004)

### Layout
- `app/Domain/` plain-PHP rules, no Laravel (pinned by `tests/Arch/ArchTest.php`); `app/<Area>/` the Laravel side.
- `app/Http/{Terminal,Admin,Pipeline,Receipts,Reports,Api,Middleware}`, `app/Models/` (39 Eloquent models, one per table).
- `routes/`, `config/`, `database/{migrations,seeders}`, `resources/contracts/`, `resources/views/receipts/`, `tests/`.
- `README.md`: the APIs, setup, demo data and pairing, tests. `apps/pos/CONTEXT.md` is untracked, not ours (plan "Where to pick up").

### App\Domain by area
- `Money/` Money (sen), Rate (basis points), CashRounding / RoundedCash (to 5 sen), Invalid* errors.
- `Bill/` BillCalculator, Bill, BillLine, Charges (SST, service charge), AppliedDiscount.
- `Menu/` ModifierGroup/Option/Selection (unit price, violations), Channel, Daypart, ItemBadge.
- `Order/` Order, Line, LineMergeKey, OrderDocument, OrderReducer, OrderContext, Round, OrderSplit/SplitPart*, OrderMember, OrderTaxInvoice, Discount*, OrderNumber, OrderStatus, OrderType.
- `Order/Commands/` one class per order command (LinesAdded, PaymentTaken, SplitSet, RoundSent, TaxInvoiceRequested, …), `OrderCommand` interface, `Read` helper.
- `Split/` SplitCalculator, Check, CheckLine, LineShare. `Refund/` RefundCalculator (cash first), Refund, RefundPart.
- `Payment/` Payment, Tender, CardPaymentStatus, CatalogTenderOption. `Staff/` Role, Permission, Pin, PinHash.
- `State/` Transitions, IllegalTransition (the status machines; cases in `rules/transitions.json`).
- `Sync/` Command, CommandEnvelope, CommandTypes (the registry, `COMMANDS`), PayloadReader, RejectionCode, FlagCode, Flag, Approval, StaffChecks, OutletContext, Terminal, Time, DatedCommand.
- `BusinessDay/`, `Drawer/`, `Clock/`, `Training/`: each a Document, a Reducer and `Commands/` (DrawerOpened, FloatAdded, CashPickedUp, DrawerCounted, DrawerOpenedWithoutSale; StaffClockedIn/Out; BusinessDayOpened; TrainingStarted/Ended).
- `Einvoice/` EinvoiceDocument (MyInvois UBL), InvoiceNumber, Series, Supplier, Buyer, Address, Decimal. *In progress (B14c), uncommitted:* Consolidation, ConsolidatedEntry, ConsolidatedLine.
- `Report/` DaySummary, EndOfDay, ZReport, Report*. `Receipt/` ReceiptDocument, ReceiptRequest. `Cdp/PosEvents`, `Pipeline/PipelineDocuments`.
- `Table/` FloorBoard, TableShape, TableStatus. `Kitchen/KitchenStatus`, `Reason/ReasonKind`, `Outlet/CustomerDisplayTheme`, `RuleViolation`.

### App, outside the domain
- `Sync/` CommandProcessor (routes each command to its reducer and store: `order`, `merged`, `openDay`, `drawer`, `clock`, `training`), the stores (OrderStore, BusinessDayStore, DrawerStore, ClockStore, TrainingStore), DatabaseContext (the OutletContext), ChangeFeed, FeedPage, Cursor, FeedNotifier, BatchResult, CommandResult.
- `Catalog/` TerminalCatalog (GET /catalog), CatalogImport, CatalogRevision, DefaultOptions, DefaultTenderOptions, FloorLayout.
- `Devices/` Pairing, PairingCode, DeviceToken, CurrentDevice, DevBypass (`QWERASDF` in local). `Tenancy/` CurrentTenant, BelongsToTenant, PosTenants.
- `Einvoice/` MyInvois(Client), LocalMyInvois, DeliverEinvoices, TaxInvoices, TaxInvoicePage/Mail, OutboxAction. `Cdp/` CdpClient, CdpOutbox, DeliverCdpEvents, LoyaltyProgrammeCache.
- `Reports/` DayRecords, EndOfDayChecks, ZReports. `Receipts/` Receipts, ReceiptMail. `Pipeline/` PipelineReads, PipelineCursor.
- `Staff/` ManagerApproval, PinChange. `Tables/TableLeases`, `Training/TrainingSessions`, `Orders/OrderHistory`, `Outbox/` Backoff, OutboxStatus, `Events/` (broadcasts).
- `Console/` `pos:demo`, `pos:pairing-code`, `pos:cdp-outbox(-retry)`, `pos:einvoice-outbox(-retry)`; `Database/` PrepareSchemas (`schemas:prepare`), PosPostgresConnection and PosPostgresGrammar (the pgsql connection, registered in AppServiceProvider; writes times as `Y-m-d H:i:s.vP`). Schedule in `routes/console.php`.
- `Providers/AppServiceProvider`: the pgsql connection resolver and `defaultTimePrecision(3)` (B16), rate limiters and the Scramble APIs (`admin`, `pipeline`; `default` is terminal).

### Routes (registered in `bootstrap/app.php`)
- `routes/terminal.php` under `/api/terminal/v1`, group `terminal`; `device` group (AuthenticateDevice + RequireIdempotencyKey) for all but `time` and `devices/pair`. `RefuseInTraining` and `RequireCdp` per route. Routes: device, catalog, staff, staff PIN, sync/commands, sync/changes, business-days end-of-day/close/z-reports, reports/summary, table leases, floor, availability, broadcasting/auth, orders, members, loyalty/programme.
- `routes/admin.php` under `/api/admin/v1`, group `admin` (Back Office token + `Genie-Tenant-Id`; POSTs take Idempotency-Key; DELETE deactivates): tenant, outlets (+ `outlets/{outlet}/` areas, availability, business-days, counters, device-pairings, devices, orders, settings, tables, tender-options, training-sessions), catalog import, categories, items, modifier-groups, discounts, reasons, staff, devices, suppliers, tax-invoices, tender-options.
- `routes/pipeline.php` under `/api/pipeline/v1`, group `pipeline` (B13): outlets, categories, items, outlets/{outlet}/orders, outlets/{outlet}/refunds.
- `routes/receipts.php` (throttle `receipts`): `r/{token}` receipt, `i/{token}` tax invoice page.

### Controllers
- `Http/Terminal/` one controller per route above (SyncController, CatalogController, BusinessDayController, ReportController, TableLeaseController, MembersController, …), `Catalog/*Resource`, `Sync/*Resource`, AuthenticateDevice, RefuseInTraining, RequireCdp.
- `Http/Admin/` a Controller + Resource per admin resource; `EinvoiceRules`; `DrawerSessionResource`, `BusinessDayResource`.
- `Http/Pipeline/` Category, Item, Order, Outlet, Refund controllers. `Http/Receipts/` ShowReceipt, ShowTaxInvoice. `Http/Reports/` BusinessDate, ZReportResource.
- `Http/Api/` ApiProblem, Problems, RespondsWithProblem, RequireIdempotencyKey, PinInput, Timestamp, SetServiceTenant; `Docs/` the Scramble extensions per API.

### resources/contracts (shared with the app and other repos)
- `rules/` bill, merge, modifiers, permissions, pins, rounding, split, transitions `.json` + README: rule cases both sides run.
- `sync/` envelope, definitions and record schemas (order, business-day, drawer-session, clock-entry, training-session, tax-invoice) + README (case files and command list).
- `sync/commands/<Type>.schema.json` one per command type (41). `sync/cases/*.json` 22 case files (PHP list: `SyncCases::FILES`).
- `einvoice/cases/*.json` golden MyInvois documents (10; 7 more in progress, B14c, uncommitted) + README; made by `docs/plans/pos/b14c-gen-cases.php`.
- `receipts/` receipt and tax-invoice-page schemas, `cases/receipts.json`. `reports/` summary and z-report schemas, `cases/summary.json`.
- `pipeline/` five document schemas, `examples/*.json` (the loader's fake API), `openapi.json`. `terminal/openapi.json`, `admin/openapi.json`. `catalog-import.schema.json`.
- Pinned by: `tests/Feature/Api/ContractTest.php` (each openapi.json = `scramble:export --api=<default|admin|pipeline>`; regenerate with that command and `--path`), `tests/Unit/Domain/RuleCases.php` + `*RulesTest.php`, `tests/Unit/Domain/Sync/{SyncCases,SyncContractsTest,ReducerCasesTest,CaseContext}.php`, `Unit/Domain/Einvoice/EinvoiceDocumentTest.php`, `Unit/Domain/Receipt/ReceiptDocumentTest.php`, `Unit/Domain/Report/DaySummaryTest.php`, `tests/Support/PipelineContract.php`, `tests/Support/CdpContract.php` (reads `apps/cdp/resources/contracts/genie-pos-cdp`).

### Database and config
- Migrations `database/migrations/2026_12_10_0000NN_<what>.php`; highest **000020** (store_timestamps_as_instants, B16). Schema `pos`, no `public` (`config/database.php` search_path; `schemas:prepare`).
- Seeders: `DatabaseSeeder`, `seeders/catalogs/{hungry-house,banquet-hall}.json` (used by `pos:demo`, `--banquet`). No model factories: tests build records with the Pest helpers below.
- Config that matters: `pos.php` (rate limits, `table_lease_seconds`), `genie-auth.php`, `cdp.php`, `myinvois.php`, `scramble.php` / `scramble-admin.php` / `scramble-pipeline.php`, `reverb.php`, `broadcasting.php`, `queue.php`.

### Tests
- `composer test` = `config:clear` + `php artisan test --parallel` (4 workers, own DB copies); suites Unit, Feature, Arch (`phpunit.xml`). A worktree uses `genie_pos_testing_<folder>`.
- `tests/Pest.php`: Feature uses `TestCase` + `RefreshPosDatabase`; helpers `admin()`, `adminHeaders()`, `terminal()`, `pair()`, `outlet()`, `counter()`, `staffMember()`, `pairedDevice()`, `hungryHouse()`, `importCatalog()`, `envelope()`, `soldLine()`, `openWith()`, `dineInWith()`, `paymentTaken()`, `splitSet()`, `roundSent()`, `memberLinked()`, `taxInvoiceRequested()`, `supplier()`, `buyer()`, `openBusinessDay()`, `openCashDrawer()`, `assertProblem()`, `fakeCdp()`, `fakeMyInvois()`, `fakeBackOffice()`.
- `tests/Support/` FakeCdp, FakeMyInvois, CdpContract, PipelineContract.
- `tests/Feature/Terminal/` per area (Sale, Split, Refund, Table, Kitchen, BusinessDay, Training, TaxInvoice, Sync, …); `CatalogFixtureTest` writes `apps/pos-terminal/test/fixtures/hungry_house_catalog.json` with `POS_WRITE_FIXTURES=1`.
- `tests/Feature/Admin/` per admin resource; `Api/` contracts, problems, request ID, time; `Console/DemoCommandsTest`; `SchemaTest`, `TenancyTest`; `Einvoice/`, `Pipeline/`, `Cdp/`.
- `tests/Unit/Domain/` rule tests on the contracts; `Cdp/cases.json`, `Pipeline/cases.json` are test-local cases. `vendor/bin/pint` formats.

## 2. apps/pos-terminal (Flutter, Android; FVM pinned)

### lib/
- `main.dart`; `app/pos_app.dart` (MaterialApp.router), `app/router.dart` (go_router: StatefulShellRoute per `ShellTab`, `checkout/:orderId`, `Routes.lock/pair/start`).
- `core/config/` AppConfig (flavour, base URL; `config/{dev,dev-usb,staging,prod}.json`). `core/settings/` device settings (shared preferences).
- `core/database/` drift: `app_database.dart` (AppDatabase, `schemaVersion` 8 since T16a; `secure_delete` on and the default rollback journal, never WAL: a sent number must not stay readable), `tables.dart` (Devices, StaffMembers), `sync_tables.dart` (SyncState, Outbox, Stored{Orders,BusinessDays,DrawerSessions,ClockEntries,TrainingSessions,TaxInvoices,Catalogs}), `app_database.steps.dart`. *In progress (T7):* `outbox_refs.dart`.
- `core/network/` api_client (Dio + generated client), ApiFailure/ApiProblem, device token and credentials, request ID, `app_version.dart` (`appVersionProvider`, the one `<version>+<build>` string for pairing and the `Genie-App-Version` header), `update_required.dart` (426 `app_update_required`: `UpdateRequiredInterceptor`, `appUpdateRequiredProvider`; cleared by a success of a gated call; `SyncApi.changes` answers `PullUpdateRequired`).
- `core/theme/` PosColors, PosTokens (ThemeExtension), buildPosTheme. `core/l10n/` ARB (en, ms, zh) + gen. `core/time/` clock providers, clock_format. `core/format/money_format.dart`.
- `core/widgets/` PosButton, PosDialog, PosMenu (`showAnchoredMenu`), PosStepper, PosTextField, PosChoice, PinPad (its keys `KeypadDigitKey`, `KeypadFlatKey`, `KeypadGrid` shared with MoneyKeypad), MoneyKeypad, KeypadCard (`MoneyValue`; the 760 keypad dialog), ApprovalCard / ApprovalFooter / ApprovalColors (`approval_card.dart`, re-exported by `approval_parts.dart`), ReasonList, PageFrame, ScrollFade, toasts.
- `features/shell/` app shell, top bar, side rail, mode/offline banners (`ModeBanner`'s update-needed line, also on the lock screen), connection monitor, server time, pending sync, training mode.
- `features/pairing/` pairing page, device repository and session (`deviceSessionProvider`).
- `features/lock/` lock page, brand panel, day-closed view, `businessDayProvider` (domain/business_day.dart).
- `features/staff/` staff repository and sync, PIN checker and attempts, `signedInStaffProvider`, manager approval (`requestApproval`), change PIN, staff menu.
- `features/catalog/` CatalogRepository, `Catalog` (`reducerItems()`, charges, outlet settings).
- `features/order/` takeaway page, TicketController, menu grid/rail/tile, item options sheet, ticket panel/line, order actions, held orders, note and dining dialogs.
- `features/checkout/` CheckoutController, tender tabs, cash/record stages, discounts sheet, paid card, receipt QR and email, PaymentDraft, CashEntry, DiscountOffers, TenderOptions.
- `features/sync/` SyncEngine, SyncOutbox (`submit`), OutboxStore, RecordStore, SyncStateStore, TaxInvoiceStore, SyncApi, LocalContext (pos_rules' context over the store), `ids.dart` (`newId`), `order_numbers.dart`.
- **Practice orders (T16a):** every order screen reads and writes through `orderBookProvider` (`features/sync/domain/order_book.dart`): `OutletOrders` or `PracticeOrderBook`, chosen by `trainingSessionIdProvider` (`shell/domain/training_mode.dart`), null until it is read. `openOrdersProvider`, `kitchenOrdersProvider`, `bookOrderProvider` (Checkout's) choose between one stream per book. `PracticeStore` (`sync/data/practice_store.dart`, table `practice_orders`) is the practice door; `RecordStore.saveLocal` refuses a practice order. Folds of stored commands run `foldContext` (out of training). `loadPracticeContext` beside `loadReducerContext`. `test/features/sync/order_doors_test.dart` lists the files allowed to name `recordStoreProvider` or `syncOutboxProvider`: a new screen goes through the book. A migration rewriting stored order documents must do `practice_orders` too. Helpers: `helpers/training.dart` (`storeTraining`), `helpers/order_day.dart`.
- **Training mode (T16b):** `shell/ui/training_flows.dart` (start, end, `leaveForHome`, `practiceEndedUnder`), `shell/domain/training_notice.dart` (overnight end, a refused end), `trainingBlocks(context, {toast})` the one check before a blocked action, practice history (`practice_history.dart`), clearing in Counter & modes. `RecordStore._write` writes rows with their nulls (`toCompanion(false)`). Tests: `test/features/shell/training_checkout_test.dart` (ending at each Checkout), `training_blocks_test.dart`, `training_flows_test.dart`, `training_notice_test.dart`; `startTraining(tester, container)`.
- **Tax invoice (T17a):** `features/tax_invoice/domain/`: `tax_invoice_form.dart` (`TaxInvoiceForm`, `MalaysianState`, `toBuyer()`), `tax_invoice_view.dart` (`taxInvoiceViewOf`, `taxInvoiceEntryOf`, `taxInvoiceViewProvider`, `taxInvoicesOnProvider`, `taxInvoiceSuggested`), `tax_invoice_actions.dart` (`request`), `tax_invoice_news.dart` (`TaxInvoiceNewsDesk`). `OutboxStore.watchRefusedTaxInvoice`; `OrderDetail.taxInvoices`. Tests: `test/features/tax_invoice/` (`tax_invoice_till_test` holds the privacy guard), `helpers/tax_invoices.dart`; `testDevice()` offers tax invoices; each `Till` app has its own connection monitor. What the drawn part calls: notes-T17.md, "For T17b".
- `features/members/domain/my_phone.dart` `MyPhone`: 011 and 015 numbers ten digits after the 0, the others nine; `NameInText` (`members/ui/member_parts.dart`) cuts a name inside a sentence, never the words round it.
- `features/orders/` orders page and badge; `features/tables/` `domain/` (`floor.dart` FloorView, `floor_board.dart` board and camera, `table_actions.dart`, `move_merge.dart`, `table_display.dart`), `data/` FloorRepository, `ui/` (`tables_page.dart`; `floor_viewport.dart` with its controller, `floor_tile.dart`, `floor_toast.dart`, `table_page.dart`, `pick_table_dialog.dart`); the Order screen of both tickets is `features/order/ui/order_screen.dart` (`ticket_lines.dart`, `ticket_footer.dart`, `void_flows.dart`, `serving_option.dart`); a sent line's dialog is `features/tables/ui/sent_line_dialog.dart`, Move and Merge `domain/move_merge_session.dart` with `ui/move_merge_bar.dart`, `move_merge_flow.dart` and `move_merge_words.dart`; the floor editor `domain/{floor_geometry,floor_draft,floor_editor}.dart` with `ui/{floor_editor_entry,floor_editor_page,floor_edit_bar,floor_studio_panel,editor_table_tile,editor_gestures,floor_editor_words,floor_editor_save,floor_save_words,add_area_dialog}.dart`, its test helper `test/helpers/floor_editor_screen.dart`; `features/cash_setup/` cash setup page. *In progress (T7):* cash_setup `data/end_of_day_repository.dart`, `domain/{drawer,drawer_history,end_of_day,money_entry,cash_setup_section}.dart`.
- `features/cash_setup/ui/` (T7): `CashSetupPage(section:)`, `hub_parts.dart` (page card, head, pill, ledger and actions cards), `CashSetupRail`, Current drawer, Drawer history, the keypad dialogs (`cash_amount_dialog`, `open_drawer_dialog`, `count_drawer_dialog`, `drawer_reasons`), `drawer_action_flows.dart` (`startDrawerAction`, and `approveAndRun<T>`: the dialog closes, the manager approves, the command runs, its toast shows; reuse it for any approved action). `hub_parts.dart` also has `HubSumRow`, `HubCentredPage`, `LedgerCard.rowMinHeight`, `LedgerRow.vertical`; `approveAndRun(reasons:)` takes a reason step, `done` may return null. End of day: `end_of_day_section.dart`, `end_of_day_flows.dart` (`closeBusinessDay`, `startEndOfDayAction`, `CountDrawerRequest`, `openClockOutStaff`), `day_closed_card.dart`, `summary_report_dialog.dart` (`showSummaryReport(BuildContext)`). Sections under `/cash-setup` stay mounted beneath the one pushed on top: react to providers, not to `initState`. Test helper `test/helpers/cash_setup_screen.dart` (`pumpCashSetup(repository:, endOfDayProblem:)`, `FakeEndOfDayRepository`, `hubAnswer`, `hubSummaryJson`, `reportSummaryJson`, `clearChecksView`, `hubZReport`). T7e: `devices_section.dart`, `counter_modes_section.dart`, `clock_out_staff_dialog.dart`, `LedgerCard.striped`; `features/staff/ui/clock_dialog.dart` (`recordClock`, `formatOutletClockTime`), `confirmStaff` and `ManagerApprovalDialog.anyStaff` in `manager_approval.dart`; `core/widgets/pos_switch.dart` (`PosSwitch`), `core/time/outlet_clock.dart` (`outletClock`). Test helpers `hubClockEntries`, `seedClockEntries`, `g06Devices`, `FakeEndOfDayRepository.reads`, `clockEntryJson(outletId:)`. The test database (`pump_app.dart`) closes drift streams synchronously, so a provider disposed in a pump's last microtask cannot hang `db.close`.
- `features/orders/` (T8): data `order_history_repository.dart` (`page`, `detail`, sealed `HistoryFailure`); domain `order_history.dart` (`OrderHistory` Notifier with `loading`, filters, `orderDetailProvider`), `order_detail.dart` (`OrderLedger`, `refundabilityOf`), `refunds.dart` (`RefundPlan.whole`, `RefundActions.refundWhole`); ui `orders_hub.dart`, `history_filter_bar.dart`, `history_table.dart`, `order_detail_dialog.dart`, `history_words.dart` (display text; the domain has none). Shared since T8: `core/widgets/ledger_card.dart`, `features/staff/ui/approve_and_run.dart`, `features/staff/ui/reason_picker.dart` (T7's `DrawerReasons`). `WidgetRef.loadedCatalog()` (`features/catalog/data/loaded_catalog.dart`) for any flow that needs the catalogue before a screen watches it. Places and signatures: [notes-T8.md](./notes-T8.md).
- `features/members/` (T11): `ui/find_member_flow.dart` `showFindMember` (the one way in), `domain/member_finder.dart` (the dialog's state), `domain/known_members.dart` (names and points in memory, `membersOnProvider`, `businessDateNowProvider`), `data/members_repository.dart`. `core/widgets/pos_tick.dart` the 20 px tick box. The store is `schemaVersion` 7. Tests: `helpers/fake_members.dart` `FakeMembers`, `helpers/member_screen.dart`.
- `features/orders/` the Queue (T15a): `domain/kitchen_queue.dart` (`kitchenQueueProvider`, `KitchenQueue`, `QueueCard`), `queue_actions.dart`, `orders_part.dart` (`ordersPartProvider`, which part the hub shows), `ui/queue_board.dart`, `queue_card.dart`; `RecordStore.watchKitchenOrders`. Tests: `helpers/queue_orders.dart`; `pumpOrders` opens Order history.
- `features/availability/` the 86 dialog (T15b): `ui/availability_dialog.dart` `showAvailability`, `domain/item_availability.dart` (`AvailabilityController`), `domain/sale_channel.dart` (`saleChannelsProvider`), `data/availability_repository.dart`. Shared from it: `core/widgets/pill_menu.dart` `showPillMenu`, `core/format/search_fold.dart`. Tests: `helpers/availability_screen.dart`; `FakeSyncServer` answers `PUT /availability/{item}`.

### packages/pos_rules (pure Dart copy of App\Domain's rules)
- Voids and refunds (T8a): `lib/src/refund/` (`RefundCalculator.sale/saleOf/tenders`), `RefundCommand` (sealed), `DrawerReducer.cashRefunded`; `refunds.json` runs, nothing skipped.
- `lib/pos_rules.dart` barrel; `src/` money, bill, menu/modifiers, order (line, discount), split, staff, status, value_enum, rule_violation.
- `src/sync/` commands.dart (`SyncCommand.parse`), sync_reducers.dart (`SyncReducers.apply`), records.dart (`recordsOf`), order/business_day/training reducers, envelope, flags, rejection, payload_reader, context, staff_checks, time, outlet_time, `documents/*` (one per record). *In progress (T7):* drawer_reducer, clock_reducer, `src/report/`, json_reader moved to `src/`.
- Tests find the contracts in place at `../../../pos/resources/contracts` (`test/support/rule_cases.dart`, `test/sync/support/sync_cases.dart`); `POS_CONTRACTS=<folder>` runs them against a commit's snapshot (`git archive <sha> apps/pos/resources/contracts`); the slice map names the pin.
- `test/cases/<rules file>_test.dart`; `test/sync/cases/<case file>_test.dart`; `sync_cases.dart` holds `runFiles`, `deferredFiles`, `deferredCommands` (file/command → the slice that will run it). `test/practice/cases/` device-only practice-order cases (B15r). Run `fvm dart test` in the package.
- README "Staying in step with the backend".

### packages/terminal_api
- Generated swagger_parser client (`lib/src/generated/<tag>/…`: business_day, catalog, device, order, pair_device, report, staff, sync, time); `openapi.json` a pinned copy of the backend's; `tool/client.sh update|check`; `test/generated_client_test.dart` fails on a stale client.

### Build, signing and install (D3, D4)
- `android/app/build.gradle.kts`: flavours dev / staging / prod; staging and prod releases signed from `~/.config/genie/pos-terminal-signing/key.properties` (`$GENIE_POS_SIGNING_DIR`), refused at `pre<Flavour>ReleaseBuild` without it; dev and every debug build on the debug key.
- `tool/install staging|dev [--device S] [--skip-checks]` (a tablet, else the one running emulator; bundletool pinned in the script, cached in `~/.cache/genie/bundletool/`; installs logged in `build/releases/installs.tsv`), `tool/create-signing-keys`, shared `tool/lib.sh` (JDK = Android Studio's JBR, adb from the SDK). README "Install on a tablet", "Release signing".

### Codegen
- `fvm dart run build_runner build --delete-conflicting-outputs`: Riverpod `*.g.dart`, drift `*.drift.dart` (modular, `build.yaml`), all committed.
- Schema change: bump `schemaVersion`, `fvm dart run drift_dev make-migrations` (writes `drift_schemas/app_database/drift_schema_vN.json`, `app_database.steps.dart`, `test/drift/app_database/generated/schema_vN.dart`), write the `stepByStep` step, run `fvm flutter test test/drift` (`migration_test.dart`).

### Tests
- `fvm flutter analyze`; `fvm flutter test` (app only); `--exclude-tags golden`; `--update-goldens test/goldens`. `test/flutter_test_config.dart` loads the real fonts.
- `test/` mirrors `lib/` (core/*, features/*, drift/); `test/fixtures/hungry_house_catalog.json` (written by the backend's CatalogFixtureTest); `test/features/checkout/support/orders.dart` (`orderOf`).
- `helpers/pump_app.dart` `pumpPosApp` (1280×800, `testNow` 2:31 pm, Aisyah signed in), `seedStore`, `enterPin`, `testConfig`.
- `helpers/goldens.dart` `golden()` (real shadows) and `matchesApp(name)` → `test/goldens/<name>.png`.
- `helpers/fakes.dart` FakeConnectionMonitor, FakeServerTimeApi, MemoryDeviceCredentials, FakeDeviceSession, FakeStaffSync, FakeSyncEngine, `testPinChecker`.
- `helpers/fake_http.dart` FakeAdapter, `jsonBody`, `problemBody`. `helpers/api_container.dart` ApiHarness (real data layer over a FakeAdapter).
- `helpers/fake_sync_server.dart` FakeSyncServer: the sync API as a protocol fake running the Dart reducers, with failure knobs (ADR-050).
- `helpers/till.dart` Till: a tablet (real store, engine, outbox) against a FakeSyncServer, with a clock the test moves.
- `helpers/order_screen.dart` `pumpOrderScreen`, `openTakeaway`, `settleTicket`, `pumpUntil`, `onTicket`, `tapOption`, `stepOption`.
- `helpers/catalog_fixtures.dart` (fixed item/category/option IDs), `helpers/staff_fixtures.dart` (dev PINs, `testDevice()`, permissions).
- `test/release/` (D6a): `release_scenarios.dart` the ordered runs (every command type), `scenario_run.dart` `RunBuilder` (applies each command through the reducers), `placeholders.dart`, `save_release_test.dart`; `tool/save-release` writes `apps/pos/resources/contracts/terminal/releases/<version>/` (its README); `tool/install staging` checks it.

### Goldens
- `test/goldens/<inventory id>_<state>.png` (e.g. `c01_order_empty`, `e20_cash_short`) is the app's capture of the prototype's `docs/plans/pos/reference/screens/<id>-*.png` (ids in `prototype-inventory.md`, 1280×800; `reference/` is not committed).
- `t<N>_<state>.png` are states the prototype has no capture of; `shell_*`, `banner_*`, `dialog`, `toast`, `pairing` are T1–T2's.
- Tests per slice: `shell_golden_test.dart`, `t3_golden_test.dart` … `t6_golden_test.dart`. Real-app captures saved by the coordinator: `docs/plans/pos/screens-T1/`, `screens-T3/`; verifier reports `verify-T5.md`, `verify-T6.md`.
- Pixel rules every UI worker is briefed with: [pixel-rules.md](./pixel-rules.md).

## 3. Conventions (one line each; full text where named)
- Commits: Conventional Commits, `feat(pos): B7, …`, `feat(pos-terminal): T1, …`, `docs(pos): …`; stage by path; no AI attribution (plan.md "Where to pick up").
- A controller reads the Tenant or device at call time, never in its constructor (plan.md "Where to pick up", B4).
- Add a sync command, backend: class, `CommandTypes::COMMANDS`, `sync/commands/<Type>.schema.json`, reducer branch, cases + README (notes-B5.md "How a later slice adds a command").
- Add a command, Dart: class in `commands.dart` + `SyncCommand.parse`, reducer branch, off `deferredCommands`/`deferredFiles`, a `test/sync/cases/<file>_test.dart`, exports (notes-T4.md line 145, "To add a command").
- A Dart/PHP disagreement goes to the notes, never into the contracts (slice-T6.md line 144); the contracts are PHP's.
- Changing the terminal API: regenerate `terminal/openapi.json` and run `tool/client.sh update` in the same change (terminal README "The API client").
- Money in sen, rates in basis points, no floats (plan.md "Money"; `no_floating_point_test.dart`, SyncContractsTest).
- App\Domain stays plain PHP (Arch test); admin records are deactivated, not deleted (routes/admin.php header).
- Shared dev DB `genie_pos`: tell the user before migrating (plan.md "Dev stack"); serve the test DB with PHP's built-in server (notes-T3.md).
- Run PIN checks off the UI isolate (`Isolate.run`, notes-T2.md "For T3 and on").
- Times: every column `timestamptz(3)`; hand a `DateTimeInterface` to Eloquent or the query builder as it is (the pgsql grammar writes `Y-m-d H:i:s.vP`, App\Database); documents `Time::format`, APIs `Timestamp::format` (UTC, ms); never format a time for SQL yourself (slice-B16.md).
- Slice maps, notes and verifier reports live beside the plan: `slice-<id>.md`, `notes-<id>.md`, `verify-<id>.md`.

## 4. "For later slices", by slice

| Slice | Notes | Gist |
|---|---|---|
| B2 | notes-B2.md "What each later slice calls" | How B5/B6/B10 price lines, merge, check totals and round cash with the B2 classes. |
| B3b | notes-B3b.md "Left over / for later slices" | Staff item shape, `Role::can()` + `CurrentDevice` for approvals, 409 `conflict` on unique races. |
| B4 | notes-B4.md "Classes later slices use" | Table of catalogue classes: Channel, Daypart, ItemBadge, DiscountSchedule, ReasonKind, FloorBoard. |
| B5 | notes-B5.md "How a later slice adds a command", "What each later slice does" | The five steps to add a command; what B6/B7 change in orders and CommandProcessor. |
| B6 | notes-B6.md | Drawer gets `received - change`; `order_has_payment` blocks edits (refunds are B8's); split parts reuse PaymentTaken. |
| B7 | notes-B7.md | Refunds filed by business date into DayRecords and the drawer; Dart must pass day/drawer/clock cases. |
| B8 | notes-B8.md "What later slices need" | RefundCalculator for split refunds, OrderRefunded event allocation for B11, voided/refund fields for B13. |
| B9 | notes-B9.md | Dart must mirror the seven table commands, `merged` status, new order document keys. |
| B10 | notes-B10.md | Dart must mirror SplitSet/SplitCleared, `split` on the order, PaymentTaken `part_id`/`receipt_token`, new flags. |
| B11 | notes-B11.md | Member routes and codes for T11; training queues no CDP event; ADR-050 member line. |
| B12a | notes-B12a.md | Dart `Round.status`, RoundStatusSet/RoundUncollected rules, `round_not_found`. |
| B13a | notes-B13a.md | The loader reads `pipeline/examples`; cursors per outlet; 409 `cursor_ahead`; training filter in PipelineReads. |
| B13b | notes-B13b.md | dbt staging must not expect combo/voucher columns; refunds keyed per order; the end-to-end load. |
| B14a | notes-B14a.md | ADR-050 numbering and buyer-security lines; what T17 (app), B14c (TaxInvoices issue) and B14b (sandbox) need. |
| B14c | notes-B14c.md | Empty at this commit (in progress). |
| B15 | notes-B15.md | Superseded by B15r: read B15r's. |
| B15r | notes-B15r.md "For later slices (copied from slice-B15r.md)" | Dart training catch-up (must / no longer), B15r before B4b, ADR-050 and plan lines. |
| T1 | notes-T1.md "Left for later" | Cash & Setup dual rail (T7), signing and hosts, MS/ZH review, macOS-only goldens. |
| T2 | notes-T2.md "For T3 and on" | PIN hash off-isolate, sync reducer builds on Line/LineMergeKey/BillCalculator, split weights for T10. |
| T3 | notes-T3.md | `requestApproval`, staff menu anchoring, PIN pad pieces, the staff/device/day providers; what T4 extends. |
| T4 | notes-T4.md "For T6 and later", "For later slices" | Drawer from context on PaymentTaken, outlet tz, adding a command; `SyncOutbox.submit` and stores for T5–T9. |
| T5 | notes-T5.md | Shared menu/reason/stepper widgets, TicketController's takeaway-only scope, `runTicketAction`, store widget tests. |
| T6 | notes-T6.md | `cash_without_drawer` until T7, `checkout/:orderId` for T9, split for T10, member strip for T11, print for T12. |
| T9 | notes-T9.md "For the screens (T9c–T9h)", slice-T9.md "Seams between parts" | Table actions, `seatAt`, the floor's viewport and toast placement; test helpers `floor_fixtures.dart`, `floor_screen.dart` (`pumpFloor`). |
| T11 | notes-T11.md | `order.member` holds an ID only (T12, T13); practice orders take no member (T16); adding a member after payment. |
| T15a | notes-T15a.md | Practice cards (T16), online cards and the tab's badge (T15c), kitchen printing (T12), clearing rounds at close (backend). |
| T15b | notes-T15b.md | POS only for an outlet without connected channels; the Order screen's search doesn't fold accents. |
