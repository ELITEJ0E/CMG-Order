import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/order/domain/held_orders.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';

/// The held takeaway orders (c10, 560 wide, a × and no footer), oldest
/// hold first; a tap resumes one onto the ticket.
Future<void> showHeldOrdersDialog(BuildContext context, WidgetRef ref) async {
  final orderId = await showPosDialog<String>(
    context: context,
    builder: (_) => const HeldOrdersDialog(),
  );
  if (orderId == null || !context.mounted) return;
  final l10n = context.l10n;
  final toasts = ref.read(toastsProvider.notifier);
  final number = await runTicketAction(
    context,
    (ticket) => ticket.resume(orderId),
    source: const TakeawayTicket(),
  );
  if (number != null) toasts.show(l10n.orderResumed(number));
}

class HeldOrdersDialog extends ConsumerWidget {
  const new({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final orders = ref.watch(heldTakeawayOrdersProvider);
    return PosDialog(
      title: l10n.heldTitle,
      subtitle: l10n.heldSubtitle(orders.length),
      showClose: true,
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (i, order) in orders.indexed) ...[
            if (i > 0) SizedBox(height: tokens.space.x2),
            _HeldRow(
              order: order,
              onTap: () => Navigator.of(context).pop(order.id),
            ),
          ],
        ],
      ),
    );
  }
}

class _HeldRow extends StatelessWidget {
  const new({required this.order, required this.onTap});

  final OrderDocument order;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final items = order.lines.fold(0, (sum, line) => sum + line.quantity);
    final heldAt = (order.heldAt ?? order.openedAt).toLocal();
    return Semantics(
      button: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          constraints: const BoxConstraints(minHeight: 48),
          padding: EdgeInsets.symmetric(
            horizontal: tokens.space.x4,
            vertical: 10,
          ),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(tokens.radii.small),
            border: Border.all(color: c.line),
          ),
          child: Row(
            children: [
              Icon(
                LucideIcons.shoppingBag,
                size: tokens.sizes.icon,
                color: c.ink,
              ),
              SizedBox(width: tokens.space.x3),
              Expanded(
                child: Text(
                  l10n.heldRow(
                    items,
                    order.displayNumber,
                    formatRinggit(order.bill.total),
                  ),
                  style: tokens.text.md.copyWith(
                    fontWeight: FontWeight.w600,
                    color: c.ink,
                  ),
                ),
              ),
              SizedBox(width: tokens.space.x3),
              Text(
                l10n.heldAt(
                  formatClockTime(heldAt, Localizations.localeOf(context)),
                ),
                style: tokens.text.xs.copyWith(
                  color: c.inkSubtle,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
