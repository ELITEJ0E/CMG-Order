import 'package:flutter/foundation.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'device_status.g.dart';

/// A device of the counter as Devices (g06) lists it: the receipt printer,
/// the kitchen printer ([caption] its address), the barcode scanner, ….
@immutable
final class DeviceStatus {
  const new({required this.name, required this.ready, this.caption});

  final String name;
  final String? caption;

  /// Connected and working: "Ready", with Test. Else a warning card with
  /// Reconnect.
  final bool ready;

  @override
  bool operator ==(Object other) =>
      other is DeviceStatus &&
      other.name == name &&
      other.caption == caption &&
      other.ready == ready;

  @override
  int get hashCode => Object.hash(name, caption, ready);
}

/// The counter's devices (call 17). None until T12 wires the tablet's own
/// (printers, scanner, drawer kick): Devices then shows "No devices set up
/// on this counter yet." The g06 golden overrides it with the prototype's.
@Riverpod(keepAlive: true)
class DeviceStatusList extends _$DeviceStatusList {
  @override
  List<DeviceStatus> build() => const [];
}

/// The rail's Devices badge: how many are not ready ("1 issue"), none at 0.
@Riverpod(keepAlive: true)
int deviceIssues(Ref ref) =>
    ref.watch(deviceStatusListProvider).where((device) => !device.ready).length;
