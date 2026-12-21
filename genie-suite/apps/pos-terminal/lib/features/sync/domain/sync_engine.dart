import 'dart:async';

import 'package:drift/drift.dart' show Value;
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/logging/app_log.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photos.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/pairing/data/device_repository.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/practice_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/data/sync_api.dart';
import 'package:pos_terminal/features/sync/data/sync_state_store.dart';
import 'package:pos_terminal/features/sync/data/tax_invoice_store.dart';
import 'package:pos_terminal/features/sync/domain/local_context.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart';

part 'sync_engine.g.dart';

/// Where sync stands, for the screens: whether a run is going, when the last
/// push and pull ended, whether the outbox is blocked, and the last
/// reconnect's sent orders (for the "Back online" toast).
@immutable
class SyncStatus {
  const new({
    this.running = false,
    this.pushedAt,
    this.pulledAt,
    this.blockedCode,
    this.failure,
    this.retryAt,
    this.backOnline,
  });

  final bool running;
  final DateTime? pushedAt;
  final DateTime? pulledAt;

  /// Why pushing stopped (a batch refused, a second sequence conflict): the
  /// outbox waits for a manager to check the device. Null while it runs.
  final String? blockedCode;

  /// The last run's failure (no answer, a 5xx), cleared by a run that ends.
  final String? failure;

  /// When the next run after a failure is due (backing off).
  final DateTime? retryAt;

  /// The orders the first push after a reconnect sent: each reconnect gives
  /// a new one, shown once as a toast.
  final BackOnline? backOnline;

  bool get blocked => blockedCode != null;

  SyncStatus copyWith({
    bool? running,
    DateTime? pushedAt,
    DateTime? pulledAt,
    Object? blockedCode = _keep,
    Object? failure = _keep,
    Object? retryAt = _keep,
    BackOnline? backOnline,
  }) => SyncStatus(
    running: running ?? this.running,
    pushedAt: pushedAt ?? this.pushedAt,
    pulledAt: pulledAt ?? this.pulledAt,
    blockedCode: identical(blockedCode, _keep)
        ? this.blockedCode
        : blockedCode as String?,
    failure: identical(failure, _keep) ? this.failure : failure as String?,
    retryAt: identical(retryAt, _keep) ? this.retryAt : retryAt as DateTime?,
    backOnline: backOnline ?? this.backOnline,
  );

  @override
  bool operator ==(Object other) =>
      other is SyncStatus &&
      other.running == running &&
      other.pushedAt == pushedAt &&
      other.pulledAt == pulledAt &&
      other.blockedCode == blockedCode &&
      other.failure == failure &&
      other.retryAt == retryAt &&
      other.backOnline == backOnline;

  @override
  int get hashCode => Object.hash(
    running,
    pushedAt,
    pulledAt,
    blockedCode,
    failure,
    retryAt,
    backOnline,
  );
}

const Object _keep = Object();

/// After a reconnect, the push sent [orders] orders. [serial] tells one
/// reconnect from the next.
@immutable
class BackOnline {
  const new({required this.orders, required this.serial});

  final int orders;
  final int serial;

  @override
  bool operator ==(Object other) =>
      other is BackOnline && other.orders == orders && other.serial == serial;

  @override
  int get hashCode => Object.hash(orders, serial);
}

/// How a push ended.
enum _Push {
  /// Every command sent was answered (or none was pending).
  answered,

  /// Pushing is blocked: nothing sent is unanswered, so pulling is safe.
  blocked,

  /// A batch got no answer: no pull until it has one.
  unanswered,

  /// The token is revoked.
  revoked,
}

/// Sends the outbox and reads the outlet's change feed (ADR-050), while the
/// tablet is paired.
///
/// One run pushes first, in batches of [SyncApi.maxBatch], until every
/// pending command is answered; then pulls from the stored cursor until the
/// feed has no more. It never pulls over a push without an answer: a feed
/// document holds this device's accepted commands, and folding the pending
/// ones onto it is right only once the device knows which it sent.
///
/// It runs on each submit, when the connection comes back, when the app
/// comes to the front, on Sync now, and every [interval] while the app is in
/// front, paired and not offline. A failure backs off ([backOff]); while the
/// connection monitor says offline, only a reconnect or Sync now starts it.
@Riverpod(keepAlive: true)
class SyncEngine extends _$SyncEngine {
  static const interval = Duration(seconds: 15);

  /// The waits after the 1st, 2nd, … failure in a row; the last repeats.
  static const backOff = [
    Duration(seconds: 2),
    Duration(seconds: 5),
    Duration(seconds: 15),
    Duration(seconds: 30),
    Duration(seconds: 60),
  ];

  Future<void>? _running;
  bool _again = false;
  bool _inFront = true;
  bool _reconnected = false;
  int _failures = 0;
  int _serial = 0;
  Timer? _retry;

  @override
  SyncStatus build() {
    final deviceId = ref.watch(
      deviceSessionProvider.select((session) => session.value?.id),
    );
    _failures = 0;
    _reconnected = false;
    if (deviceId == null) return const SyncStatus();

    final timer = Timer.periodic(interval, (_) => syncSoon());
    ref
      ..onDispose(timer.cancel)
      ..onDispose(() => _retry?.cancel())
      ..listen(connectionMonitorProvider, (previous, next) {
        if (previous is ConnectionOffline && next is ConnectionOnline) {
          _reconnected = true;
          _failures = 0;
          unawaited(syncNow());
        }
      });
    unawaited(Future.microtask(syncSoon));
    return const SyncStatus();
  }

  /// The app came to the front: runs, and the timer runs again.
  void resume() {
    _inFront = true;
    syncSoon();
  }

  /// The app went to the background: the timer's runs stop.
  void pause() => _inFront = false;

  /// Runs unless the connection is known to be down, the app is in the
  /// background, or a back-off is still waiting.
  void syncSoon() {
    if (!ref.mounted || !_inFront) return;
    if (ref.read(connectionMonitorProvider) is ConnectionOffline) return;
    final retryAt = state.retryAt;
    if (retryAt != null && _now().isBefore(retryAt)) return;
    unawaited(syncNow());
  }

  /// Runs now. One run at a time: a call during a run asks for one more
  /// after it, and completes when that one has.
  Future<void> syncNow() {
    if (_running != null) {
      _again = true;
      return _running!;
    }
    return _running = _loop().whenComplete(() => _running = null);
  }

  Future<void> _loop() async {
    do {
      _again = false;
      if (!ref.mounted) return;
      await _run();
    } while (_again);
  }

  DateTime _now() => ref.read(clockProvider)();

  OutboxStore get _outbox => ref.read(outboxStoreProvider);
  RecordStore get _records => ref.read(recordStoreProvider);
  TaxInvoiceStore get _taxInvoices => ref.read(taxInvoiceStoreProvider);
  SyncStateStore get _syncState => ref.read(syncStateStoreProvider);
  SyncApi get _api => ref.read(syncApiProvider);
  AppDatabase get _db => ref.read(appDatabaseProvider);

  void _set(SyncStatus Function(SyncStatus) change) {
    if (ref.mounted) state = change(state);
  }

  Future<void> _run() async {
    final sync = await _syncState.read();
    if (sync == null) return;
    final deviceId = sync.deviceId;
    _set((s) => s.copyWith(running: true, blockedCode: sync.blockedCode));
    try {
      final pushed = await _push(deviceId);
      if (pushed == _Push.unanswered || pushed == _Push.revoked) return;
      if (!await _pull(deviceId)) return;
      _failures = 0;
      _retry?.cancel();
      _set((s) => s.copyWith(failure: null, retryAt: null));
    } finally {
      _set((s) => s.copyWith(running: false));
    }
  }

  /// Pushes until every pending command is answered.
  Future<_Push> _push(String deviceId) async {
    var conflictRetried = false;
    var gaps = 0;
    final sentOrders = <String>{};
    final rejected = <RecordRef>{};

    _Push end;
    while (true) {
      final sync = await _syncState.read();
      if (sync == null || sync.deviceId != deviceId) {
        end = _Push.revoked;
        break;
      }
      if (sync.blockedCode != null) {
        _set((s) => s.copyWith(blockedCode: sync.blockedCode));
        end = _Push.blocked;
        break;
      }
      final batch = await _outbox.pending();
      if (batch.isEmpty) {
        end = _Push.answered;
        break;
      }
      final envelopes = <CommandEnvelope>[];
      for (final row in batch) {
        if (OutboxStore.envelopeOf(row) case final envelope?) {
          envelopes.add(envelope);
        } else {
          // Written by this app, so never expected: set aside, not resent.
          await _outbox.reject(
            row.commandId,
            code: 'unreadable_command',
            message: "The tablet can't read this command.",
            problems: null,
            at: _now(),
          );
        }
      }
      if (envelopes.isEmpty) continue;
      final sent = {for (final envelope in envelopes) envelope.commandId};
      await _outbox.attempted(sent.toList(), _now());

      final answer = await _api.push(envelopes);
      switch (answer) {
        case PushUnanswered(:final failure):
          await _failed(failure);
          end = _Push.unanswered;
        case PushRevoked():
          end = _Push.revoked;
        case PushRefused(:final problem):
          await _block(deviceId, problem.code);
          end = _Push.blocked;
        case PushAnswered(batch: final result):
          final outcome = await _answer(
            deviceId,
            result,
            sentOrders: sentOrders,
            rejected: rejected,
            conflictRetried: conflictRetried,
            rows: {
              for (final row in batch)
                if (sent.contains(row.commandId)) row.commandId: row,
            },
          );
          if (outcome == _Answer.conflict) conflictRetried = true;
          // A gap renumbers from the server's count, after which the batch
          // starts where it wants: a third in one run means it does not.
          if (outcome == _Answer.gap && ++gaps > 2) {
            await _block(deviceId, 'sequence_gap');
            end = _Push.blocked;
            break;
          }
          if (outcome == _Answer.blocked) {
            end = _Push.blocked;
            break;
          }
          if (outcome == _Answer.unanswered) {
            end = _Push.unanswered;
            break;
          }
          continue;
      }
      break;
    }

    if (rejected.isNotEmpty) await _refold(rejected);
    if (_taxInvoicesNotOffered) {
      _taxInvoicesNotOffered = false;
      await _refreshDevice();
    }
    if (end == _Push.answered || end == _Push.blocked) {
      if (_reconnected) {
        _reconnected = false;
        _set(
          (s) => s.copyWith(
            backOnline: BackOnline(
              orders: sentOrders.length,
              serial: ++_serial,
            ),
          ),
        );
      }
    }
    return end;
  }

  Future<_Answer> _answer(
    String deviceId,
    BatchResultResource batch, {
    required Set<String> sentOrders,
    required Set<RecordRef> rejected,
    required bool conflictRetried,
    required Map<String, OutboxCommand> rows,
  }) async {
    final at = _now();
    var unknown = false;
    var gap = false;
    var conflict = false;
    // Every answer is taken first: a batch can hold accepted commands after
    // a conflicting one, and those must not be sent again under new numbers.
    for (final result in batch.results) {
      final row = rows[result.commandId];
      final status = result.status;
      if (status is! CommandOutcomeKnown) {
        unknown = true;
        continue;
      }
      switch (status.value) {
        case CommandOutcomeValue.accepted:
          await _accept(result, row, at, sentOrders);
        case CommandOutcomeValue.duplicate
            when result.originalStatus != CommandStatus.rejected:
          await _accept(result, row, at, sentOrders);
        case CommandOutcomeValue.duplicate || CommandOutcomeValue.rejected:
          await _reject(result, row, at, rejected);
        case CommandOutcomeValue.sequenceGap:
          gap = true;
        case CommandOutcomeValue.sequenceConflict:
          conflict = true;
      }
    }

    // The server answers every command up to a gap: a command sent without
    // an answer would be sent again for ever.
    final answered = {for (final result in batch.results) result.commandId};
    if (!gap && !conflict && !rows.keys.every(answered.contains)) {
      unknown = true;
    }

    var outcome = _Answer.next;
    if (unknown) {
      // An answer this app cannot read: sending on could apply a command
      // twice under another number.
      await _block(deviceId, 'unknown_outcome');
      outcome = _Answer.blocked;
    } else if (conflict) {
      // The server has numbers this device thought unused (restored from a
      // backup, or re-paired under the same device). Once, take its count;
      // a second time, stop.
      if (conflictRetried) {
        await _block(deviceId, 'sequence_conflict');
        outcome = _Answer.blocked;
      } else {
        try {
          final device = await ref.read(deviceRepositoryProvider).refresh();
          if (device == null || device.id != deviceId) {
            outcome = _Answer.blocked;
          } else {
            await _renumber(deviceId, device.lastSequence + 1);
            outcome = _Answer.conflict;
          }
        } on ApiFailure catch (failure) {
          await _failed(failure);
          outcome = _Answer.unanswered;
        }
      }
    } else if (gap) {
      await _renumber(deviceId, batch.nextSequence);
      outcome = _Answer.gap;
    }
    await _recordServerSequence(deviceId, batch.nextSequence - 1);
    await _syncState.pushed(deviceId, at);
    _set((s) => s.copyWith(pushedAt: at));
    return outcome;
  }

  Future<void> _accept(
    CommandResultResource result,
    OutboxCommand? row,
    DateTime at,
    Set<String> sentOrders,
  ) async {
    await _outbox.accept(result.commandId, at);
    if (row != null) sentOrders.addAll(OutboxStore.ordersOf([row]));
  }

  /// Marks the command refused and collects its records, to fold again
  /// without it once the batch is done.
  Future<void> _reject(
    CommandResultResource result,
    OutboxCommand? row,
    DateTime at,
    Set<RecordRef> rejected,
  ) async {
    appLog(
      'Command ${result.commandId} (${row?.type}) refused: '
      '${result.code} ${result.message}',
      name: 'sync',
    );
    // The outlet no longer issues tax invoices (T17 call 14): the device's
    // flag is read again once the batch is done, so no button offers one.
    if (result.code == RejectionCode.taxInvoicesNotOffered.value) {
      _taxInvoicesNotOffered = true;
    }
    await _outbox.reject(
      result.commandId,
      code: result.code ?? 'rejected',
      message: result.message,
      problems: result.problems,
      at: at,
    );
    // Every record it changed here (a cash payment's drawer too) folds
    // again without it.
    if (row != null) rejected.addAll(OutboxStore.refsOf(row));
  }

  /// Whether a batch had a `TaxInvoiceRequested` refused because the outlet
  /// issues none: [_push] then reads the device again.
  bool _taxInvoicesNotOffered = false;

  /// Reads the device again (`GET /device`), for its `tax_invoices`. A
  /// failure is let go: the next pairing check reads it.
  Future<void> _refreshDevice() async {
    try {
      await ref.read(deviceRepositoryProvider).refresh();
    } on ApiFailure catch (failure) {
      appLog('Device not read again: $failure', name: 'sync');
    }
  }

  /// Renumbers the pending commands from [next] and counts from the last.
  Future<void> _renumber(String deviceId, int next) =>
      _db.transaction(() async {
        final last = await _outbox.renumberFrom(next);
        await _syncState.issued(deviceId, last);
      });

  /// The server's count, as `GET /device` would say it.
  Future<void> _recordServerSequence(String deviceId, int lastSequence) =>
      (_db.update(_db.devices)..where((d) => d.id.equals(deviceId))).write(
        DevicesCompanion(lastSequence: Value(lastSequence)),
      );

  Future<void> _refold(Set<RecordRef> refs) => _db.transaction(() async {
    final context = await loadReducerContext(_db);
    if (context == null) return;
    for (final ref in refs) {
      await _records.refold(ref, context);
    }
  });

  Future<void> _block(String deviceId, String code) async {
    appLog('Outbox blocked: $code', name: 'sync');
    await _syncState.block(deviceId, code, _now());
    _set((s) => s.copyWith(blockedCode: code));
  }

  /// Clears a block (a manager checked the device): pushing starts again.
  Future<void> unblock() async {
    final sync = await _syncState.read();
    if (sync == null) return;
    await _syncState.unblock(sync.deviceId);
    _set((s) => s.copyWith(blockedCode: null));
    await syncNow();
  }

  Future<void> _failed(ApiFailure failure) async {
    appLog('Sync failed: $failure', name: 'sync');
    final delay = backOff[_failures.clamp(0, backOff.length - 1)];
    _failures++;
    final retryAt = _now().add(delay);
    _set(
      (s) => s.copyWith(
        failure: switch (failure) {
          ApiProblem(:final code) => code,
          ApiUnreachable() => 'unreachable',
          ApiBadResponse(:final status) => 'bad_response_$status',
        },
        retryAt: retryAt,
      ),
    );
    _retry?.cancel();
    _retry = Timer(delay, syncSoon);
    if (failure is ApiUnreachable) {
      // So the banner does not wait for the next check.
      unawaited(ref.read(connectionMonitorProvider.notifier).check());
    }
  }

  /// Reads the feed until it has no more; false when it stopped short.
  Future<bool> _pull(String deviceId) async {
    final sync = await _syncState.read();
    if (sync == null || sync.deviceId != deviceId) return false;
    var cursor = sync.feedShape == feedShape ? sync.cursor : null;
    String? catalogVersion;
    var restarts = 0;

    while (true) {
      final answer = await _api.changes(cursor);
      switch (answer) {
        case PullUnanswered(:final failure):
          await _failed(failure);
          return false;
        case PullRevoked():
        case PullUpdateRequired():
          return false;
        case PullCursorExpired():
        case PullInvalidCursor():
          if (cursor == null || restarts++ > 1) {
            await _failed(const ApiBadResponse(status: 422));
            return false;
          }
          if (answer is PullCursorExpired) {
            // The snapshot must hold every command sent: send them first.
            final pushed = await _push(deviceId);
            if (pushed == _Push.unanswered || pushed == _Push.revoked) {
              return false;
            }
          }
          await _syncState.dropCursor(deviceId);
          cursor = null;
          continue;
        case PullPage(:final page):
          final applied = await _apply(deviceId, page);
          if (!applied) return false;
          catalogVersion = page.catalogVersion;
          cursor = page.nextCursor;
          if (page.hasMore) continue;
      }
      break;
    }

    final at = _now();
    await _outbox.clearAccepted();
    await _db.transaction(() async {
      await _records.prune(at);
      await ref.read(practiceStoreProvider).prune(at);
      await _taxInvoices.prune(at, keep: RecordStore.keepFinal);
      await _outbox.pruneRejected(at);
    });
    _set((s) => s.copyWith(pulledAt: at));

    final stored = await ref.read(catalogRepositoryProvider).stored();
    if (stored?.version != catalogVersion) {
      try {
        await ref.read(catalogRepositoryProvider).refresh();
      } on ApiFailure catch (failure) {
        appLog('Catalogue fetch failed: $failure', name: 'sync');
      }
    }
    _nudgePhotos();
    return true;
  }

  /// Has the photo store download what the catalogue lists and it lacks
  /// (retrying what failed), without holding up the pull: whatever comes of
  /// it, the pull goes on.
  void _nudgePhotos() {
    void failed(Object error) =>
        appLog('Catalogue photos fill failed: $error', name: 'sync');
    try {
      unawaited(
        ref.read(catalogPhotosProvider.notifier).fillSoon().catchError(failed),
      );
    } on Object catch (error) {
      failed(error);
    }
  }

  /// Applies one feed page and saves its cursor, in one transaction.
  Future<bool> _apply(String deviceId, FeedPageResource page) =>
      _db.transaction(() async {
        final context = await loadReducerContext(_db);
        // Revoked or re-paired while the page was on its way.
        if (context == null || context.terminal.deviceId != deviceId) {
          return false;
        }
        final changes = [
          for (final change in page.changes)
            // A record type this app does not know is skipped: the cursor
            // moves past it, and a later app raises `feedShape` to fetch it.
            if (RecordType.values.tryByValue(change.type.toJson())
                case final type?)
              (type: type, id: change.id, document: change.document),
        ];
        // The server's tax invoices: no reducer, kept as sent.
        final invoices = [
          for (final change in page.changes)
            if (change.type.toJson() == TaxInvoiceDocument.feedType)
              (id: change.id, document: change.document),
        ];
        final at = _now();
        if (page.snapshot) {
          await _records.replaceSnapshot(changes, context);
          await _taxInvoices.replaceSnapshot(invoices, at);
        } else {
          for (final change in changes) {
            await _records.applyServer(
              change.type,
              change.id,
              change.document,
              context,
            );
          }
          for (final invoice in invoices) {
            await _taxInvoices.save(invoice.id, invoice.document, at);
          }
        }
        await _syncState.pulled(deviceId, page.nextCursor, _now());
        return true;
      });
}

enum _Answer { next, gap, conflict, blocked, unanswered }
