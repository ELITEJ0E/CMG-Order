import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/features/shell/domain/shell_tab.dart';

/// How each page is drawn in the bar and the rail.
extension NavDestination on ShellTab {
  IconData get icon => switch (this) {
    ShellTab.tables => LucideIcons.utensils,
    ShellTab.takeaway => LucideIcons.shoppingBag,
    ShellTab.orders => LucideIcons.inbox,
    ShellTab.cashSetup => LucideIcons.slidersHorizontal,
  };

  /// The top bar's label.
  String label(AppLocalizations l10n) => switch (this) {
    ShellTab.tables => l10n.navTables,
    ShellTab.takeaway => l10n.navTakeaway,
    ShellTab.orders => l10n.navOrders,
    ShellTab.cashSetup => l10n.navCashSetup,
  };

  /// The side rail's label: "Setup", as the rail has no room for
  /// "Cash & Setup".
  String railLabel(AppLocalizations l10n) =>
      this == ShellTab.cashSetup ? l10n.navCashSetupShort : label(l10n);
}
