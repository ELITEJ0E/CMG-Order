import 'dart:convert';

import 'package:drift/drift.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';

/// What the reducers read besides the record, from the local store: the
/// device as the terminal (in training while its own training session is
/// open, B15), the catalogue's settings, items, discounts and tender
/// options, the outlet's staff, and the outlet's records as this device has
/// them. Null while the tablet is not paired.
/// Tax invoices are offered as `GET /device` last said (`tax_invoices`).
///
/// Without a catalogue there are no settings: the order reducer then
/// refuses with a [StateError] (no screen sells before the first fetch).
Future<ReducerContext?> loadReducerContext(AppDatabase db) async {
  final shared = await _sharedContext(db);
  if (shared == null) return null;
  return shared.copyWith(
    orders: [
      for (final order in await db.select(db.storedOrders).get())
        _outletOrder(
          id: order.id,
          counterId: order.counterId,
          businessDate: order.businessDate,
          number: order.number,
          status: order.status,
          document: order.document,
        ),
    ],
    businessDays: [
      for (final day in await db.select(db.storedBusinessDays).get())
        if (BusinessDayStatus.values.tryByValue(day.status) case final status?)
          OutletBusinessDay(day.businessDate, status),
    ],
    drawers: [
      for (final drawer in await db.select(db.storedDrawerSessions).get())
        if (DrawerStatus.values.tryByValue(drawer.status) case final status?)
          OutletDrawer(
            id: drawer.id,
            counterId: drawer.counterId,
            status: status,
          ),
    ],
    clockEntries: [
      for (final entry in await db.select(db.storedClockEntries).get())
        OutletClockEntry(
          id: entry.id,
          staffId: entry.staffId,
          clockedOut: entry.clockedOutAt != null,
        ),
    ],
  );
}

/// What the reducers read for a practice order (T16): the device,
/// catalogue and staff of [loadReducerContext], with the tablet's practice
/// orders alone. No real order, business day, drawer or clock entry is in
/// it: practice neither reads nor touches them. Null while not paired.
Future<ReducerContext?> loadPracticeContext(AppDatabase db) async {
  final shared = await _sharedContext(db, practice: true);
  if (shared == null) return null;
  return shared.copyWith(
    orders: [
      for (final order in await db.select(db.practiceOrders).get())
        _outletOrder(
          id: order.id,
          counterId: order.counterId,
          businessDate: order.businessDate,
          number: order.number,
          status: order.status,
          document: order.document,
        ),
    ],
  );
}

/// The device's own open training session; null while it is not in training.
/// The server allows one open session per device; were there two, the
/// latest. Read from the row, not its document: one this app can't read
/// still puts the till in training. Both contexts and the till's mode
/// (`trainingSessionIdProvider`) ask this one query, so they can't disagree.
SimpleSelectStatement<$StoredTrainingSessionsTable, StoredTrainingSession>
openTrainingSession(AppDatabase db, String deviceId) =>
    db.select(db.storedTrainingSessions)
      ..where((t) => t.deviceId.equals(deviceId) & t.endedAt.isNull())
      ..orderBy([(t) => OrderingTerm.desc(t.changedAt)])
      ..limit(1);

/// What both contexts hold: the terminal in its mode of now, the catalogue
/// and the staff.
Future<ReducerContext?> _sharedContext(
  AppDatabase db, {
  bool practice = false,
}) async {
  final device = await db.select(db.devices).getSingleOrNull();
  if (device == null) return null;
  final row = await db.select(db.storedCatalogs).getSingleOrNull();
  final catalog = row == null || row.outletId != device.outletId
      ? null
      : Catalog.tryFromRow(row);
  final training = await openTrainingSession(db, device.id).getSingleOrNull();

  return ReducerContext(
    practice: practice,
    terminal: Terminal(
      deviceId: device.id,
      outletId: device.outletId,
      counterId: device.counterId,
      counterNumber: device.counterNumber,
      trainingSessionId: training?.id,
    ),
    taxInvoicesOffered: device.taxInvoices,
    membersOffered: device.members,
    settings: catalog?.outletSettings(device.outletTimezone),
    items: catalog?.reducerItems() ?? const [],
    discounts: catalog?.reducerDiscounts() ?? const [],
    tenderOptions: catalog?.reducerTenderOptions() ?? const [],
    tables: catalog?.reducerTables() ?? const [],
    staff: [
      for (final member in await db.select(db.staffMembers).get())
        SyncStaffMember(
          id: member.id,
          // A role a newer backend adds holds no approvals here: the
          // server's flags decide, and its document replaces this one.
          role: Role.values.tryByValue(member.role) ?? Role.cashier,
        ),
    ],
  );
}

/// [context] as this device's stored commands for [ref] fold in it.
///
/// Out of training, whatever the till's mode is now: every command in the
/// outbox was made outside it (the reducers refuse the others), and one
/// refused in the fold would be missing from the screens, such as a payment
/// the cashier would then take again. A stored `TrainingStarted` also folds
/// again without its own session in the way (`training_in_progress`).
///
/// A drawer's fold starts from the server's document, before its own
/// `DrawerOpened`, so its own local copy must not read as the counter's open
/// drawer (`drawer_already_open`).
ReducerContext foldContext(ReducerContext context, RecordRef ref) =>
    context.copyWith(
      terminal: context.terminal.inSession(null),
      drawers: ref.type != RecordType.drawerSession
          ? null
          : [
              for (final drawer in context.drawers)
                if (drawer.id != ref.id) drawer,
            ],
    );

/// [context] with [record] as it now stands, for the next command applied
/// in the same run (a second order's number, a day just opened, the
/// device's training session started or ended).
ReducerContext contextWith(ReducerContext context, RecordDocument record) {
  List<T> replaced<T>(List<T> list, bool Function(T) same, T? now) => [
    for (final each in list)
      if (!same(each)) each,
    ?now,
  ];

  final terminal = context.terminal;
  return context.copyWith(
    terminal:
        record is TrainingSessionDocument &&
            record.deviceId == terminal.deviceId
        ? terminal.inSession(record.isOpen ? record.id : null)
        : terminal,
    orders: record is OrderDocument
        ? replaced(
            context.orders,
            (o) => o.id == record.id,
            OutletOrder(
              id: record.id,
              counterId: record.counterId,
              businessDate: record.businessDate,
              number: record.number,
              receiptToken: record.receiptToken,
              paymentReceiptTokens: [
                for (final payment in record.payments) ?payment.receiptToken,
              ],
              tableId: record.tableId,
              status: record.status,
            ),
          )
        : context.orders,
    businessDays: record is BusinessDayDocument
        ? replaced(
            context.businessDays,
            (d) => d.businessDate == record.businessDate,
            OutletBusinessDay(record.businessDate, record.status),
          )
        : context.businessDays,
    drawers: record is DrawerSessionDocument
        ? replaced(
            context.drawers,
            (d) => d.id == record.id,
            OutletDrawer(
              id: record.id,
              counterId: record.counterId,
              status: record.status,
            ),
          )
        : context.drawers,
    clockEntries: record is ClockEntryDocument
        ? replaced(
            context.clockEntries,
            (e) => e.id == record.id,
            OutletClockEntry(
              id: record.id,
              staffId: record.staffId,
              clockedOut: record.clockedOutAt != null,
            ),
          )
        : context.clockEntries,
  );
}

/// An order, real or practice, as the reducers see the others, read from its
/// row and its document: its number, its e-receipt tokens (the order's and its
/// payments', a split part's own, so the reducer flags a token another
/// order has taken as the server does), and its table and status (a table
/// another open order sits at, `table_occupied`). A status this app does
/// not know reads as not open: it takes no table.
OutletOrder _outletOrder({
  required String id,
  required String counterId,
  required String businessDate,
  required int number,
  required String status,
  required String document,
}) {
  final json = jsonDecode(document);
  final fields = json is Map<String, Object?>
      ? json
      : const <String, Object?>{};
  String? text(Object? value) => value is String ? value : null;
  final payments = fields['payments'];
  return OutletOrder(
    id: id,
    counterId: counterId,
    businessDate: businessDate,
    number: number,
    receiptToken: text(fields['receipt_token']),
    paymentReceiptTokens: [
      if (payments is List<Object?>)
        for (final payment in payments)
          if (payment is Map<String, Object?>) ?text(payment['receipt_token']),
    ],
    tableId: text(fields['table_id']),
    status: OrderStatus.values.tryByValue(status) ?? OrderStatus.cancelled,
  );
}
