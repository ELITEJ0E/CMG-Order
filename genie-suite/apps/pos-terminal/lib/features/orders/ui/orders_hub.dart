import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/orders/domain/kitchen_queue.dart';
import 'package:pos_terminal/features/orders/domain/orders_part.dart';
import 'package:pos_terminal/features/shell/ui/count_badge.dart';

/// The Orders hub (the prototype's `o08Hub`, slice T8 call 2): on the
/// canvas 16 in (`.k-oh-wrap`), a white panel (`.k-oh-main`: a 1px edge,
/// radius 18, padding 16 24, clipped) with the head above the [part]'s
/// [body], 16 apart.
///
/// The head (`.o08-head`): "Orders", the segmented switch Incoming / Queue
/// / Order history, and Find delivery order at the right. Incoming and Find
/// delivery order are drawn disabled until online orders come (T15c).
class OrdersHub extends StatelessWidget {
  const new({required this.part, required this.body, super.key});

  final OrdersPart part;
  final Widget body;

  /// The panel's 1px edge, `rgba(15,23,42,.12)`.
  static const edge = Color(0x1F0F172A);

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final radius = BorderRadius.circular(18);
    return Padding(
      padding: EdgeInsets.all(tokens.space.x4),
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: c.surface,
          borderRadius: radius,
          border: Border.all(color: edge),
        ),
        child: ClipRRect(
          borderRadius: radius,
          child: Padding(
            // 16 24 inside the 1px edge.
            padding: const EdgeInsets.fromLTRB(25, 17, 25, 17),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  children: [
                    Semantics(
                      header: true,
                      child: Text(
                        l10n.navOrders,
                        style: tokens.text.lg.heavy
                            .lineHeight(1.2)
                            .copyWith(color: c.ink),
                      ),
                    ),
                    SizedBox(width: tokens.space.x4),
                    _PartSwitch(current: part),
                    const Spacer(),
                    PosButton(
                      label: l10n.ordersHubFindDelivery,
                      icon: LucideIcons.search,
                      size: PosButtonSize.sm,
                      variant: PosButtonVariant.tonal,
                      // T15c builds the lookup.
                      onPressed: null,
                    ),
                  ],
                ),
                SizedBox(height: tokens.space.x4),
                Expanded(child: body),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// The segmented switch (`.k-oh-seg`): `#EEF1F6`, padding 4, radius 12, its
/// buttons 4 apart; each 40 tall, padding 0 16, radius 8, 16/700 ink2, the
/// current one white and ink with a soft shadow. A tap shows the part. Queue
/// has its cards' count 8 right of its label (none at 0), and is disabled
/// (ink3) until the store's first read; Incoming is until T15c.
class _PartSwitch extends ConsumerWidget {
  const new({required this.current});

  final OrdersPart current;

  static const fill = Color(0xFFEEF1F6);

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final queued = ref.watch(
      kitchenQueueProvider.select((queue) => queue?.count),
    );
    Widget button(OrdersPart part, String label, {int count = 0}) {
      final selected = part == current;
      final enabled = switch (part) {
        OrdersPart.incoming => false,
        OrdersPart.queue => queued != null,
        OrdersPart.history => true,
      };
      return Semantics(
        button: true,
        selected: selected,
        enabled: enabled,
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: enabled
              ? () => ref.read(shownOrdersPartProvider.notifier).show(part)
              : null,
          child: Container(
            height: 40,
            padding: EdgeInsets.symmetric(horizontal: tokens.space.x4),
            alignment: Alignment.center,
            decoration: selected
                ? BoxDecoration(
                    color: c.surface,
                    borderRadius: BorderRadius.circular(8),
                    boxShadow: const [
                      BoxShadow(
                        color: Color(0x1F0F172A),
                        offset: Offset(0, 1),
                        blurRadius: 3,
                      ),
                    ],
                  )
                : null,
            child: Row(
              mainAxisSize: MainAxisSize.min,
              spacing: tokens.space.x2,
              children: [
                Text(
                  label,
                  maxLines: 1,
                  style: tokens.text.sm.bold
                      .lineHeight(1)
                      .copyWith(
                        color: selected
                            ? c.ink
                            : enabled
                            ? c.inkMuted
                            : c.inkSubtle,
                      ),
                ),
                if (count > 0)
                  CountBadge(
                    count: count,
                    size: 22,
                    color: const Color(0xFFE5EAF3),
                    ink: c.ink,
                  ),
              ],
            ),
          ),
        ),
      );
    }

    return Container(
      padding: EdgeInsets.all(tokens.space.x1),
      decoration: BoxDecoration(
        color: fill,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        spacing: tokens.space.x1,
        children: [
          button(OrdersPart.incoming, l10n.ordersHubIncoming),
          button(OrdersPart.queue, l10n.ordersHubQueue, count: queued ?? 0),
          button(OrdersPart.history, l10n.ordersHubHistory),
        ],
      ),
    );
  }
}
