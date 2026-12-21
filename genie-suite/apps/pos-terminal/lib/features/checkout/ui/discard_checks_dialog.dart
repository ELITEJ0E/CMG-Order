import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';

/// Asks before Back to full bill drops checks that hold items (e27).
/// Whether to drop them.
Future<bool> showDiscardChecksDialog(BuildContext context) async {
  final discard = await showPosDialog<bool>(
    context: context,
    builder: (context) {
      final l10n = context.l10n;
      return PosDialog(
        width: PosDialogWidth.narrow,
        title: l10n.splitDiscardTitle,
        subtitle: l10n.splitDiscardBody,
        actions: [
          PosButton(
            label: l10n.splitKeepEditing,
            variant: PosButtonVariant.tonal,
            padding: 24.5,
            onPressed: () => Navigator.of(context).pop(false),
          ),
          PosButton(
            label: l10n.splitDiscard,
            variant: PosButtonVariant.danger,
            // Its edge counts in the 26.
            padding: 24.5,
            onPressed: () => Navigator.of(context).pop(true),
          ),
        ],
      );
    },
  );
  return discard ?? false;
}
