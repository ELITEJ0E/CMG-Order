import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/l10n/gen/app_localizations.dart';

export 'package:pos_terminal/core/l10n/gen/app_localizations.dart';

extension AppLocalizationsX on BuildContext {
  /// The shell's strings in the device's language (EN, MS or ZH).
  AppLocalizations get l10n => AppLocalizations.of(this);
}
