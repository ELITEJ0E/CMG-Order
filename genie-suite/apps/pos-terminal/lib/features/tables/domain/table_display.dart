import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/settings/device_settings_store.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

export 'package:pos_terminal/core/settings/device_settings.dart'
    show TableDisplay, TableDisplayChoice;

part 'table_display.g.dart';

/// The floor's Table display (slice T9 call 16): what the tiles show, kept
/// in the device's settings (default Amount and Dining time).
@Riverpod(keepAlive: true)
class TableDisplayNotifier extends _$TableDisplayNotifier {
  @override
  TableDisplayChoice build() =>
      ref.watch(deviceSettingsControllerProvider).tableDisplay;

  /// Switches [display] on or off ([TableDisplayChoice.toggle]) and keeps
  /// the choice.
  Future<void> toggle(TableDisplay display) => ref
      .read(deviceSettingsControllerProvider.notifier)
      .setTableDisplay(state.toggle(display));
}
