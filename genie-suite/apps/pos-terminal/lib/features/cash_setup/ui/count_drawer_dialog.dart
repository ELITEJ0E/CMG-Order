import 'package:collection/collection.dart';
import 'package:flutter/widgets.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/keypad_card.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/cash_setup/domain/drawer.dart';
import 'package:pos_terminal/features/cash_setup/domain/money_entry.dart';
import 'package:pos_terminal/features/staff/ui/reason_picker.dart';

/// What Count & close answers: the cash counted and, with a difference,
/// the variance reason picked (null when the count matches).
@immutable
class CountDraft {
  const new({required this.counted, required this.difference, this.reason});

  final Money counted;

  /// Counted less expected: negative short, positive over.
  final Money difference;
  final ReasonChoice? reason;
}

/// Count & close drawer (g12): the keypad card with the expected cash, the
/// note line and room for the variance reasons on the left, the counted
/// cash on the right. It never changes size and checks on Close (call 7):
///
/// - while counting the note reads calmly: nothing, "Difference: RM 197.45
///   short" / "over", or "Counted cash matches.";
/// - Close drawer with a difference and no reason turns the note crimson
///   ("Short by RM 197.45.") and shows the variance reasons, in space kept
///   for them from the start; Close then waits for a reason;
/// - a matching count, or one with its reason, pops a [CountDraft].
///
/// Close is off until something is typed; RM 0.00 (an empty drawer) is a
/// count.
class CountDrawerDialog extends StatefulWidget {
  const new({required this.drawer, required this.reasons, super.key});

  final CounterDrawer drawer;
  final List<ReasonChoice> reasons;

  @override
  State<CountDrawerDialog> createState() => _CountDrawerDialogState();
}

class _CountDrawerDialogState extends State<CountDrawerDialog> {
  MoneyEntry _entry = const MoneyEntry.empty();
  String? _reasonId;

  /// Close was tapped with a difference: the reasons show.
  bool _asked = false;

  void _key(String key) => setState(() => _entry = _entry.key(key));

  void _backspace() => setState(() => _entry = _entry.backspace());

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final expected = widget.drawer.figures.expected;
    final counted = _entry.amount;
    final difference = counted == null
        ? null
        : widget.drawer.figures.differenceFrom(counted);
    final varies = difference != null && !difference.isZero;
    final reason = varies
        ? widget.reasons.firstWhereOrNull((r) => r.id == _reasonId)
        : null;
    final showReasons = _asked && varies;
    final missing = showReasons && reason == null;

    final gap = difference == null
        ? null
        : formatRinggit(Money.sen(difference.sen.abs()));
    final note = switch (difference) {
      null => '',
      _ when !varies => l10n.drawerCountMatches,
      _ when missing && difference.isNegative => l10n.drawerShortBy(gap!),
      _ when missing => l10n.drawerOverBy(gap!),
      _ when difference.isNegative => l10n.drawerDifferenceShort(gap!),
      _ => l10n.drawerDifferenceOver(gap!),
    };

    void close() {
      if (varies && reason == null) {
        setState(() => _asked = true);
        return;
      }
      Navigator.of(context).pop(
        CountDraft(counted: counted!, difference: difference!, reason: reason),
      );
    }

    final expectedRow = Container(
      padding: EdgeInsets.symmetric(
        horizontal: tokens.space.x4,
        vertical: tokens.space.x3,
      ),
      decoration: BoxDecoration(
        color: const Color(0xFFF6F8FC),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: const Color(0xFFDCE2EE)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.baseline,
        textBaseline: TextBaseline.alphabetic,
        children: [
          Expanded(
            child: Text(
              l10n.drawerExpected,
              style: tokens.text.sm.copyWith(
                color: c.inkMuted,
                height: 1.45,
                leadingDistribution: TextLeadingDistribution.even,
              ),
            ),
          ),
          Text(
            formatRinggit(expected),
            style: tokens.text.md.heavy.tabular.copyWith(
              color: c.ink,
              height: 1.45,
              leadingDistribution: TextLeadingDistribution.even,
            ),
          ),
        ],
      ),
    );

    final noteLine = Semantics(
      liveRegion: true,
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 20),
        child: Text(
          note,
          style:
              (missing
                      ? tokens.text.sm.bold.copyWith(color: c.dangerInk)
                      : tokens.text.sm.copyWith(color: c.inkMuted))
                  .copyWith(
                    height: 20 / 16,
                    leadingDistribution: TextLeadingDistribution.even,
                  ),
        ),
      ),
    );

    // Laid out from the start, so the card never grows: invisible, not
    // tappable and not read until Close asks for a reason.
    final reasons = Visibility(
      visible: showReasons,
      maintainSize: true,
      maintainAnimation: true,
      maintainState: true,
      child: ReasonPicker(
        reasons: widget.reasons,
        selectedId: _reasonId,
        onPick: (id) => setState(() => _reasonId = id),
      ),
    );

    return KeypadCard(
      title: l10n.drawerCountClose,
      subtitle: widget.drawer.counterName,
      valueLabel: l10n.drawerCountedCash,
      value: counted,
      onKey: _key,
      onBackspace: _backspace,
      commitLabel: l10n.drawerCloseDrawer,
      onCommit: counted == null || missing ? null : close,
      children: [expectedRow, noteLine, reasons],
    );
  }
}
