import 'package:flutter_riverpod/flutter_riverpod.dart'
    show ProviderListenableSelect;
import 'package:pos_terminal/core/network/update_required.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'mode_banner_shown.g.dart';

@riverpod
bool modeBannerShown(Ref ref) {
  final training = ref.watch(trainingModeProvider);
  final offline = ref.watch(connectionMonitorProvider) is ConnectionOffline;
  final blocked = ref.watch(syncEngineProvider.select((s) => s.blocked));
  final updateRequired = ref.watch(appUpdateRequiredProvider) != null;
  return training || offline || blocked || updateRequired;
}
