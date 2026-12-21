import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/pos_text_field.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';

/// The order note (`t5_order_note`): one field of up to 500 characters,
/// printed on the kitchen ticket. Remove note shows when there is one.
Future<void> showOrderNoteDialog(
  BuildContext context,
  WidgetRef ref,
  String note, {
  required TicketSource source,
}) async {
  final saved = await showPosDialog<String>(
    context: context,
    builder: (_) => OrderNoteDialog(note: note),
  );
  if (saved == null || saved.trim() == note || !context.mounted) return;
  final l10n = context.l10n;
  final toasts = ref.read(toastsProvider.notifier);
  final done = await runTicketAction(context, (ticket) async {
    await ticket.setNote(saved);
    return true;
  }, source: source);
  if (!(done ?? false)) return;
  if (saved.trim().isEmpty) {
    toasts.show(l10n.noteRemoved);
  } else {
    toasts.show(l10n.noteSaved, tone: ToastTone.success);
  }
}

class OrderNoteDialog extends StatefulWidget {
  const new({required this.note, super.key});

  /// The contract's cap on an order note.
  static const maxLength = 500;

  final String note;

  @override
  State<OrderNoteDialog> createState() => _OrderNoteDialogState();
}

class _OrderNoteDialogState extends State<OrderNoteDialog> {
  late final _controller = TextEditingController(text: widget.note);

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return PosDialog(
      title: l10n.noteTitle,
      subtitle: l10n.noteSubtitle,
      body: PosTextField(
        controller: _controller,
        autofocus: true,
        hint: l10n.notePlaceholder,
        semanticLabel: l10n.noteTitle,
        maxLength: OrderNoteDialog.maxLength,
        maxLines: 4,
        minLines: 3,
      ),
      actions: [
        if (widget.note.isNotEmpty)
          PosButton(
            label: l10n.noteRemove,
            variant: PosButtonVariant.danger,
            onPressed: () => Navigator.of(context).pop(''),
          ),
        PosButton(
          label: l10n.noteCancel,
          variant: PosButtonVariant.tonal,
          onPressed: () => Navigator.of(context).pop(),
        ),
        PosButton(
          label: l10n.noteSave,
          variant: PosButtonVariant.primary,
          keycap: true,
          onPressed: () => Navigator.of(context).pop(_controller.text),
        ),
      ],
    );
  }
}
