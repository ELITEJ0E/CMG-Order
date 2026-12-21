import 'dart:developer' as developer;

import 'package:flutter/foundation.dart';

/// Writes [message] to the app's log under [name] (`dart:developer`), and
/// hands it to [appLogTap] when a test has set one: `developer.log` can't be
/// caught otherwise, and the privacy guards read what is logged (T17 call
/// 19).
void appLog(String message, {required String name}) {
  appLogTap?.call(name, message);
  developer.log(message, name: name);
}

/// Hears every [appLog] line while set; for tests.
@visibleForTesting
void Function(String name, String message)? appLogTap;
