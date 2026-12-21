import 'package:device_info_plus/device_info_plus.dart';
import 'package:flutter/foundation.dart';
import 'package:pos_terminal/core/network/app_version.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'device_description.g.dart';

/// What a pairing tells the Back Office about this tablet.
@immutable
class DeviceDescription {
  const new({
    required this.name,
    required this.platform,
    required this.appVersion,
  });

  /// The tablet's maker and model, e.g. "Samsung SM-X200": how the Back
  /// Office's device list names it until someone renames it.
  final String name;

  /// `android`.
  final String platform;

  /// The app's version and build, e.g. "0.1.0+1".
  final String appVersion;
}

/// Reads this tablet's [DeviceDescription]. Tests override it.
@Riverpod(keepAlive: true)
Future<DeviceDescription> deviceDescription(Ref ref) async {
  final appVersion = await ref.watch(appVersionProvider.future);
  final android = await DeviceInfoPlugin().androidInfo;
  final maker = android.manufacturer.trim();
  final model = android.model.trim();
  final name = [
    if (maker.isNotEmpty) '${maker[0].toUpperCase()}${maker.substring(1)}',
    if (model.isNotEmpty) model,
  ].join(' ');
  return DeviceDescription(
    name: name.isEmpty ? 'Android tablet' : name,
    platform: 'android',
    appVersion: appVersion,
  );
}
