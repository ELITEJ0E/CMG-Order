import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/catalog/data/loaded_catalog.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';
import 'package:pos_terminal/features/staff/ui/approval_parts.dart';
import 'package:pos_terminal/features/tables/ui/floor_toast.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// "Cancel this order?" (e13, 440 wide): the catalogue's cancel reasons,
/// none picked; Cancel order waits for one. No PIN: cancelling an unpaid
/// order needs no approval (B5). A table's cancelled order frees it: the
/// floor shows, with the toast over it.
Future<void> showCancelOrderDialog(
  BuildContext context,
  WidgetRef ref, {
  required TicketSource source,
}) async {
  final ticket = ref.read(ticketControllerProvider(source));
  final catalog = await ref.loadedCatalog();
  if (!context.mounted) return;
  final reasons = [
    for (final reason
        in catalog?.reasons(api.ReasonKind.cancel) ??
            const <api.CatalogReasonResource>[])
      ReasonChoice(id: reason.id, label: reason.text),
  ];
  final reason = await showPosDialog<String>(
    context: context,
    builder: (_) =>
        CancelOrderDialog(number: ticket.displayNumber, reasons: reasons),
  );
  if (reason == null || !context.mounted) return;
  final l10n = context.l10n;
  final toasts = ref.read(toastsProvider.notifier);
  // Read before the cancel: the ⋯ that opened this goes with the order.
  final router = GoRouter.of(context);
  final placement = source is TableTicket ? floorToastPlacement(context) : null;
  final done = await runTicketAction(context, (ticket) async {
    await ticket.cancel(reason);
    return true;
  }, source: source);
  if (!(done ?? false)) return;
  if (source is TableTicket) router.goNamed('tables');
  toasts.show(l10n.orderCancelled, placement: placement);
}

class CancelOrderDialog extends StatefulWidget {
  const new({required this.number, required this.reasons, super.key});

  final String number;
  final List<ReasonChoice> reasons;

  @override
  State<CancelOrderDialog> createState() => _CancelOrderDialogState();
}

class _CancelOrderDialogState extends State<CancelOrderDialog> {
  String? _reasonId;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final picked = widget.reasons
        .where((reason) => reason.id == _reasonId)
        .firstOrNull;
    return PosDialog(
      width: PosDialogWidth.narrow,
      title: l10n.cancelTitle,
      subtitle: l10n.cancelBody(widget.number),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              // `.k08-rsn-h`: 16 bold, then the amber Required pill, green
              // Selected once a reason is picked.
              Text(
                l10n.cancelReason,
                style: tokens.text.sm.bold.copyWith(
                  color: c.ink,
                  height: 1.45,
                  leadingDistribution: TextLeadingDistribution.even,
                ),
              ),
              SizedBox(width: tokens.space.x2),
              if (picked == null)
                StepPill(
                  label: l10n.cancelRequired,
                  background: const Color(0xFFFEF3C7),
                  foreground: c.attentionInk,
                )
              else
                StepPill(
                  label: l10n.cancelSelected,
                  background: c.positiveSoft,
                  foreground: c.positive,
                ),
            ],
          ),
          SizedBox(height: tokens.space.x2),
          ReasonList(
            inset: 14,
            reasons: widget.reasons,
            selectedId: _reasonId,
            onPick: (id) => setState(() => _reasonId = id),
          ),
        ],
      ),
      actions: [
        PosButton(
          label: l10n.cancelKeep,
          variant: PosButtonVariant.tonal,
          // `.k-btn.lg`: 24 at each end.
          padding: 24,
          onPressed: () => Navigator.of(context).pop(),
        ),
        PosButton(
          label: l10n.orderMenuCancel,
          variant: PosButtonVariant.danger,
          // 24 inside the 1.5 border, which CSS adds to the width.
          padding: 25.5,
          onPressed: picked == null
              ? null
              : () => Navigator.of(context).pop(picked.label),
        ),
      ],
    );
  }
}
