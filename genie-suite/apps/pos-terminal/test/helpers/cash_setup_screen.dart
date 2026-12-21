import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/money_keypad.dart';
import 'package:pos_terminal/core/widgets/pin_pad.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/cash_setup/data/end_of_day_repository.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/cash_setup/domain/device_status.dart';
import 'package:pos_terminal/features/cash_setup/domain/end_of_day.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';

import 'cash_fixtures.dart';
import 'catalog_fixtures.dart';
import 'order_screen.dart';
import 'pump_app.dart';
import 'staff_fixtures.dart';

/// Cash & Setup as the prototype's screenshots draw it (f06–f08, g01–g14):
/// the business day Mon 30 Nov 2026, this counter's drawer, and the rail's
/// badges ("3" history rows, End of day "3 open", Devices "1 issue").

/// The screenshots' business day.
final hubDay = DateTime(2026, 11, 30);

/// [hubDay] as the records write it.
const hubDate = '2026-11-30';

/// f06 / g13's movements: the float (10:02 am, Aisyah R.), the drawer
/// opened for change money (11:40 am, Faizal R.) and the pickup of
/// RM 800.00 (1:15 pm, Faizal R.; g13 shows it with no reason).
List<Map<String, Object?>> hubMovements() {
  DateTime at(int hour, int minute) =>
      DateTime.utc(hubDay.year, hubDay.month, hubDay.day, hour - 8, minute);
  return [
    movementJson(
      kind: MovementKind.openingFloat,
      amount: 20000,
      staffId: aisyah.id,
      approvedBy: faizal.id,
      at: at(10, 2),
    ),
    movementJson(
      kind: MovementKind.noSale,
      amount: 0,
      reason: 'change money',
      staffId: faizal.id,
      approvedBy: faizal.id,
      at: at(11, 40),
    ),
    movementJson(
      kind: MovementKind.cashPickup,
      amount: 80000,
      staffId: faizal.id,
      approvedBy: faizal.id,
      at: at(13, 15),
    ),
  ];
}

/// f06's drawer session on this counter: RM 1,487.45 expected; [counted]
/// by Aisyah R. at 10:30 pm when given.
///
/// [businessDate] moves the session to another day (g08's Sun 29 Nov); its
/// times stay.
Map<String, Object?> hubSessionJson({
  int? counted,
  String? varianceReason,
  String businessDate = hubDate,
}) => drawerSessionJson(
  businessDate: businessDate,
  // The app's paired outlet, so the drawer actions' commands find it.
  outletId: testDevice().outletId,
  counterId: testDevice().counterId,
  movements: [
    ...hubMovements(),
    if (counted != null)
      movementJson(
        kind: MovementKind.count,
        amount: counted,
        reason: varianceReason,
        staffId: aisyah.id,
        approvedBy: faizal.id,
        at: DateTime.utc(hubDay.year, hubDay.month, hubDay.day, 14, 30),
      ),
  ],
  counted: counted,
  varianceReason: varianceReason,
);

/// g06's devices, as far as the rail's badge needs them: the barcode
/// scanner not connected. T7e's g06 golden gives the six.
const hubDevices = [
  DeviceStatus(name: 'Receipt printer', ready: true),
  DeviceStatus(name: 'Barcode scanner', ready: false),
];

/// g09's open clock entries on this counter: Aisyah R. in since 9:56 am
/// and Priya S. since 11:30 am, Mon 30 Nov.
List<Map<String, Object?>> hubClockEntries() => [
  for (final (staff, hour, minute, id) in [
    (aisyah, 9, 56, '0193a5c0-0000-7000-8000-00000000c1a1'),
    (priya, 11, 30, '0193a5c0-0000-7000-8000-00000000c1a2'),
  ])
    clockEntryJson(
      // UUIDv7s: clocking one out sends its ID.
      id: id,
      staffId: staff.id,
      businessDate: hubDate,
      outletId: testDevice().outletId,
      counterId: testDevice().counterId,
      clockedInAt: DateTime.utc(2026, 11, 30, hour - 8, minute),
    ),
];

/// Puts clock entries [entries] in the store, as the feed would.
Future<void> seedClockEntries(
  WidgetTester tester,
  ProviderContainer container,
  List<Map<String, Object?>> entries,
) async {
  final records = container.read(recordStoreProvider);
  for (final json in entries) {
    await pumpUntilDone(
      tester,
      records.saveLocal(RecordDocument.fromJson(RecordType.clockEntry, json)),
    );
  }
  await tester.pumpAndSettle();
}

/// g06's six devices: the barcode scanner not connected, the kitchen
/// printer at 192.168.1.41.
const g06Devices = [
  DeviceStatus(name: 'Receipt printer', ready: true),
  DeviceStatus(name: 'Card terminal', ready: true),
  DeviceStatus(name: 'Kitchen printer', ready: true, caption: '192.168.1.41'),
  DeviceStatus(name: 'Barcode scanner', ready: false),
  DeviceStatus(name: 'Cash drawer', ready: true),
  DeviceStatus(name: 'Customer screen', ready: true),
];

/// End of day showing [view] (and [problem]) without loading it: opening
/// the section reads nothing.
class ShownEndOfDay extends EndOfDay {
  new(this.view, {this.problem});

  final EndOfDayView? view;
  final EndOfDayProblem? problem;

  @override
  EndOfDayState build(String date) =>
      EndOfDayState(view: view, problem: problem);

  @override
  Future<void> load() async {}
}

/// End of day's Day summary as g01, g07 and g02 show it: gross sales
/// RM 4,820.50, cash expected RM 1,487.45, card and e-wallet RM 3,535.90,
/// 142 orders.
Map<String, Object?> hubSummaryJson({String date = hubDate}) =>
    daySummaryJson(businessDate: date, gross: 482050);

/// The summary report's figures (g03): net sales RM 6,214.80, 331 bills,
/// cash RM 1,912.40, cards and e-wallets RM 4,302.40, discounts RM 186.20,
/// 3 orders voided or refunded (RM 52.10).
Map<String, Object?> reportSummaryJson({String date = hubDate}) =>
    daySummaryJson(
      businessDate: date,
      completed: 331,
      gross: 640100,
      discount: 18620,
      cash: 191240,
      card: 356650,
      refundTotal: 5210,
    );

/// g01's answer for [date]: three blocking checks failing.
EndOfDayView openChecksView({String date = hubDate}) => EndOfDayView.of(
  businessDate: date,
  checks: [for (final json in openChecksJson()) EndOfDayCheck.fromJson(json)],
  summary: DaySummary.fromJson(hubSummaryJson(date: date)),
);

/// g07's answer for [date]: every check passed.
EndOfDayView clearChecksView({String date = hubDate}) => EndOfDayView.of(
  businessDate: date,
  checks: [for (final json in clearChecksJson()) EndOfDayCheck.fromJson(json)],
  summary: DaySummary.fromJson(hubSummaryJson(date: date)),
);

/// The g02 Z-report of [date] (Z-20261130-01 for Mon 30 Nov): closed by
/// Aisyah R. with Faizal R.'s approval at 10:42 pm, the hub's figures.
ZReport hubZReport({String date = hubDate}) => ZReport.fromJson(
  zReportJson(
    businessDate: date,
    summary: hubSummaryJson(date: date),
  ),
);

/// The end-of-day endpoints as a test sets them: End of day's [answers] by
/// date, the close's [closeAnswer] (a Z-report, or a [CloseFailure] to
/// throw), the [zReports] and the summary report's [summaries] by date (an
/// [ApiFailure] throws). Records [closes] and [summaryReads].
class FakeEndOfDayRepository implements EndOfDayRepository {
  final answers = <String, EndOfDayAnswer>{};
  Object? closeAnswer;
  final zReportsByDate = <String, List<ZReport>>{};
  final summaries = <String, Object>{};
  final closes = <({String date, String approverId, String? reason})>[];
  final summaryReads = <({String date, String? counterId})>[];

  /// The dates End of day was read for, in order.
  final reads = <String>[];

  @override
  Future<EndOfDayAnswer> endOfDay(String date) async {
    reads.add(date);
    return answers[date] ??
        (throw const ApiUnreachable(kind: DioExceptionType.connectionError));
  }

  @override
  Future<ZReport> close(
    String date, {
    required String staffId,
    required String approverId,
    required String? reason,
    required String idempotencyKey,
  }) async {
    closes.add((date: date, approverId: approverId, reason: reason));
    return switch (closeAnswer) {
      final ZReport report => report,
      final CloseFailure failure => throw failure,
      _ => throw const CloseOffline(),
    };
  }

  @override
  Future<List<ZReport>> zReports(String date) async =>
      zReportsByDate[date] ?? const [];

  @override
  Future<DaySummary> summary({required String date, String? counterId}) async {
    summaryReads.add((date: date, counterId: counterId));
    return switch (summaries[counterId == null ? date : '$date/$counterId']) {
      final DaySummary summary => summary,
      final ApiFailure failure => throw failure,
      _ => throw const ApiUnreachable(kind: DioExceptionType.connectionError),
    };
  }
}

/// End of day's answer of [date] from [checks] and the hub's summary.
EndOfDayAnswer hubAnswer(
  List<Map<String, Object?>> checks, {
  String date = hubDate,
}) => EndOfDayAnswer(
  businessDate: date,
  status: 'open',
  checks: [for (final json in checks) EndOfDayCheck.fromJson(json)],
  summary: DaySummary.fromJson(hubSummaryJson(date: date)),
);

/// Pumps the app on Cash & Setup's [section], with [sessions] (f06's by
/// default) in the store, the day [businessDay] (Mon 30 Nov open), End of
/// day's last answer [endOfDay] (g01's) and [endOfDayProblem] shown without
/// loading, or with [repository] End of day's real loads and close through
/// it; the devices [devices] and the Hungry House catalogue (its drawer
/// and close reasons) unless [catalog].
Future<ProviderContainer> pumpCashSetup(
  WidgetTester tester, {
  CashSetupSection section = CashSetupSection.drawer,
  List<Map<String, Object?>>? sessions,
  BusinessDayState? businessDay,
  EndOfDayView? endOfDay,
  bool noEndOfDay = false,
  EndOfDayProblem? endOfDayProblem,
  FakeEndOfDayRepository? repository,
  List<DeviceStatus> devices = hubDevices,
  NavLayout layout = NavLayout.topBar,
  bool training = false,
  Catalog? catalog,
  List<Override> overrides = const [],
}) async {
  final container = await pumpPosApp(
    tester,
    catalog: catalog ?? hungryHouseCatalog(),
    layout: layout,
    businessDay: businessDay ?? BusinessDayOpen(hubDay),
    overrides: [
      // With a [repository], End of day reads and closes through it.
      if (repository != null)
        endOfDayRepositoryProvider.overrideWithValue(repository)
      else
        endOfDayProvider.overrideWith2(
          (_) => ShownEndOfDay(
            noEndOfDay ? null : (endOfDay ?? openChecksView()),
            problem: endOfDayProblem,
          ),
        ),
      deviceStatusListProvider.overrideWithBuild((ref, _) => devices),
      if (training) trainingModeProvider.overrideWithBuild((ref, _) => true),
      ...overrides,
    ],
  );
  final records = container.read(recordStoreProvider);
  for (final json in sessions ?? [hubSessionJson()]) {
    await pumpUntilDone(
      tester,
      records.saveLocal(
        RecordDocument.fromJson(RecordType.drawerSession, json),
      ),
    );
  }
  container.read(routerProvider).go(section.path);
  await tester.pumpAndSettle();
  return container;
}

/// Taps [keys] on the money keypad ("8", "00", "⌫" for backspace).
Future<void> typeMoney(WidgetTester tester, List<String> keys) async {
  final keypad = find.byType(MoneyKeypad);
  for (final key in keys) {
    await tester.tap(
      key == '⌫'
          ? find.descendant(of: keypad, matching: find.byType(KeypadFlatKey))
          : find.descendant(of: keypad, matching: find.text(key)),
    );
    await tester.pump();
  }
  await tester.pumpAndSettle();
}

/// Taps Current drawer's button [label] ("Cash pickup", "Count & close
/// drawer") and waits for its dialog.
Future<void> startDrawerButton(WidgetTester tester, String label) async {
  await tester.tap(find.widgetWithText(PosButton, label));
  await tester.pumpAndSettle();
}
