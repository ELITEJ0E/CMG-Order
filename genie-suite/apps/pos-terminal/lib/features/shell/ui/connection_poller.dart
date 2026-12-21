import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/staff/domain/staff_sync.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';

/// Keeps the connection check running while the app is in front, and stops
/// it in the background; keeps the staff list fresh ([StaffSync]) and the
/// outbox and records in sync ([SyncEngine]), running both again when the
/// app comes back to the front. Sits above every screen, the lock screen
/// too, so it also says "Back online, N orders synced" wherever the tablet
/// is.
class ConnectionPoller extends ConsumerStatefulWidget {
  const new({required this.child, super.key});

  final Widget child;

  @override
  ConsumerState<ConnectionPoller> createState() => _ConnectionPollerState();
}

class _ConnectionPollerState extends ConsumerState<ConnectionPoller> {
  late final AppLifecycleListener _lifecycle;

  ConnectionMonitor get _monitor =>
      ref.read(connectionMonitorProvider.notifier);

  @override
  void initState() {
    super.initState();
    _lifecycle = AppLifecycleListener(
      onResume: () {
        _monitor.resume();
        unawaited(ref.read(staffSyncProvider.notifier).refresh());
        ref.read(syncEngineProvider.notifier).resume();
      },
      onHide: () {
        _monitor.pause();
        ref.read(syncEngineProvider.notifier).pause();
      },
    );
    _monitor.resume();
  }

  @override
  void dispose() {
    _lifecycle.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    // Watched so both run for as long as the app does.
    ref
      ..watch(staffSyncProvider)
      ..watch(syncEngineProvider.select((s) => s.running))
      ..listen(syncEngineProvider.select((s) => s.backOnline), (_, next) {
        // Nothing to say when no order was waiting; going offline has the
        // banner.
        if (next == null || next.orders == 0) return;
        ref
            .read(toastsProvider.notifier)
            .show(
              context.l10n.syncBackOnline(next.orders),
              tone: ToastTone.success,
            );
      });
    return widget.child;
  }
}
