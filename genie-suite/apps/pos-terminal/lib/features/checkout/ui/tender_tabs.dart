import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_controller.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';

/// The tender tabs (`.k-co2-tabs`): five equal columns on a grey track,
/// padded 4, 8 apart; the open tab slate with white text. Offline, the
/// tabs that need the connection are dimmed and still take a tap (which
/// says why, [onSelect] decides).
class TenderTabs extends StatelessWidget {
  const new({
    required this.selected,
    required this.offline,
    required this.onSelect,
    super.key,
  });

  final CheckoutTab selected;
  final bool offline;
  final ValueChanged<CheckoutTab> onSelect;

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Container(
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(
        color: CheckoutColors.track,
        borderRadius: BorderRadius.circular(14),
      ),
      child: Semantics(
        container: true,
        child: Row(
          children: [
            for (final (index, tab) in CheckoutTab.values.indexed) ...[
              if (index > 0) const SizedBox(width: 8),
              Expanded(
                child: ConsoleTab(
                  label: switch (tab) {
                    CheckoutTab.cash => l10n.checkoutTabCash,
                    CheckoutTab.card => l10n.checkoutTabCard,
                    CheckoutTab.duitNow => l10n.checkoutTabDuitNow,
                    CheckoutTab.eWallet => l10n.checkoutTabEWallet,
                    CheckoutTab.offline => l10n.checkoutTabOffline,
                  },
                  icon: switch (tab) {
                    CheckoutTab.cash => LucideIcons.banknote,
                    CheckoutTab.card => LucideIcons.creditCard,
                    CheckoutTab.duitNow => LucideIcons.qrCode,
                    CheckoutTab.eWallet => LucideIcons.wallet,
                    CheckoutTab.offline => LucideIcons.triangleAlert,
                  },
                  on: tab == selected,
                  dimmed: offline && tab.needsNetwork,
                  onTap: () => onSelect(tab),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
