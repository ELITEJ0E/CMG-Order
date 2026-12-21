import 'package:collection/collection.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/features/cash_setup/data/end_of_day_repository.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

export 'package:pos_terminal/features/cash_setup/data/end_of_day_repository.dart'
    show
        CloseAlreadyClosed,
        CloseBlocked,
        CloseFailed,
        CloseFailure,
        CloseInTraining,
        CloseNotAllowed,
        CloseNotOpen,
        CloseOffline;

part 'end_of_day.g.dart';

/// How End of day draws a check row (call 11).
enum EndOfDayRowState {
  /// A blocking check that fails: amber, its line and its action.
  failing,

  /// A blocking check that passed: its title and "Done".
  done,

  /// A check that never blocks ("Ready & automatic"): its line, then
  /// "Done" (cash pickups) or "Auto" (card settlement).
  automatic,
}

/// What a failing row's button does.
enum EndOfDayAction {
  /// View orders → the Orders tab (T15 lands it on the pickup list).
  viewOrders,

  /// Count drawer → Current drawer, the count dialog open when the row
  /// names this counter.
  countDrawer,

  /// Clock out → Clock out staff (g09).
  clockOut,
}

/// One row of End of day, from one of the server's checks.
///
/// The screen words it by [known] (the table of call 11): its title, and
/// for a failing row the line from [count] (kitchen, orders), [names]
/// (drawers: the counters; staff: who is still clocked in) and for cash
/// pickups [count] and [total]. A check this app does not know ([known]
/// null) keeps its [code] and the server's [note].
@immutable
final class EndOfDayRow {
  new({
    required this.code,
    required this.blocking,
    required this.passed,
    required this.count,
    required this.total,
    required List<String> names,
    required List<String> counterIds,
    required this.note,
  }) : names = List.unmodifiable(names),
       counterIds = List.unmodifiable(counterIds);

  factory of(EndOfDayCheck check) {
    final known = check.known;
    return EndOfDayRow(
      code: check.code,
      blocking: check.blocking,
      passed: check.passed,
      count: known == EndOfDayCheckCode.kitchenCleared
          ? _ordersOf(check)
          : check.count,
      total: check.total,
      names: [for (final item in check.items) ?_nameOf(known, item)],
      counterIds: [
        if (known == EndOfDayCheckCode.drawersCounted)
          for (final item in check.items) ?_counterId(item),
      ],
      note: check.note,
    );
  }

  final String code;
  final bool blocking;
  final bool passed;

  /// How many fail it: rows of the server's check, but orders rather than
  /// rounds for the kitchen's.
  final int count;

  /// The failing items' total, where one adds up (orders, drawers' expected
  /// cash, pickups).
  final Money? total;

  /// Who or what fails it, as the screen lists them: the counters' names
  /// (`drawers_counted`), the staff's short names (`staff_clocked_out`);
  /// empty for the other checks.
  final List<String> names;

  /// The counters whose drawer is not counted (`drawers_counted`).
  final List<String> counterIds;

  /// The server's note (card settlement's).
  final String? note;

  EndOfDayCheckCode? get known => EndOfDayCheckCode.values.tryByValue(code);

  EndOfDayRowState get state => !blocking
      ? EndOfDayRowState.automatic
      : passed
      ? EndOfDayRowState.done
      : EndOfDayRowState.failing;

  /// The failing row's button; null for a row that passed, never fails, or
  /// is not known.
  EndOfDayAction? get action => state != EndOfDayRowState.failing
      ? null
      : switch (known) {
          EndOfDayCheckCode.kitchenCleared ||
          EndOfDayCheckCode.ordersCleared => EndOfDayAction.viewOrders,
          EndOfDayCheckCode.drawersCounted => EndOfDayAction.countDrawer,
          EndOfDayCheckCode.staffClockedOut => EndOfDayAction.clockOut,
          EndOfDayCheckCode.cashPickups ||
          EndOfDayCheckCode.cardSettlement ||
          null => null,
        };

  static String? _nameOf(EndOfDayCheckCode? known, Map<String, Object?> item) =>
      switch (known) {
        EndOfDayCheckCode.drawersCounted => switch (_counter(item)?['name']) {
          final String name => name,
          _ => null,
        },
        EndOfDayCheckCode.staffClockedOut => switch (item['name']) {
          final String name => name,
          _ => null,
        },
        _ => null,
      };

  /// The orders of the kitchen's check, which lists each round: its count
  /// less the rounds of an order listed already. A round without an order's
  /// ID counts as one.
  static int _ordersOf(EndOfDayCheck check) {
    final ids = [
      for (final item in check.items)
        if (item['order_id'] case final String id) id,
    ];
    return check.count - (ids.length - ids.toSet().length);
  }

  static String? _counterId(Map<String, Object?> item) =>
      switch (_counter(item)?['id']) {
        final String id => id,
        _ => null,
      };

  static Map<String, Object?>? _counter(Map<String, Object?> item) =>
      switch (item['counter']) {
        final Map<String, Object?> counter => counter,
        _ => null,
      };
}

/// End of day as the server last answered it (call 11): the blocking
/// checks ("Pre-close checks") and the others ("Ready & automatic"), each
/// in the prototype's order, and the day's summary.
@immutable
final class EndOfDayView {
  new({
    required this.businessDate,
    required this.closed,
    required List<EndOfDayRow> preClose,
    required List<EndOfDayRow> automatic,
    required this.summary,
  }) : preClose = List.unmodifiable(preClose),
       automatic = List.unmodifiable(automatic);

  /// The view of the server's [checks] and [summary] of [businessDate].
  factory of({
    required String businessDate,
    required List<EndOfDayCheck> checks,
    required DaySummary summary,
    bool closed = false,
  }) {
    final rows = [for (final check in checks) EndOfDayRow.of(check)]
      ..sortBy<num>(_rank);
    return EndOfDayView(
      businessDate: businessDate,
      closed: closed,
      preClose: [
        for (final row in rows)
          if (row.blocking) row,
      ],
      automatic: [
        for (final row in rows)
          if (!row.blocking) row,
      ],
      summary: summary,
    );
  }

  /// [answer]'s view.
  factory ofAnswer(EndOfDayAnswer answer) => EndOfDayView.of(
    businessDate: answer.businessDate,
    checks: answer.checks,
    summary: answer.summary,
    closed: answer.status == 'closed',
  );

  /// The prototype's order; a check this app does not know goes last.
  static const List<EndOfDayCheckCode> order = [
    EndOfDayCheckCode.kitchenCleared,
    EndOfDayCheckCode.ordersCleared,
    EndOfDayCheckCode.drawersCounted,
    EndOfDayCheckCode.staffClockedOut,
    EndOfDayCheckCode.cashPickups,
    EndOfDayCheckCode.cardSettlement,
  ];

  static int _rank(EndOfDayRow row) => switch (row.known) {
    final known? => order.indexOf(known),
    null => order.length,
  };

  /// `yyyy-MM-dd`.
  final String businessDate;

  /// The server says the day is closed already.
  final bool closed;

  final List<EndOfDayRow> preClose;
  final List<EndOfDayRow> automatic;
  final DaySummary summary;

  /// How many blocking checks fail: the pill's "3 need attention" and the
  /// rail's "3 open".
  int get failing =>
      preClose.where((row) => row.state == EndOfDayRowState.failing).length;

  /// No blocking check fails: "Ready to close", and "Close day" closes
  /// with no reason; else "Close with manager PIN" asks one.
  bool get readyToClose => failing == 0;
}

/// Why the last load of End of day got no answer.
enum EndOfDayProblem {
  /// No connection: "Offline" on the Day summary card, or with nothing
  /// loaded yet, "End of day needs a connection to check the day."
  offline,

  /// Another failure (a problem, a body outside the contract).
  failed,
}

/// End of day's state: the server's last answer ([view], null before the
/// first), whether it is loading again, and why the last load failed.
@immutable
final class EndOfDayState {
  const new({this.view, this.loading = false, this.problem});

  final EndOfDayView? view;
  final bool loading;
  final EndOfDayProblem? problem;

  /// The Day summary card's "Offline": the last answer stays.
  bool get offline => problem == EndOfDayProblem.offline;
}

/// End of day of business day [date] (`yyyy-MM-dd`: the open day's, or an
/// earlier day still open). Read and closed on the server only (B7).
///
/// Kept while the app runs, so the rail's badge keeps the last answer. The
/// section calls [load] when it opens, and again after Clock out staff
/// closes or a drawer is counted.
@Riverpod(keepAlive: true)
class EndOfDay extends _$EndOfDay {
  Future<void>? _loading;

  /// The close attempt's `Idempotency-Key`, kept for a retry of the same
  /// attempt (same approver and reason) after an unanswered close.
  ({String key, String approverId, String? reason})? _attempt;

  @override
  EndOfDayState build(String date) => const EndOfDayState();

  /// Sends the outbox first (the device's commands reach the server's
  /// checks), then reads the day again. Offline or failed: the last answer
  /// stays, with [EndOfDayState.problem] saying why.
  Future<void> load() =>
      _loading ??= _load().whenComplete(() => _loading = null);

  Future<void> _load() async {
    state = EndOfDayState(view: state.view, loading: true);
    await ref.read(syncEngineProvider.notifier).syncNow();
    if (!ref.mounted) return;
    try {
      final answer = await ref.read(endOfDayRepositoryProvider).endOfDay(date);
      if (!ref.mounted) return;
      state = EndOfDayState(view: EndOfDayView.ofAnswer(answer));
    } on ApiFailure catch (failure) {
      if (!ref.mounted) return;
      state = EndOfDayState(
        view: state.view,
        problem: failure is ApiUnreachable
            ? EndOfDayProblem.offline
            : EndOfDayProblem.failed,
      );
    }
  }

  /// Closes the day (call 12) with the manager's [approval] and, when a
  /// blocking check fails, the [reason] picked (its label). Sends the
  /// outbox first, then closes; on success keeps the Z-report
  /// ([LastZReport]) and syncs, which brings the closed `business_day`.
  ///
  /// A day another device closed already answers its last Z-report, as a
  /// close would. Throws a [CloseFailure] otherwise: [CloseBlocked] after
  /// loading the day again ("Something changed. Check the day again."),
  /// [CloseOffline] keeping the attempt's key for a retry.
  Future<ZReport> close({required Approval approval, String? reason}) async {
    final staffId = ref.read(signedInStaffProvider)?.id ?? approval.approverId;
    final attempt = _attempt;
    final key =
        attempt != null &&
            attempt.approverId == approval.approverId &&
            attempt.reason == reason
        ? attempt.key
        : newId();
    _attempt = (key: key, approverId: approval.approverId, reason: reason);

    final engine = ref.read(syncEngineProvider.notifier);
    final repository = ref.read(endOfDayRepositoryProvider);
    final lastZReport = ref.read(lastZReportProvider.notifier);
    await engine.syncNow();
    try {
      final report = await repository.close(
        date,
        staffId: staffId,
        approverId: approval.approverId,
        reason: reason,
        idempotencyKey: key,
      );
      _attempt = null;
      lastZReport.keep(report);
      await engine.syncNow();
      return report;
    } on CloseOffline {
      rethrow;
    } on CloseBlocked {
      _attempt = null;
      if (ref.mounted) await load();
      rethrow;
    } on CloseAlreadyClosed {
      _attempt = null;
      await engine.syncNow();
      final ZReport? report;
      try {
        report = await lastZReport.fetch(date);
      } on ApiFailure {
        throw const CloseAlreadyClosed();
      }
      if (report == null) throw const CloseAlreadyClosed();
      return report;
    } on CloseFailure {
      _attempt = null;
      rethrow;
    }
  }
}

/// The last day closed's Z-report, for the Day closed card (call 13): the
/// one the close answered, kept while the app runs; after a restart, the
/// last of `GET business-days/{closed}/z-reports` when online. Null while
/// the day is not closed, or closed and not known here (offline after a
/// restart: "The Z-report shows when back online.").
@Riverpod(keepAlive: true)
class LastZReport extends _$LastZReport {
  ZReport? _kept;

  @override
  Future<ZReport?> build() async {
    final closed = ref.watch(
      businessDayProvider.select(
        (day) => switch (day) {
          BusinessDayClosed(:final closed?) => businessDateOf(closed),
          _ => null,
        },
      ),
    );
    if (closed == null) return null;
    if (_kept case final kept? when kept.businessDate == closed) return kept;
    try {
      return _kept = await _last(closed);
    } on ApiFailure {
      return null;
    }
  }

  /// Keeps [report], the one a close answered.
  void keep(ZReport report) {
    _kept = report;
    state = AsyncData(report);
  }

  /// Reads [date]'s Z-reports and keeps the last (the highest sequence);
  /// null for none. Throws an [ApiFailure].
  Future<ZReport?> fetch(String date) async {
    final last = await _last(date);
    if (last != null) keep(last);
    return last;
  }

  Future<ZReport?> _last(String date) async {
    final reports = await ref.read(endOfDayRepositoryProvider).zReports(date);
    ZReport? last;
    for (final report in reports) {
      if (last == null || report.sequence > last.sequence) last = report;
    }
    return last;
  }
}
