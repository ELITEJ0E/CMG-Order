import 'dart:isolate';

import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/config/app_config.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'pin_checker.g.dart';

/// Checks a PIN against a bcrypt hash.
typedef PinChecker = Future<bool> Function(String pin, String hash);

/// The PIN a dev debug build takes for any staff member, so a developer is
/// not held up by whose PIN is whose. The PIN rules refuse it (one digit six
/// times), so no staff member can have it as their own.
const devBypassPin = '111111';

/// Whether [config]'s build takes [devBypassPin]: a dev flavour, debug build,
/// the same gate that lets a build use plain HTTP. A staging or prod build, or
/// a release build, has no such PIN.
bool devBypassAllowed(AppConfig config) =>
    kDebugMode && config.flavor == Flavor.dev;

/// [PinHash.check] on another isolate: a check takes tens of milliseconds
/// (cost 10), which would drop frames on the UI's. Tests override it.
///
/// A dev debug build also takes [devBypassPin] for anyone, at every PIN pad
/// and for the current PIN of a change.
@Riverpod(keepAlive: true)
PinChecker pinChecker(Ref ref) {
  final bypass = devBypassAllowed(ref.watch(appConfigProvider));
  return (pin, hash) {
    if (bypass && pin == devBypassPin) return Future.syncValue(true);
    return Isolate.run(() => PinHash.check(pin, hash));
  };
}
