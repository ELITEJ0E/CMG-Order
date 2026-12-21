import 'dart:convert';

import 'package:drift/drift.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/local_context.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'practice_store.g.dart';

/// The practice orders of this tablet (T16): the only door to them, and it
/// takes nothing else. It is given the database and no outbox, engine or
/// API, so a practice order can't be sent.
///
/// Its commands are applied with the same reducers as real ones and not
/// kept: they take no device sequence, so the outbox has no gap, and
/// nothing is left to send.
class PracticeStore {
  new({
    required this._database,
    this._now = DateTime.now,
    String Function()? newCommandId,
  }) : _newCommandId = newCommandId ?? newId;

  final AppDatabase _database;
  AppDatabase get _db => _database;
  final DateTime Function() _now;
  final String Function() _newCommandId;

  /// How long a practice order stays after it was opened.
  static const keep = Duration(days: 30);

  /// Applies [commands] in order to the practice orders of training session
  /// [sessionId], made by [staffId] (with a manager's [approval], for a gated
  /// action). All or none, in one transaction. Answers each command's order
  /// as it now stands (a merge's: the target's; both are stored).
  ///
  /// The till's open session is read in the same transaction: unless it is
  /// [sessionId], `training_mode`, and nothing is stored. A command the
  /// reducers refuse throws its [CommandRejected]: a real order is not here
  /// (`order_not_found`), and an order opened without the session is
  /// `training_mode`. A [StateError] while not paired.
  Future<List<OrderDocument>> submit(
    String sessionId,
    List<OrderCommand> commands, {
    required String staffId,
    CommandApproval? approval,
  }) => _db.transaction(() async {
    var context = await loadPracticeContext(_db);
    if (context == null) throw StateError('The tablet is not paired.');
    if (context.terminal.trainingSessionId != sessionId) {
      throw CommandRejected(
        RejectionCode.trainingMode,
        message: 'Training session $sessionId is not open on this counter.',
      );
    }

    final at = _now();
    final changed = <String, OrderDocument>{};
    final answers = <OrderDocument>[];

    Future<OrderDocument?> current(String id) async {
      try {
        return changed[id] ?? await read(id);
      } on FormatException {
        throw StateError("Practice order $id is one this app can't read.");
      }
    }

    void apply(OrderDocument order) {
      changed[order.id] = order;
      context = contextWith(context!, order);
    }

    for (final command in commands) {
      final envelope = CommandEnvelope.of(
        command,
        commandId: _newCommandId(),
        // Not the device's: the envelope asks for one, and nothing is sent.
        sequence: 1,
        occurredAt: at,
        staffId: staffId,
        approval: approval,
      );
      if (command is OrdersMerged) {
        final (into, from) = SyncReducers.applyMerge(
          await current(command.orderId),
          await current(command.sourceOrderId),
          envelope,
          context!,
        );
        apply(into);
        apply(from);
        answers.add(into);
        continue;
      }
      final order = SyncReducers.apply(
        await current(command.orderId),
        envelope,
        context!,
      ) as OrderDocument;
      apply(order);
      answers.add(order);
    }

    for (final order in changed.values) {
      await _save(order, sessionId);
    }
    return answers;
  });

  Future<void> _save(OrderDocument order, String sessionId) async {
    if (order.trainingSessionId != sessionId) {
      throw StateError(
        'Order ${order.id} is not of training session $sessionId.',
      );
    }
    await _db
        .into(_db.practiceOrders)
        .insertOnConflictUpdate(
          PracticeOrder(
            id: order.id,
            trainingSessionId: sessionId,
            counterId: order.counterId,
            businessDate: order.businessDate,
            number: order.number,
            displayNumber: order.displayNumber,
            type: order.type.value,
            status: order.status.value,
            openedAt: order.openedAt,
            closedAt: order.closedAt,
            changedAt: order.changedAt,
            document: jsonEncode(order.toJson()),
          ),
        );
  }

  /// The practice order, of any session; null when there is none. A
  /// [FormatException] when it is one this app cannot read.
  Future<OrderDocument?> read(String id) async {
    final row = await _byId(id).getSingleOrNull();
    return row == null
        ? null
        : OrderDocument.fromJson(jsonDecode(row.document));
  }

  /// [read] as it changes; null also for one this app cannot read.
  Stream<OrderDocument?> watchOrder(String id) =>
      _byId(id)
          .watchSingleOrNull()
          .map((row) => row == null ? null : _try(row));

  /// The session's open and held orders, oldest first, as
  /// `RecordStore.watchOpenOrders` gives the outlet's.
  Stream<List<OrderDocument>> watchOpenOrders(String sessionId) =>
      _open(sessionId).watch().map(_readAll);

  /// [watchOpenOrders] once, as the store has them now.
  Future<List<OrderDocument>> openOrders(String sessionId) async =>
      _readAll(await _open(sessionId).get());

  /// The session's orders with a round the kitchen has not handed over, as
  /// `RecordStore.watchKitchenOrders` gives the outlet's.
  Stream<List<OrderDocument>> watchKitchenOrders(String sessionId) =>
      _ofSession(sessionId, [
        for (final status in OrderStatus.values)
          if (status.hasKitchenRounds) status,
      ]).watch().map(
        (rows) => [
          for (final order in _readAll(rows))
            if (order.rounds.any((r) => r.inKitchen)) order,
        ],
      );

  /// The number of this counter's next practice order on [businessDate]: one
  /// more than the highest kept, from 1. A [StateError] while not paired.
  Future<int> nextNumber(String businessDate) async {
    final device = await _db.select(_db.devices).getSingleOrNull();
    if (device == null) throw StateError('The tablet is not paired.');
    final highest = _db.practiceOrders.number.max();
    final last =
        await (_db.selectOnly(_db.practiceOrders)
              ..addColumns([highest])
              ..where(
                _db.practiceOrders.counterId.equals(device.counterId) &
                    _db.practiceOrders.businessDate.equals(businessDate),
              ))
            .map((row) => row.read(highest))
            .getSingle();
    return (last ?? 0) + 1;
  }

  /// Deletes the orders opened more than [keep] before [now], but those of
  /// the open session. Answers how many went.
  Future<int> prune(DateTime now) => _db.transaction(() async {
    final device = await _db.select(_db.devices).getSingleOrNull();
    final open = device == null
        ? null
        : await openTrainingSession(_db, device.id).getSingleOrNull();
    return await (_db.delete(_db.practiceOrders)..where(
          (o) =>
              o.openedAt.isSmallerThanValue(now.subtract(keep)) &
              o.trainingSessionId.equals(open?.id ?? '').not(),
        ))
        .go();
  });

  /// How many practice orders the tablet keeps, as it changes: those
  /// practice history lists, of every session (merged ones are not).
  Stream<int> watchCount() => _counted().watchSingle();

  /// [watchCount] once.
  Future<int> count() => _counted().getSingle();

  Selectable<int> _counted() {
    final count = _db.practiceOrders.id.count();
    return (_db.selectOnly(_db.practiceOrders)
          ..addColumns([count])
          ..where(
            _db.practiceOrders.status.equals(OrderStatus.merged.value).not(),
          ))
        .map((row) => row.read(count)!);
  }

  /// Deletes every practice order, for good; answers how many went.
  /// `training_mode` while a session is open: its orders are in use.
  Future<int> clear() => _db.transaction(() async {
    final device = await _db.select(_db.devices).getSingleOrNull();
    final open = device == null
        ? null
        : await openTrainingSession(_db, device.id).getSingleOrNull();
    if (open != null) {
      throw CommandRejected(
        RejectionCode.trainingMode,
        message: 'Training session ${open.id} is open: end it first.',
      );
    }
    return await _db.delete(_db.practiceOrders).go();
  });

  /// The practice orders history lists, newest first: every one kept but
  /// the merged, and the open orders of the session open now (still on its
  /// tickets). [statuses] narrows it; null for all.
  Future<List<OrderDocument>> history({List<OrderStatus>? statuses}) =>
      _db.transaction(() async {
        final device = await _db.select(_db.devices).getSingleOrNull();
        final open = device == null
            ? null
            : await openTrainingSession(_db, device.id).getSingleOrNull();
        const unfinished = [OrderStatus.open, OrderStatus.held];
        final rows =
            await (_db.select(_db.practiceOrders)
                  ..where((o) {
                    var kept = o.status.equals(OrderStatus.merged.value).not();
                    if (statuses != null) {
                      kept =
                          kept &
                          o.status.isIn([for (final s in statuses) s.value]);
                    }
                    if (open != null) {
                      kept =
                          kept &
                          (o.trainingSessionId.equals(open.id).not() |
                              o.status.isIn([
                                for (final s in unfinished) s.value,
                              ]).not());
                    }
                    return kept;
                  })
                  ..orderBy([
                    (o) => OrderingTerm.desc(o.openedAt),
                    (o) => OrderingTerm.desc(o.id),
                  ]))
                .get();
        return _readAll(rows);
      });

  SimpleSelectStatement<$PracticeOrdersTable, PracticeOrder> _byId(String id) =>
      _db.select(_db.practiceOrders)..where((o) => o.id.equals(id));

  SimpleSelectStatement<$PracticeOrdersTable, PracticeOrder> _open(
    String sessionId,
  ) => _ofSession(sessionId, const [OrderStatus.open, OrderStatus.held]);

  SimpleSelectStatement<$PracticeOrdersTable, PracticeOrder> _ofSession(
    String sessionId,
    List<OrderStatus> statuses,
  ) => _db.select(_db.practiceOrders)
    ..where(
      (o) =>
          o.trainingSessionId.equals(sessionId) &
          o.status.isIn([for (final status in statuses) status.value]),
    )
    ..orderBy([
      (o) => OrderingTerm.asc(o.openedAt),
      (o) => OrderingTerm.asc(o.id),
    ]);

  static List<OrderDocument> _readAll(List<PracticeOrder> rows) => [
    for (final row in rows) ?_try(row),
  ];

  static OrderDocument? _try(PracticeOrder row) {
    try {
      return OrderDocument.fromJson(jsonDecode(row.document));
    } on FormatException {
      return null;
    }
  }
}

@Riverpod(keepAlive: true)
PracticeStore practiceStore(Ref ref) => PracticeStore(
  database: ref.watch(appDatabaseProvider),
  now: ref.watch(clockProvider),
);

/// The open and held practice orders of training session [sessionId].
@Riverpod(keepAlive: true)
Stream<List<OrderDocument>> practiceOpenOrders(Ref ref, String sessionId) =>
    ref.watch(practiceStoreProvider).watchOpenOrders(sessionId);

/// The practice orders of training session [sessionId] with a round not
/// handed over.
@Riverpod(keepAlive: true)
Stream<List<OrderDocument>> practiceKitchenOrders(Ref ref, String sessionId) =>
    ref.watch(practiceStoreProvider).watchKitchenOrders(sessionId);

/// How many practice orders the tablet keeps (Counter & modes' clearing
/// row).
@riverpod
Stream<int> practiceCount(Ref ref) =>
    ref.watch(practiceStoreProvider).watchCount();
