import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/core/time/clock_format.dart';

/// The clock as the bar and the rail show it ("2:31 pm").
String shellClockText(BuildContext context, WidgetRef ref) {
  final time = ref.watch(wallClockProvider).value ?? ref.watch(clockProvider)();
  return formatClockTime(time, Localizations.localeOf(context));
}
