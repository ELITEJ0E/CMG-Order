import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/ledger_card.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/cash_setup/domain/device_status.dart';
import 'package:pos_terminal/features/cash_setup/ui/hub_parts.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';

/// Devices (g06, call 17): the counter's devices from
/// [deviceStatusListProvider]. Each one not ready in a warning card with
/// Reconnect; the ready ones in a ledger card, each with its "Ready" pill
/// and Test. With none (until T12 wires the tablet's printers and scanner)
/// a muted line.
///
/// Reconnect and Test only toast for now ("Looking for …", "Test page sent to
/// …"): T12 wires them to the devices.
class DevicesSection extends ConsumerWidget {
  const new({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final devices = ref.watch(deviceStatusListProvider);
    final issues = [
      for (final device in devices)
        if (!device.ready) device,
    ];
    final ready = [
      for (final device in devices)
        if (device.ready) device,
    ];
    final toasts = ref.read(toastsProvider.notifier);

    return HubPage(
      head: HubHead(
        title: l10n.cashSetupDevices,
        subtitle: ref.watch(deviceSessionProvider).value?.counterName,
        maxWidth: HubWidth.narrow,
      ),
      children: [
        ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: HubWidth.narrow),
          // `.k-hub-measure`: 12 apart.
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: tokens.space.x3,
            children: [
              if (devices.isEmpty)
                Text(
                  l10n.devicesNone,
                  style: tokens.text.sm.body.copyWith(
                    color: tokens.colors.inkSubtle,
                  ),
                ),
              for (final device in issues)
                _DeviceIssueCard(
                  device: device,
                  onReconnect: () => toasts.show(
                    l10n.devicesToastReconnect(device.name.toLowerCase()),
                  ),
                ),
              if (ready.isNotEmpty)
                LedgerCard(
                  rows: [
                    for (final device in ready)
                      _ReadyDeviceRow(
                        device: device,
                        onTest: () => toasts.show(
                          l10n.devicesToastTest(device.name.toLowerCase()),
                        ),
                      ),
                  ],
                ),
            ],
          ),
        ),
      ],
    );
  }
}

/// Reconnect's and Test's padding a side (R: "Test" 58 wide, 1.5 borders).
const _buttonPadding = 12.5;

/// A device not ready (`.k-warn-card`): `#FFFBEB`, 1.5px `#F3CF7A`, radius
/// 14, padding 16, gap 12; the alert icon, the name 18/700 over "Not
/// connected" 14/700 in amber ink, and Reconnect (40 secondary).
class _DeviceIssueCard extends StatelessWidget {
  const new({required this.device, required this.onReconnect});

  final DeviceStatus device;
  final VoidCallback onReconnect;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: c.attentionSoft,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: c.attentionLine, width: 1.5),
      ),
      child: Row(
        spacing: tokens.space.x3,
        children: [
          Icon(LucideIcons.triangleAlert, size: 20, color: c.attentionInk),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  device.name,
                  style: tokens.text.md.bold.body.copyWith(color: c.ink),
                ),
                Text(
                  context.l10n.devicesNotConnected,
                  style: tokens.text.xs.bold.body.copyWith(
                    color: c.attentionInk,
                  ),
                ),
              ],
            ),
          ),
          PosButton(
            label: context.l10n.devicesReconnect,
            size: PosButtonSize.sm,
            padding: _buttonPadding,
            onPressed: onReconnect,
          ),
        ],
      ),
    );
  }
}

/// A ready device's ledger row: the name 18/700 with its caption (the
/// kitchen printer's address) 14 muted under it; the "Ready" pill pushed
/// right and Test (40 secondary) after it.
class _ReadyDeviceRow extends StatelessWidget {
  const new({required this.device, required this.onTest});

  final DeviceStatus device;
  final VoidCallback onTest;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final caption = device.caption;
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  device.name,
                  // 18, not the map's 16: R's names are 12 % wider.
                  style: tokens.text.md.bold.body.copyWith(color: c.ink),
                ),
                if (caption != null)
                  Text(
                    caption,
                    style: tokens.text.xs.body.copyWith(color: c.inkSubtle),
                  ),
              ],
            ),
          ),
          SizedBox(width: tokens.space.x4),
          HubPill(label: context.l10n.devicesReady, tone: HubPillTone.ok),
          // The row's 16 and the button's own 12 (`margin-left`).
          const SizedBox(width: 28),
          PosButton(
            label: context.l10n.devicesTest,
            size: PosButtonSize.sm,
            padding: _buttonPadding,
            onPressed: onTest,
          ),
        ],
      ),
    );
  }
}
