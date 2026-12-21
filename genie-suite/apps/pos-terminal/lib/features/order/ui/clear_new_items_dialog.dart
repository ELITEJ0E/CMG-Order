import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';

/// "Clear {n} new items?" (`t5_clear_new_items`, 440 wide): Keep / Clear.
/// Clear takes every unsent line off in one change, with no toast (the
/// prototype has none).
Future<void> showClearNewItemsDialog(
  BuildContext context,
  WidgetRef ref, {
  required TicketSource source,
}) async {
  final ticket = ref.read(ticketControllerProvider(source));
  final count = ticket.unsent.fold(0, (sum, line) => sum + line.quantity);
  final clear = await showPosDialog<bool>(
    context: context,
    builder: (context) {
      final l10n = context.l10n;
      return PosDialog(
        width: PosDialogWidth.narrow,
        title: l10n.clearTitle(count),
        body: const SizedBox.shrink(),
        actions: [
          PosButton(
            label: l10n.clearKeep,
            variant: PosButtonVariant.tonal,
            onPressed: () => Navigator.of(context).pop(false),
          ),
          PosButton(
            label: l10n.clearConfirm,
            variant: PosButtonVariant.danger,
            onPressed: () => Navigator.of(context).pop(true),
          ),
        ],
      );
    },
  );
  if (clear != true || !context.mounted) return;
  await runTicketAction(context, (ticket) => ticket.clearNew(), source: source);
}
