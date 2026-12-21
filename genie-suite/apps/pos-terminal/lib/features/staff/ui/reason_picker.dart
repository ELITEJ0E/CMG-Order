import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/staff/ui/approval_parts.dart';

/// A dialog's reasons (`.k08-rsn`): "Reason" 16/700 with the amber
/// "Required" pill ("Selected", green, once one is picked), then the list 8
/// under it. With no reasons of the kind set up, "No reasons set up in
/// Back Office." in their place (the dialog then can't commit). The drawer
/// dialogs (T7) and a refund's reason step (T8) ask with it.
class ReasonPicker extends StatelessWidget {
  const new({
    required this.reasons,
    required this.selectedId,
    required this.onPick,
    super.key,
    this.inset = 12,
    this.smallInColumns = true,
  });

  final List<ReasonChoice> reasons;
  final String? selectedId;
  final ValueChanged<String> onPick;

  /// The rows' inset: 12 on the keypad card's left (`.k62-left`), 14 in a
  /// plain dialog (`.k08-rad`).
  final double inset;

  /// [ReasonList.smallInColumns].
  final bool smallInColumns;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final picked = reasons.any((reason) => reason.id == selectedId);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            Text(
              l10n.drawerReason,
              style: tokens.text.sm.bold.body.copyWith(color: c.ink),
            ),
            SizedBox(width: tokens.space.x2),
            if (picked)
              StepPill(
                label: l10n.approvalSelected,
                background: c.positiveSoft,
                foreground: c.positive,
              )
            else
              StepPill(
                label: l10n.approvalRequired,
                background: const Color(0xFFFEF3C7),
                foreground: c.attentionInk,
              ),
          ],
        ),
        SizedBox(height: tokens.space.x2),
        if (reasons.isEmpty)
          Text(
            l10n.drawerNoReasons,
            style: tokens.text.sm.copyWith(color: c.inkSubtle),
          )
        else
          ReasonList(
            inset: inset,
            smallInColumns: smallInColumns,
            reasons: reasons,
            selectedId: selectedId,
            onPick: onPick,
          ),
      ],
    );
  }
}
