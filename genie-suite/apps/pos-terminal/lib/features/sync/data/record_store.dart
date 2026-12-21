import 'dart:convert';

import 'package:drift/drift.dart';
import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/domain/local_context.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'record_store.g.dart';

typedef Json = Map<String, Object?>;

/// One record as stored: what the screens show ([document]) and what the
/// feed last sent ([serverDocument]), both JSON.
@immutable
class StoredRecord {
  const new({
    required this.ref,
    required this.document,
    required this.serverDocument,
  });

  final RecordRef ref;
  final String document;
  final String? serverDocument;
}

/// The outlet's records (orders, business days, drawer sessions, clock
/// entries, training sessions), each kept as two documents: the server's,
/// as the change feed last sent it, and the one the screens show, which is
/// the server's with this device's commands not yet answered folded on in
/// sequence order.
///
/// The columns beside the documents are read from the document and written
/// with it, never alone.
class RecordStore {
  new(this._database, this._outbox);

  final AppDatabase _database;
  AppDatabase get _db => _database;
  final OutboxStore _outbox;

  /// How long a final record (an order closed, a day closed, a drawer
  /// counted, a clock entry closed, a training session ended) stays after
  /// its last change.
  static const keepFinal = Duration(hours: 48);

  /// The record as stored, or null.
  Future<StoredRecord?> stored(RecordRef ref) async {
    final row = await switch (ref.type) {
      RecordType.order => _byId(_db.storedOrders, ref.id),
      RecordType.businessDay => _byId(_db.storedBusinessDays, ref.id),
      RecordType.drawerSession => _byId(_db.storedDrawerSessions, ref.id),
      RecordType.clockEntry => _byId(_db.storedClockEntries, ref.id),
      RecordType.trainingSession => _byId(_db.storedTrainingSessions, ref.id),
    };
    if (row == null) return null;
    final (document, server) = switch (row) {
      final StoredOrder r => (r.document, r.serverDocument),
      final StoredBusinessDay r => (r.document, r.serverDocument),
      final StoredDrawerSession r => (r.document, r.serverDocument),
      final StoredClockEntry r => (r.document, r.serverDocument),
      final StoredTrainingSession r => (r.document, r.serverDocument),
      _ => throw StateError('Not a record row: $row'),
    };
    return StoredRecord(ref: ref, document: document, serverDocument: server);
  }

  Future<Object?> _byId<T extends Table, R>(TableInfo<T, R> table, String id) =>
      (_db.select(
        table,
      )..where((t) => (t as RecordColumns).id.equals(id))).getSingleOrNull();

  /// The record as the screens show it, or null when there is none. A
  /// [FormatException] when its document is one this app cannot read.
  Future<RecordDocument?> read(RecordRef ref) async {
    final record = await stored(ref);
    return record == null
        ? null
        : RecordDocument.fromJson(ref.type, jsonDecode(record.document));
  }

  /// Writes [document] as what the screens show (a command applied here),
  /// keeping the server's. Never a practice order, which is `PracticeStore`'s
  /// (a [StateError], as the backend's `OrderStore::save`): the reducers have
  /// refused it already.
  Future<void> saveLocal(RecordDocument document) async {
    if (document is OrderDocument && document.trainingSessionId != null) {
      throw StateError(
        "Practice order ${document.id} can't be one of the outlet's.",
      );
    }
    final current = await stored(document.ref);
    await _write(
      document.ref,
      document.toJson(),
      serverDocument: current?.serverDocument,
    );
  }

  /// Takes the feed's [json] for the record as the server's, and folds this
  /// device's pending commands onto it with [context].
  Future<void> applyServer(
    RecordType type,
    String id,
    Json json,
    ReducerContext context,
  ) async {
    final ref = RecordRef(type, id);
    await _foldOnto(ref, jsonEncode(json), context, withAccepted: false);
  }

  /// Folds the record again from the server's document with the commands
  /// not refused (pending, and accepted ones the feed has not brought yet):
  /// after a refusal. A record with neither is deleted.
  Future<void> refold(RecordRef ref, ReducerContext context) async {
    final current = await stored(ref);
    await _foldOnto(ref, current?.serverDocument, context, withAccepted: true);
  }

  Future<void> _foldOnto(
    RecordRef ref,
    String? server,
    ReducerContext context, {
    required bool withAccepted,
  }) async {
    final commands = await _outbox.commandsFor(ref, withAccepted: withAccepted);
    if (commands.any(_isMerge)) {
      await _foldGroup(ref, server, context, withAccepted: withAccepted);
      return;
    }
    final serverJson = server == null ? null : jsonDecode(server) as Json;

    RecordDocument? state;
    var readable = true;
    if (serverJson != null) {
      try {
        state = RecordDocument.fromJson(ref.type, serverJson);
      } on FormatException {
        // A document this app cannot read is kept as sent, and nothing is
        // folded onto it: the server's answer is what the screens get.
        readable = false;
      }
    }

    var applied = 0;
    if (readable) {
      // The record as folded so far, not as stored, is the context's.
      var folding = foldContext(context, ref);
      for (final envelope in commands) {
        try {
          state = SyncReducers.apply(state, envelope, folding, stored: true);
          folding = contextWith(folding, state);
          applied++;
        } on CommandRejected {
          // No longer applies here: left in the outbox for the server to
          // answer, skipped in the fold.
        } on UnsupportedCommand {
          // A command this app cannot apply never reaches the outbox.
          // The reducers' own errors: the context lacks what the reducer
          // needs (no catalogue), or the record is of another type than the
          // command changes. Either way the command does not fold here.
          // ignore: avoid_catching_errors
        } on StateError {
          // As above.
          // ignore: avoid_catching_errors
        } on ArgumentError {
          // As above.
        }
      }
    }

    if (serverJson == null && state == null) {
      await delete(ref);
      return;
    }
    await _write(
      ref,
      applied == 0 || state == null ? serverJson! : state.toJson(),
      serverDocument: server,
    );
  }

  static bool _isMerge(CommandEnvelope envelope) =>
      envelope.type == OrdersMerged.typeName;

  /// The target and source orders of a merge's [envelope]; null for any
  /// other command, or a merge this app cannot read back.
  static (RecordRef, RecordRef)? _mergedPair(CommandEnvelope envelope) {
    if (!_isMerge(envelope)) return null;
    try {
      final merge = SyncCommand.parse(envelope, stored: true) as OrdersMerged;
      return (
        RecordRef(RecordType.order, merge.orderId),
        RecordRef(RecordType.order, merge.sourceOrderId),
      );
    } on CommandRejected {
      return null;
    }
  }

  /// [_foldOnto] for a record a merge changes (B9's `OrdersMerged` changes
  /// two orders in one command): the whole group the merges among the
  /// commands join (a chain, A into B then B into C, is one group) is folded
  /// together. Each order starts from its server document ([server] for
  /// [ref], the stored one for the others); the commands of all of them are
  /// applied in sequence order, a merge to its pair through
  /// [SyncReducers.applyMerge], any other command to its own order. Then
  /// every order of the group is written. A refused merge drops out of the
  /// fold like any refused command, so both orders read as they were.
  Future<void> _foldGroup(
    RecordRef ref,
    String? server,
    ReducerContext context, {
    required bool withAccepted,
  }) async {
    final group = <RecordRef, Set<String>>{};
    final envelopes = <String, CommandEnvelope>{};
    final queue = [ref];
    while (queue.isNotEmpty) {
      final next = queue.removeLast();
      if (group.containsKey(next)) continue;
      final commands = await _outbox.commandsFor(
        next,
        withAccepted: withAccepted,
      );
      group[next] = {for (final envelope in commands) envelope.commandId};
      for (final envelope in commands) {
        envelopes[envelope.commandId] = envelope;
        if (_mergedPair(envelope) case (final into, final from)) {
          queue.addAll([into, from]);
        }
      }
    }

    final servers = <RecordRef, String?>{
      for (final member in group.keys)
        member: member == ref ? server : (await stored(member))?.serverDocument,
    };
    final states = <RecordRef, RecordDocument?>{};
    for (final MapEntry(key: member, value: text) in servers.entries) {
      try {
        states[member] = text == null
            ? null
            : RecordDocument.fromJson(member.type, jsonDecode(text));
      } on FormatException {
        // Kept as sent, nothing folded onto it (as [_foldOnto]); a merge
        // with it does not fold either.
      }
    }

    final applied = <RecordRef>{};
    var folding = foldContext(context, ref);
    void folded(RecordRef member, RecordDocument document) {
      states[member] = document;
      folding = contextWith(folding, document);
      applied.add(member);
    }

    final ordered = envelopes.values.toList()
      ..sort((a, b) => a.sequence.compareTo(b.sequence));
    for (final envelope in ordered) {
      final pair = _mergedPair(envelope);
      final members = pair == null
          ? [
              for (final MapEntry(key: member, value: ids) in group.entries)
                if (ids.contains(envelope.commandId)) member,
            ]
          : [pair.$1, pair.$2];
      if (!members.every(states.containsKey)) continue;
      try {
        if (pair case (final into, final from)) {
          final (target, source) = SyncReducers.applyMerge(
            states[into] as OrderDocument?,
            states[from] as OrderDocument?,
            envelope,
            folding,
            stored: true,
          );
          folded(into, target);
          folded(from, source);
        } else {
          for (final member in members) {
            folded(
              member,
              SyncReducers.apply(
                states[member],
                envelope,
                folding,
                stored: true,
              ),
            );
          }
        }
      } on CommandRejected {
        // As in [_foldOnto]: left for the server to answer, skipped here.
      } on UnsupportedCommand {
        // As in [_foldOnto].
        // ignore: avoid_catching_errors
      } on StateError {
        // As in [_foldOnto].
        // ignore: avoid_catching_errors
      } on ArgumentError {
        // As in [_foldOnto].
      }
    }

    for (final member in group.keys) {
      final text = servers[member];
      final state = states[member];
      if (text == null && state == null) {
        await delete(member);
        continue;
      }
      await _write(
        member,
        !applied.contains(member) || state == null
            ? jsonDecode(text!) as Json
            : state.toJson(),
        serverDocument: text,
      );
    }
  }

  /// Takes a feed snapshot: [changes] become the server's documents, each
  /// refolded; every other record goes, except those a pending command
  /// changes, which stay as they are.
  Future<void> replaceSnapshot(
    List<({RecordType type, String id, Json document})> changes,
    ReducerContext context,
  ) async {
    final keep = await _outbox.pendingRecords();
    final sent = {for (final c in changes) RecordRef(c.type, c.id)};
    for (final type in RecordType.values) {
      for (final id in await _ids(type)) {
        final ref = RecordRef(type, id);
        if (!sent.contains(ref) && !keep.contains(ref)) await delete(ref);
      }
    }
    for (final change in changes) {
      await applyServer(change.type, change.id, change.document, context);
    }
  }

  Future<List<String>> _ids(RecordType type) async => switch (type) {
    RecordType.order => [
      for (final r in await _db.select(_db.storedOrders).get()) r.id,
    ],
    RecordType.businessDay => [
      for (final r in await _db.select(_db.storedBusinessDays).get()) r.id,
    ],
    RecordType.drawerSession => [
      for (final r in await _db.select(_db.storedDrawerSessions).get()) r.id,
    ],
    RecordType.clockEntry => [
      for (final r in await _db.select(_db.storedClockEntries).get()) r.id,
    ],
    RecordType.trainingSession => [
      for (final r in await _db.select(_db.storedTrainingSessions).get()) r.id,
    ],
  };

  /// Deletes the record; answers whether there was one (1) or not (0).
  Future<int> delete(RecordRef ref) => switch (ref.type) {
    RecordType.order => (_db.delete(
      _db.storedOrders,
    )..where((r) => r.id.equals(ref.id))).go(),
    RecordType.businessDay => (_db.delete(
      _db.storedBusinessDays,
    )..where((r) => r.id.equals(ref.id))).go(),
    RecordType.drawerSession => (_db.delete(
      _db.storedDrawerSessions,
    )..where((r) => r.id.equals(ref.id))).go(),
    RecordType.clockEntry => (_db.delete(
      _db.storedClockEntries,
    )..where((r) => r.id.equals(ref.id))).go(),
    RecordType.trainingSession => (_db.delete(
      _db.storedTrainingSessions,
    )..where((r) => r.id.equals(ref.id))).go(),
  };

  /// Deletes the final records last changed over [keepFinal] before [now]
  /// that no pending command changes, and (an order) whose rounds the kitchen
  /// has all collected. Answers how many went.
  Future<int> prune(DateTime now) async {
    final before = now.subtract(keepFinal);
    final keep = await _outbox.pendingRecords();
    bool stays(RecordType type, String id) =>
        keep.contains(RecordRef(type, id));
    var pruned = 0;

    for (final order
        in await (_db.select(_db.storedOrders)..where(
              (o) =>
                  o.status.isIn(_finalOrderStatuses) &
                  o.changedAt.isSmallerThanValue(before),
            ))
            .get()) {
      if (stays(RecordType.order, order.id)) continue;
      // A sold order whose round is still in the kitchen is on the Queue
      // (B12a): it stays until the round is collected, then its 48 hours
      // run from that change.
      if (_inKitchen(order.document)) continue;
      pruned += await delete(RecordRef(RecordType.order, order.id));
    }
    for (final day
        in await (_db.select(_db.storedBusinessDays)..where(
              (d) =>
                  d.status.equals(BusinessDayStatus.closed.value) &
                  d.changedAt.isSmallerThanValue(before),
            ))
            .get()) {
      // The latest day stays: it says which day closed last.
      if (stays(RecordType.businessDay, day.id) || await _isLatestDay(day)) {
        continue;
      }
      pruned += await delete(RecordRef(RecordType.businessDay, day.id));
    }
    for (final drawer
        in await (_db.select(_db.storedDrawerSessions)..where(
              (d) =>
                  d.status.equals(DrawerStatus.counted.value) &
                  d.changedAt.isSmallerThanValue(before),
            ))
            .get()) {
      if (stays(RecordType.drawerSession, drawer.id)) continue;
      pruned += await delete(RecordRef(RecordType.drawerSession, drawer.id));
    }
    for (final entry
        in await (_db.select(_db.storedClockEntries)..where(
              (e) =>
                  e.clockedOutAt.isNotNull() &
                  e.changedAt.isSmallerThanValue(before),
            ))
            .get()) {
      if (stays(RecordType.clockEntry, entry.id)) continue;
      pruned += await delete(RecordRef(RecordType.clockEntry, entry.id));
    }
    for (final session
        in await (_db.select(_db.storedTrainingSessions)..where(
              (t) =>
                  t.endedAt.isNotNull() &
                  t.changedAt.isSmallerThanValue(before),
            ))
            .get()) {
      if (stays(RecordType.trainingSession, session.id)) continue;
      pruned += await delete(RecordRef(RecordType.trainingSession, session.id));
    }
    return pruned;
  }

  static bool _inKitchen(String document) {
    final order = _tryRead(RecordType.order, document);
    return order is OrderDocument && order.rounds.any((r) => r.inKitchen);
  }

  Future<bool> _isLatestDay(StoredBusinessDay day) async {
    final later =
        await (_db.select(_db.storedBusinessDays)
              ..where((d) => d.businessDate.isBiggerThanValue(day.businessDate))
              ..limit(1))
            .get();
    return later.isEmpty;
  }

  static final List<String> _finalOrderStatuses = [
    OrderStatus.completed.value,
    OrderStatus.cancelled.value,
    OrderStatus.voided.value,
    OrderStatus.partiallyRefunded.value,
    OrderStatus.refunded.value,
    OrderStatus.merged.value,
  ];

  /// The open and held orders as the screens show them, oldest first.
  /// Orders this app cannot read are left out.
  Stream<List<OrderDocument>> watchOpenOrders() =>
      _openOrdersQuery().watch().map(_readOrders);

  /// [watchOpenOrders] once, as the store has them now.
  Future<List<OrderDocument>> openOrders() async =>
      _readOrders(await _openOrdersQuery().get());

  SimpleSelectStatement<$StoredOrdersTable, StoredOrder> _openOrdersQuery() =>
      _db.select(_db.storedOrders)
        ..where(
          (o) =>
              o.status.isIn([OrderStatus.open.value, OrderStatus.held.value]),
        )
        ..orderBy([
          (o) => OrderingTerm.asc(o.openedAt),
          (o) => OrderingTerm.asc(o.id),
        ]);

  /// The orders the kitchen still has a round of (the Queue's, B12a): open,
  /// held or sold, with a round not collected; oldest first. The rounds are
  /// checked in the query, so the day's collected orders are not read again
  /// at every change.
  Stream<List<OrderDocument>> watchKitchenOrders() =>
      (_db.select(_db.storedOrders)
            ..where(
              (o) =>
                  o.status.isIn([
                    for (final status in OrderStatus.values)
                      if (status.hasKitchenRounds) status.value,
                  ]) &
                  const CustomExpression<bool>(
                    'EXISTS (SELECT 1 FROM json_each(orders.document, '
                    r"'$.rounds') AS r WHERE "
                    r"json_extract(r.value, '$.status') <> 'collected')",
                  ),
            )
            ..orderBy([
              (o) => OrderingTerm.asc(o.openedAt),
              (o) => OrderingTerm.asc(o.id),
            ]))
          .watch()
          .map(_readOrders);

  List<OrderDocument> _readOrders(List<StoredOrder> rows) => [
    for (final row in rows)
      if (_tryRead(RecordType.order, row.document)
          case final OrderDocument order)
        order,
  ];

  /// One order as the store has it, as it changes: null while there is none
  /// (or it was pruned) or it is one this app cannot read. Any status.
  Stream<OrderDocument?> watchOrder(String id) =>
      (_db.select(
        _db.storedOrders,
      )..where((o) => o.id.equals(id))).watchSingleOrNull().map(
        (row) => switch (row == null
            ? null
            : _tryRead(RecordType.order, row.document)) {
          final OrderDocument order => order,
          _ => null,
        },
      );

  /// The orders of [ids] the store has, as they change (the order history's
  /// rows this device changed: call 4 of slice T8). Any status; orders this
  /// app cannot read are left out.
  Stream<List<OrderDocument>> watchOrders(Set<String> ids) => (_db.select(
    _db.storedOrders,
  )..where((o) => o.id.isIn(ids))).watch().map(_readOrders);

  /// The outlet's business days as this device has them, by date.
  Stream<List<BusinessDayDocument>> watchBusinessDays() =>
      (_db.select(
        _db.storedBusinessDays,
      )..orderBy([(d) => OrderingTerm.asc(d.businessDate)])).watch().map(
        (rows) => [
          for (final row in rows)
            if (_tryRead(RecordType.businessDay, row.document)
                case final BusinessDayDocument day)
              day,
        ],
      );

  /// The ID of the device's open training session, as it changes: null while
  /// it is not in training mode (B15).
  Stream<String?> watchOpenTrainingSessionId(String deviceId) =>
      openTrainingSession(
        _db,
        deviceId,
      ).watchSingleOrNull().map((session) => session?.id).distinct();

  /// The counter's drawer sessions of the business day as the screens show
  /// them, oldest opened first, as they change (Current drawer, Drawer
  /// history). Sessions this app cannot read are left out.
  Stream<List<DrawerSessionDocument>> watchDrawerSessions({
    required String counterId,
    required String businessDate,
  }) =>
      (_db.select(_db.storedDrawerSessions)..where(
            (d) =>
                d.counterId.equals(counterId) &
                d.businessDate.equals(businessDate),
          ))
          .watch()
          .map(
            (rows) => [
              for (final row in rows)
                if (_tryRead(RecordType.drawerSession, row.document)
                    case final DrawerSessionDocument drawer)
                  drawer,
            ]..sort((a, b) => a.openedAt.compareTo(b.openedAt)),
          );

  /// The counter's open drawer session as stored here (the server's, with
  /// this device's unsent commands applied), or null: none, or one this app
  /// cannot read. Were there two (only after a fault), the latest opened.
  Future<DrawerSessionDocument?> openDrawerSession(String counterId) async {
    final rows =
        await (_db.select(_db.storedDrawerSessions)..where(
              (d) =>
                  d.counterId.equals(counterId) &
                  d.status.equals(DrawerStatus.open.value),
            ))
            .get();
    final open = [
      for (final row in rows)
        if (_tryRead(RecordType.drawerSession, row.document)
            case final DrawerSessionDocument drawer when drawer.isOpen)
          drawer,
    ]..sort((a, b) => a.openedAt.compareTo(b.openedAt));
    return open.lastOrNull;
  }

  /// The outlet's open clock entries (anyone clocked in, at any counter),
  /// earliest in first, as they change (Clock out staff).
  Stream<List<ClockEntryDocument>> watchOpenClockEntries() =>
      _openClockEntries(null);

  /// The staff member's open clock entry, as it changes: null while they are
  /// not clocked in. Were there two (two devices, offline), the latest.
  Stream<ClockEntryDocument?> watchOpenClockEntry(String staffId) =>
      _openClockEntries(staffId)
          .map((entries) => entries.isEmpty ? null : entries.last);

  Stream<List<ClockEntryDocument>> _openClockEntries(String? staffId) =>
      (_db.select(_db.storedClockEntries)..where(
            (e) =>
                e.clockedOutAt.isNull() &
                (staffId == null
                    ? const Constant(true)
                    : e.staffId.equals(staffId)),
          ))
          .watch()
          .map(
            (rows) => [
              for (final row in rows)
                if (_tryRead(RecordType.clockEntry, row.document)
                    case final ClockEntryDocument entry)
                  entry,
            ]..sort((a, b) => a.clockedInAt.compareTo(b.clockedInAt)),
          );

  static RecordDocument? _tryRead(RecordType type, String document) {
    try {
      return RecordDocument.fromJson(type, jsonDecode(document));
    } on FormatException {
      return null;
    }
  }

  /// Writes the record's documents and the columns read from [document].
  /// Read leniently: a document this app cannot parse still has its columns
  /// as far as they can be read.
  Future<void> _write(
    RecordRef ref,
    Json document, {
    required String? serverDocument,
  }) async {
    final text = jsonEncode(document);
    final serverRevision = serverDocument == null
        ? null
        : _int((jsonDecode(serverDocument) as Json)['revision']);
    final changedAt = _time(document['changed_at']) ?? DateTime.utc(1970);
    // Each row as a companion with its nulls kept: a data class leaves a
    // null column out of the update, so a refold that takes an end back
    // (a refused `TrainingEnded`, T16b call 14) left the row ended.
    switch (ref.type) {
      case RecordType.order:
        await _db
            .into(_db.storedOrders)
            .insertOnConflictUpdate(
              StoredOrder(
                id: ref.id,
                status: _string(document['status']),
                type: _string(document['type']),
                counterId: _string(document['counter_id']),
                businessDate: _string(document['business_date']),
                number: _int(document['number']) ?? 0,
                displayNumber: _string(document['display_number']),
                openedAt: _time(document['opened_at']) ?? changedAt,
                closedAt: _time(document['closed_at']),
                changedAt: changedAt,
                document: text,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
              ).toCompanion(false),
            );
      case RecordType.businessDay:
        // A date is one day: a row of another ID for it (never sent by a
        // server that names days by date) gives way.
        final date = _string(document['business_date']);
        await (_db.delete(_db.storedBusinessDays)..where(
              (d) => d.businessDate.equals(date) & d.id.equals(ref.id).not(),
            ))
            .go();
        await _db
            .into(_db.storedBusinessDays)
            .insertOnConflictUpdate(
              StoredBusinessDay(
                id: ref.id,
                businessDate: date,
                status: _string(document['status']),
                changedAt: changedAt,
                document: text,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
              ).toCompanion(false),
            );
      case RecordType.drawerSession:
        await _db
            .into(_db.storedDrawerSessions)
            .insertOnConflictUpdate(
              StoredDrawerSession(
                id: ref.id,
                counterId: _string(document['counter_id']),
                businessDate: _string(document['business_date']),
                status: _string(document['status']),
                changedAt: changedAt,
                document: text,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
              ).toCompanion(false),
            );
      case RecordType.clockEntry:
        await _db
            .into(_db.storedClockEntries)
            .insertOnConflictUpdate(
              StoredClockEntry(
                id: ref.id,
                staffId: _string(document['staff_id']),
                businessDate: _string(document['business_date']),
                clockedOutAt: _time(document['clocked_out_at']),
                changedAt: changedAt,
                document: text,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
              ).toCompanion(false),
            );
      case RecordType.trainingSession:
        await _db
            .into(_db.storedTrainingSessions)
            .insertOnConflictUpdate(
              StoredTrainingSession(
                id: ref.id,
                deviceId: _string(document['device_id']),
                counterId: _string(document['counter_id']),
                endedAt: _time(document['ended_at']),
                changedAt: changedAt,
                document: text,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
              ).toCompanion(false),
            );
    }
  }

  static String _string(Object? value) => value is String ? value : '';

  static int? _int(Object? value) => value is int ? value : null;

  static DateTime? _time(Object? value) =>
      value is String ? Time.tryParse(value) : null;
}

@Riverpod(keepAlive: true)
RecordStore recordStore(Ref ref) =>
    RecordStore(ref.watch(appDatabaseProvider), ref.watch(outboxStoreProvider));

/// The outlet's open and held orders. The screens read `openOrdersProvider`
/// (`order_book.dart`), which is these out of training only.
@Riverpod(keepAlive: true)
Stream<List<OrderDocument>> outletOpenOrders(Ref ref) =>
    ref.watch(recordStoreProvider).watchOpenOrders();

/// The outlet's orders with a round the kitchen has not handed over, from
/// any till. The Queue reads `kitchenOrdersProvider` (`order_book.dart`).
@Riverpod(keepAlive: true)
Stream<List<OrderDocument>> outletKitchenOrders(Ref ref) =>
    ref.watch(recordStoreProvider).watchKitchenOrders();

/// The outlet's business days as this device has them.
@Riverpod(keepAlive: true)
Stream<List<BusinessDayDocument>> storedBusinessDays(Ref ref) =>
    ref.watch(recordStoreProvider).watchBusinessDays();

/// The counter's drawer sessions of the business day, oldest opened first.
@riverpod
Stream<List<DrawerSessionDocument>> drawerSessions(
  Ref ref,
  String counterId,
  String businessDate,
) => ref
    .watch(recordStoreProvider)
    .watchDrawerSessions(counterId: counterId, businessDate: businessDate);

/// The outlet's open clock entries, earliest in first.
@riverpod
Stream<List<ClockEntryDocument>> openClockEntries(Ref ref) =>
    ref.watch(recordStoreProvider).watchOpenClockEntries();

/// The staff member's open clock entry; null while not clocked in.
@riverpod
Stream<ClockEntryDocument?> openClockEntry(Ref ref, String staffId) =>
    ref.watch(recordStoreProvider).watchOpenClockEntry(staffId);
