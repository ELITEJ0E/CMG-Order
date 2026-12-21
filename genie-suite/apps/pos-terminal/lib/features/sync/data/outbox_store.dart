import 'dart:convert';

import 'package:drift/drift.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/database/outbox_refs.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'outbox_store.g.dart';

/// An outbox row's status.
abstract final class OutboxStatus {
  /// Not sent, or sent with no answer yet.
  static const pending = 'pending';

  /// Taken by the server; kept until the pull after it has brought the
  /// records it changed, so a refold before then still shows its effect.
  static const accepted = 'accepted';

  /// Refused by the server, with its code; kept [OutboxStore.keepRejected].
  static const rejected = 'rejected';
}

/// The commands this device made, in sequence order, until the server
/// answers them.
class OutboxStore {
  new(this._database);

  final AppDatabase _database;
  AppDatabase get _db => _database;

  /// The command types that carry personal data until answered.
  static const Set<String> _personal = {
    MemberCaptured.typeName,
    ReceiptRequested.typeName,
    TaxInvoiceRequested.typeName,
  };

  /// How long a refused command stays, for the log: the feed's own window.
  static const keepRejected = Duration(days: 14);

  /// The oldest pending commands, at most [limit], in sequence order: the
  /// next batch.
  Future<List<OutboxCommand>> pending({int limit = 100}) =>
      _pendingQuery(limit: limit).get();

  /// Every pending command, in sequence order, as they change.
  Stream<List<OutboxCommand>> watchPending() => _pendingQuery().watch();

  SimpleSelectStatement<$OutboxTable, OutboxCommand> _pendingQuery({
    int? limit,
  }) {
    final query = _db.select(_db.outbox)
      ..where((c) => c.status.equals(OutboxStatus.pending))
      ..orderBy([(c) => OrderingTerm.asc(c.sequence)]);
    if (limit != null) query.limit(limit);
    return query;
  }

  /// The commands refused, newest first.
  Future<List<OutboxCommand>> rejected() =>
      (_db.select(_db.outbox)
            ..where((c) => c.status.equals(OutboxStatus.rejected))
            ..orderBy([(c) => OrderingTerm.desc(c.answeredAt)]))
          .get();

  /// The newest `TaxInvoiceRequested` of order [orderId] the server
  /// refused, as it changes; null when none is kept (a refusal stays
  /// [keepRejected]). Its buyer is gone already ([reject]); the order went
  /// back to having none, so this is what says it was asked for (T17
  /// call 14).
  Stream<OutboxCommand?> watchRefusedTaxInvoice(String orderId) =>
      (_db.select(_db.outbox)
            ..where(
              (c) =>
                  c.type.equals(TaxInvoiceRequested.typeName) &
                  c.status.equals(OutboxStatus.rejected),
            )
            ..orderBy([
              (c) => OrderingTerm.desc(c.answeredAt),
              (c) => OrderingTerm.desc(c.sequence),
            ]))
          .watch()
          .map((rows) {
            for (final row in rows) {
              if (taxInvoiceRequestOf(row)?.orderId == orderId) return row;
            }
            return null;
          });

  /// The order and invoice IDs of [row]'s `TaxInvoiceRequested` (never its
  /// buyer); null for any other command, or one this app cannot read.
  static ({String orderId, String taxInvoiceId})? taxInvoiceRequestOf(
    OutboxCommand row,
  ) {
    if (row.type != TaxInvoiceRequested.typeName) return null;
    final payload = _envelopeOf(row)?.payload;
    return switch ((payload?['order_id'], payload?['tax_invoice_id'])) {
      (final String orderId, final String taxInvoiceId) => (
        orderId: orderId,
        taxInvoiceId: taxInvoiceId,
      ),
      _ => null,
    };
  }

  /// Stores a new command, pending, with the records applying it changed
  /// ([refs]: the one its envelope names first, then any it named, as a
  /// cash payment's drawer session).
  Future<void> add(
    CommandEnvelope envelope, {
    required String outletId,
    required DateTime at,
    required List<RecordRef> refs,
  }) => _db
      .into(_db.outbox)
      .insert(
        OutboxCommand(
          commandId: envelope.commandId,
          sequence: envelope.sequence,
          type: envelope.type,
          envelope: jsonEncode(envelope.toJson()),
          outletId: outletId,
          status: OutboxStatus.pending,
          createdAt: at,
          attempts: 0,
          records: OutboxRefs.encode(refs),
        ),
      );

  /// Counts a send of [commandIds].
  Future<void> attempted(Iterable<String> commandIds, DateTime at) =>
      (_db.update(
        _db.outbox,
      )..where((c) => c.commandId.isIn(commandIds))).write(
        OutboxCompanion.custom(
          attempts: _db.outbox.attempts + const Constant(1),
          lastAttemptAt: Variable(at),
        ),
      );

  /// The server took the command. A captured member's phone, name and
  /// email, a receipt's address and a tax invoice's buyer go from the stored
  /// command (see [_withoutPersonalData]).
  Future<void> accept(String commandId, DateTime at) async {
    final envelope = await _withoutPersonalData(commandId);
    await (_db.update(
      _db.outbox,
    )..where((c) => c.commandId.equals(commandId))).write(
      OutboxCompanion(
        status: const Value(OutboxStatus.accepted),
        answeredAt: Value(at),
        envelope: envelope,
      ),
    );
  }

  /// The server refused the command. As for [accept], the personal data of a
  /// capture does not stay for the 14 days a refusal is kept.
  Future<void> reject(
    String commandId, {
    required String code,
    required String? message,
    required Map<String, String>? problems,
    required DateTime at,
  }) async {
    final envelope = await _withoutPersonalData(commandId);
    await (_db.update(
      _db.outbox,
    )..where((c) => c.commandId.equals(commandId))).write(
      OutboxCompanion(
        status: const Value(OutboxStatus.rejected),
        code: Value(code),
        message: Value(message),
        problems: Value(
          problems == null || problems.isEmpty ? null : jsonEncode(problems),
        ),
        answeredAt: Value(at),
        envelope: envelope,
      ),
    );
  }

  /// The command's envelope once answered, without the personal data it
  /// carried to be sent (PDPA; the server keeps the command the same way):
  /// a `MemberCaptured` without its phone, name and email (the order's
  /// document only says a capture was made), a `ReceiptRequested` without
  /// its address (the server mails it, then forgets it), a
  /// `TaxInvoiceRequested` without its buyer (the order's document only says
  /// an invoice was asked for). Any other envelope is left as it is. A
  /// command keeps them only while pending. One of those three that can't be
  /// read keeps only its IDs ([_blanked]).
  Future<Value<String>> _withoutPersonalData(String commandId) async {
    final row = await (_db.select(
      _db.outbox,
    )..where((c) => c.commandId.equals(commandId))).getSingleOrNull();
    if (row == null || !_personal.contains(row.type)) {
      return const Value.absent();
    }
    try {
      final envelope = CommandEnvelope.fromJson(jsonDecode(row.envelope));
      final redacted = TaxInvoiceRequested.redact(
        ReceiptRequested.redact(MemberCaptured.redact(envelope)),
      );
      return Value(jsonEncode(redacted.toJson()));
      // One this app can't read (an older shape, a damaged row) must not
      // keep its personal data either.
      // ignore: avoid_catches_without_on_clauses
    } catch (_) {
      return Value(_blanked(row.envelope));
    }
  }

  /// [envelope], unread, with only what can't be personal: its own fields
  /// and the payload's IDs (`order_id`, `tax_invoice_id`), so the order is
  /// still named. Text that isn't an envelope at all becomes `{}`.
  static String _blanked(String envelope) {
    final Object? json;
    try {
      json = jsonDecode(envelope);
    } on FormatException {
      return '{}';
    }
    if (json is! Map<String, Object?>) return '{}';
    final payload = json['payload'];
    return jsonEncode({
      for (final MapEntry(:key, :value) in json.entries)
        if (key != 'payload') key: value,
      'payload': {
        if (payload is Map<String, Object?>)
          for (final MapEntry(:key, :value) in payload.entries)
            if (key.endsWith('_id') && value is String) key: value,
      },
    });
  }

  /// Forgets the accepted commands: the pull after them brought their
  /// records.
  Future<int> clearAccepted() => (_db.delete(
    _db.outbox,
  )..where((c) => c.status.equals(OutboxStatus.accepted))).go();

  /// Gives the pending commands consecutive sequence numbers from [next], in
  /// their order, in the envelopes too. Answers the last number given
  /// ([next] - 1 when none is pending).
  Future<int> renumberFrom(int next) => _db.transaction(() async {
    final commands = await _pendingQuery().get();
    // Through negative numbers first, so no two live rows share one midway.
    for (final (i, command) in commands.indexed) {
      await _setSequence(command.commandId, -1 - i, command.envelope);
    }
    for (final (i, command) in commands.indexed) {
      await _setSequence(command.commandId, next + i, command.envelope);
    }
    return next + commands.length - 1;
  });

  Future<void> _setSequence(String commandId, int sequence, String envelope) {
    final json = jsonDecode(envelope) as Map<String, Object?>;
    json['sequence'] = sequence;
    return (_db.update(
      _db.outbox,
    )..where((c) => c.commandId.equals(commandId))).write(
      OutboxCompanion(
        sequence: Value(sequence),
        envelope: Value(jsonEncode(json)),
      ),
    );
  }

  /// The commands not refused that change [ref], in sequence order: the
  /// pending ones, and the accepted ones too with [withAccepted].
  Future<List<CommandEnvelope>> commandsFor(
    RecordRef ref, {
    bool withAccepted = false,
  }) async {
    final rows =
        await (_db.select(_db.outbox)
              ..where(
                (c) => c.status.isIn([
                  OutboxStatus.pending,
                  if (withAccepted) OutboxStatus.accepted,
                ]),
              )
              ..orderBy([(c) => OrderingTerm.asc(c.sequence)]))
            .get();
    return [
      for (final row in rows)
        if (refsOf(row).contains(ref)) ?_envelopeOf(row),
    ];
  }

  /// The records the pending commands change.
  Future<Set<RecordRef>> pendingRecords() async => {
    for (final row in await _pendingQuery().get()) ...refsOf(row),
  };

  /// Deletes the refusals older than [keepRejected].
  Future<int> pruneRejected(DateTime now) =>
      (_db.delete(_db.outbox)..where(
            (c) =>
                c.status.equals(OutboxStatus.rejected) &
                c.answeredAt.isSmallerThanValue(now.subtract(keepRejected)),
          ))
          .go();

  /// The envelope of [row], or null for one this app cannot read back (a
  /// row from a newer app is never met: rows are written by this one).
  static CommandEnvelope? envelopeOf(OutboxCommand row) => _envelopeOf(row);

  static CommandEnvelope? _envelopeOf(OutboxCommand row) {
    try {
      return CommandEnvelope.fromJson(jsonDecode(row.envelope));
    } on CommandRejected {
      return null;
    } on FormatException {
      return null;
    }
  }

  /// The records [row]'s command changed when it was applied here: those
  /// stored with it, else (a row from before schema 4) those its envelope
  /// names. Empty for one this app cannot read.
  static List<RecordRef> refsOf(OutboxCommand row) => OutboxRefs.of(
    records: row.records,
    envelope: row.envelope,
    outletId: row.outletId,
  );

  /// The orders [commands] change, each once (the banner's "N orders").
  static Set<String> ordersOf(Iterable<OutboxCommand> commands) => {
    for (final row in commands)
      for (final ref in refsOf(row))
        if (ref.type == RecordType.order) ref.id,
  };
}

@Riverpod(keepAlive: true)
OutboxStore outboxStore(Ref ref) => OutboxStore(ref.watch(appDatabaseProvider));
