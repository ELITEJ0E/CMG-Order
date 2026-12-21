import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/data/sync_state_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/local_context.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'sync_outbox.g.dart';

/// How every change reaches the server: each command is applied to the
/// device's own copy of its record at once, with the same reducers the
/// server runs, and kept in the outbox until the server answers it.
class SyncOutbox {
  new({
    required this._database,
    required this._outbox,
    required this._records,
    required this._state,
    required this._nudge,
    this._now = DateTime.now,
    String Function()? newCommandId,
  }) : _newCommandId = newCommandId ?? newId;

  final AppDatabase _database;
  final OutboxStore _outbox;
  final RecordStore _records;
  final SyncStateStore _state;
  final void Function() _nudge;
  final DateTime Function() _now;
  final String Function() _newCommandId;

  /// Applies [commands] in order, made by [staffId] (with a manager's
  /// [approval], for a gated action), and keeps them to send. All or none:
  /// in one transaction, each takes the next sequence number, is applied to
  /// its record (with the records the earlier ones changed), and is stored.
  /// Then the sync engine is nudged to send them.
  ///
  /// Answers each command's record as it now stands (a merge's: the
  /// target's; both orders are stored). A command the reducers
  /// refuse throws its [CommandRejected], and nothing is stored. A
  /// [StateError] while not paired, without the catalogue an order command
  /// needs, or on a record this app cannot read.
  Future<List<RecordDocument>> submit(
    List<SyncCommand> commands, {
    required String staffId,
    CommandApproval? approval,
  }) async {
    final documents = await _database.transaction(() async {
      final device = await _database
          .select(_database.devices)
          .getSingleOrNull();
      final state = await _state.read();
      var context = await loadReducerContext(_database);
      if (device == null || state == null || context == null) {
        throw StateError('The tablet is not paired.');
      }

      final at = _now();
      var sequence = state.lastIssuedSequence;
      final changed = <RecordRef, RecordDocument>{};
      final answers = <RecordDocument>[];
      final envelopes = <(CommandEnvelope, List<RecordRef>)>[];

      Future<RecordDocument?> current(RecordRef ref) async {
        try {
          return changed[ref] ?? await _records.read(ref);
        } on FormatException {
          throw StateError("$ref is a record this app can't read.");
        }
      }

      for (final command in commands) {
        final envelope = CommandEnvelope.of(
          command,
          commandId: _newCommandId(),
          sequence: ++sequence,
          occurredAt: at,
          staffId: staffId,
          approval: approval,
        );
        final named = recordsOf(envelope, outletId: device.outletId);
        // A merge changes its two orders at once (`CommandProcessor::
        // merged`): the target answers it.
        if (command is OrdersMerged) {
          final [target, source] = named;
          final (into, from) = SyncReducers.applyMerge(
            await current(target) as OrderDocument?,
            await current(source) as OrderDocument?,
            envelope,
            context!,
          );
          changed[target] = into;
          changed[source] = from;
          context = contextWith(contextWith(context, into), from);
          answers.add(into);
          envelopes.add((envelope, named));
          continue;
        }
        // The record the envelope names, then any that applying it named
        // (the drawer session of a cash payment or a cash refund,
        // `DrawerReducer::cashTaken` and `cashRefunded`),
        // each with the same envelope, as the server does in one
        // transaction. The answer is the first record's.
        final ref = named.first;
        final document = SyncReducers.apply(
          await current(ref),
          envelope,
          context!,
        );
        changed[ref] = document;
        context = contextWith(context, document);
        final refs = [ref];
        for (final also in recordsAlsoChanged(envelope, document)) {
          final more = SyncReducers.apply(
            await current(also),
            envelope,
            context!,
          );
          changed[also] = more;
          context = contextWith(context, more);
          refs.add(also);
        }
        answers.add(document);
        envelopes.add((envelope, refs));
      }

      for (final document in changed.values) {
        await _records.saveLocal(document);
      }
      for (final (envelope, refs) in envelopes) {
        await _outbox.add(
          envelope,
          outletId: device.outletId,
          at: at,
          refs: refs,
        );
      }
      await _state.issued(device.id, sequence);
      return answers;
    });
    _nudge();
    return documents;
  }
}

@Riverpod(keepAlive: true)
SyncOutbox syncOutbox(Ref ref) => SyncOutbox(
  database: ref.watch(appDatabaseProvider),
  outbox: ref.watch(outboxStoreProvider),
  records: ref.watch(recordStoreProvider),
  state: ref.watch(syncStateStoreProvider),
  nudge: () => ref.read(syncEngineProvider.notifier).syncSoon(),
  now: ref.watch(clockProvider),
);
