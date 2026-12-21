import 'package:flutter/widgets.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/features/checkout/domain/check_draft.dart';

/// Asks which of the [checks] share the ticked items, each at its price in
/// [units], equally. Answers 2 or more of them, counted from 0; null to
/// leave the items where they are.
Future<Set<int>?> showShareChecksDialog(
  BuildContext context, {
  required List<Money> units,
  required int checks,
}) => showPosDialog<Set<int>>(
  context: context,
  builder: (_) => ShareChecksDialog(units: units, checks: checks),
);

class ShareChecksDialog extends StatefulWidget {
  const new({required this.units, required this.checks, super.key});

  final List<Money> units;
  final int checks;

  @override
  State<ShareChecksDialog> createState() => _ShareChecksDialogState();
}

class _ShareChecksDialogState extends State<ShareChecksDialog> {
  final Set<int> _picked = {0, 1};

  bool get _ready => _picked.length >= CheckDraft.minChecks;

  void _toggle(int check) => setState(() {
    if (!_picked.remove(check)) _picked.add(check);
  });

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final units = widget.units;

    return PosDialog(
      width: PosDialogWidth.narrow,
      title: l10n.splitShare,
      subtitle: l10n.splitShareSubtitle(
        l10n.splitItems(units.length),
        formatRinggit(Money.sum(units)),
      ),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (var check = 0; check < widget.checks; check++)
                _CheckChip(
                  label: l10n.splitCheck(check + 1),
                  on: _picked.contains(check),
                  onTap: () => _toggle(check),
                ),
            ],
          ),
          const SizedBox(height: 16),
          Semantics(
            liveRegion: true,
            child: _ready
                ? Row(
                    children: [
                      Expanded(
                        child: Text(
                          l10n.splitEachPays,
                          style: tokens.text.sm.body.copyWith(
                            color: c.inkSubtle,
                          ),
                        ),
                      ),
                      Text(
                        formatRinggit(
                          CheckDraft.largestShare(units, _picked.length),
                        ),
                        style: tokens.text.md.heavy.body.tabular.copyWith(
                          color: c.ink,
                        ),
                      ),
                    ],
                  )
                : SizedBox(
                    // The line keeps its height, so nothing moves.
                    height: 18 * 1.45,
                    child: Text(
                      l10n.splitPickChecks,
                      style: tokens.text.sm.body.copyWith(color: c.inkSubtle),
                    ),
                  ),
          ),
        ],
      ),
      actions: [
        PosButton(
          label: l10n.actionCancel,
          variant: PosButtonVariant.tonal,
          padding: 24.5,
          onPressed: () => Navigator.of(context).pop(),
        ),
        PosButton(
          label: l10n.splitShareDone,
          variant: PosButtonVariant.primary,
          keycap: true,
          padding: 26,
          onPressed: _ready ? () => Navigator.of(context).pop(_picked) : null,
        ),
      ],
    );
  }
}

/// A check to share with, on or off.
class _CheckChip extends StatelessWidget {
  const new({required this.label, required this.on, required this.onTap});

  final String label;
  final bool on;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Semantics(
      button: true,
      selected: on,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: tokens.sizes.buttonMd,
          padding: const EdgeInsets.symmetric(horizontal: 16),
          decoration: BoxDecoration(
            color: on ? c.accentSoft : c.surfaceTonal,
            borderRadius: BorderRadius.circular(tokens.radii.small),
            border: Border.all(
              color: on ? c.accent : c.surfaceTonal,
              width: 1.5,
            ),
          ),
          child: Center(
            widthFactor: 1,
            child: Text(
              label,
              style: tokens.text.sm.bold.copyWith(
                color: on ? c.accentInk : c.ink,
              ),
            ),
          ),
        ),
      ),
    );
  }
}
