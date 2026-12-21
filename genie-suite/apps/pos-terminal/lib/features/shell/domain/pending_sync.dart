import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'pending_sync.g.dart';

/// The commands waiting to be sent, in sequence order.
@Riverpod(keepAlive: true)
Stream<List<OutboxCommand>> pendingCommands(Ref ref) =>
    ref.watch(outboxStoreProvider).watchPending();

/// Orders made on this device that the server does not have yet, for the
/// offline banner and the top bar's "Offline (N)": the distinct orders the
/// pending commands change. Business day, drawer and clock commands are not
/// orders, so they don't count.
@Riverpod(keepAlive: true)
int pendingSyncCount(Ref ref) => switch (ref.watch(pendingCommandsProvider)) {
  AsyncData(:final value) => OutboxStore.ordersOf(value).length,
  _ => 0,
};
