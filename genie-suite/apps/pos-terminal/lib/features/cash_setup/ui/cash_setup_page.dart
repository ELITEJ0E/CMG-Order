import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/settings/device_settings_store.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/cash_setup/ui/cash_setup_rail.dart';
import 'package:pos_terminal/features/cash_setup/ui/counter_modes_section.dart';
import 'package:pos_terminal/features/cash_setup/ui/current_drawer_section.dart';
import 'package:pos_terminal/features/cash_setup/ui/devices_section.dart';
import 'package:pos_terminal/features/cash_setup/ui/drawer_history_section.dart';
import 'package:pos_terminal/features/cash_setup/ui/end_of_day_section.dart';

/// Cash & Setup, the prototype's hub (`.k-hub.k45-hub`, call 1): the dark
/// sub-rail beside the page card of the [section] shown, each section a
/// child route of `/cash-setup`: Current drawer, Drawer history, End of
/// day, Devices, Counter & modes.
///
/// Current drawer is the branch's root and every other section is pushed
/// over it, so a section beneath stays mounted: sections react to
/// providers, not to being shown again.
///
/// With the top bar the hub draws its own [CashSetupRail]: a grid of 232 |
/// the rest, 16 apart and 16 in. In the side rail layout `AppShell` docks
/// the sub-rail beside the side rail (the dual rail), and the hub draws the
/// page card only.
class CashSetupPage extends ConsumerWidget {
  const new({required this.section, super.key});

  final CashSetupSection section;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final gap = PosTokens.of(context).space.x4;
    final docked =
        ref.watch(deviceSettingsControllerProvider.select((s) => s.layout)) ==
        NavLayout.sideRail;
    final page = switch (section) {
      CashSetupSection.drawer => const CurrentDrawerSection(),
      CashSetupSection.history => const DrawerHistorySection(),
      CashSetupSection.endOfDay => const EndOfDaySection(),
      CashSetupSection.devices => const DevicesSection(),
      CashSetupSection.counter => const CounterModesSection(),
    };

    return Padding(
      padding: EdgeInsets.all(gap),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (!docked) ...[
            CashSetupRail(current: section),
            SizedBox(width: gap),
          ],
          Expanded(child: page),
        ],
      ),
    );
  }
}
