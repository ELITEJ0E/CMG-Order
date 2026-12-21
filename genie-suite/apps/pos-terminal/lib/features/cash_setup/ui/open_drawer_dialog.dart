import 'package:collection/collection.dart';
import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/staff/ui/reason_picker.dart';

/// Open drawer (f08, 440): the catalogue's open-drawer reasons, none
/// picked; Open drawer waits for one. Pops the [ReasonChoice] picked, null
/// on Cancel; the approval comes after it (call 5).
class OpenDrawerDialog extends StatefulWidget {
  const new({required this.reasons, super.key});

  final List<ReasonChoice> reasons;

  @override
  State<OpenDrawerDialog> createState() => _OpenDrawerDialogState();
}

class _OpenDrawerDialogState extends State<OpenDrawerDialog> {
  String? _reasonId;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final reason = widget.reasons.firstWhereOrNull((r) => r.id == _reasonId);
    return PosDialog(
      width: PosDialogWidth.narrow,
      title: l10n.drawerOpenDrawer,
      body: ReasonPicker(
        inset: 14,
        reasons: widget.reasons,
        selectedId: _reasonId,
        onPick: (id) => setState(() => _reasonId = id),
      ),
      // The screenshot's footer: plain 48 `.k-btn`s with 16 at each end
      // not `.lg`'s 24.
      actions: [
        PosButton(
          label: l10n.actionCancel,
          variant: PosButtonVariant.tonal,
          padding: tokens.space.x4,
          onPressed: () => Navigator.of(context).pop(),
        ),
        PosButton(
          label: l10n.drawerOpenDrawer,
          variant: PosButtonVariant.primary,
          padding: tokens.space.x4,
          onPressed: reason == null
              ? null
              : () => Navigator.of(context).pop(reason),
        ),
      ],
    );
  }
}
