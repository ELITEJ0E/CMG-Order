import 'package:flutter/widgets.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_stepper.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_stage.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';

/// A bill of [total] being split equally (e07, e24): how many guests, what
/// each one pays, and Continue to pay.
class EqualSetup extends StatelessWidget {
  const new({
    required this.total,
    required this.guests,
    required this.onGuests,
    required this.onContinue,
    required this.onTooSmall,
    super.key,
  });

  final Money total;
  final int guests;
  final ValueChanged<int> onGuests;

  /// Null while the split is on its way.
  final VoidCallback? onContinue;

  /// A tap on the commit while a guest would pay RM 0.00, which no split
  /// allows.
  final VoidCallback onTooSmall;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final amounts = SplitCalculator.equally(total, guests);
    final tooSmall = amounts.any((amount) => !amount.isPositive);

    Widget card(int index) => Expanded(
      child: index >= amounts.length
          ? const SizedBox.shrink()
          : _GuestCard(number: index + 1, amount: amounts[index]),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                l10n.splitGuests,
                style: tokens.text.md.heavy.body.copyWith(color: c.ink),
              ),
            ),
            PosStepper(
              value: guests,
              min: SplitSetup.minGuests,
              max: SplitSetup.maxGuests,
              style: PosStepperStyle.guests,
              label: l10n.splitGuests,
              onChanged: onGuests,
            ),
          ],
        ),
        SizedBox(height: tokens.space.x3),
        Expanded(
          child: SingleChildScrollView(
            child: Column(
              children: [
                for (var index = 0; index < amounts.length; index += 2) ...[
                  if (index > 0) const SizedBox(height: 8),
                  Row(
                    children: [
                      card(index),
                      const SizedBox(width: 8),
                      card(index + 1),
                    ],
                  ),
                ],
              ],
            ),
          ),
        ),
        SizedBox(height: tokens.space.x3),
        CommitButton(
          label: l10n.splitContinueGuests(guests),
          onPressed: tooSmall ? null : onContinue,
          onBlocked: tooSmall ? onTooSmall : () {},
        ),
      ],
    );
  }
}

/// A guest's number, name and amount.
class _GuestCard extends StatelessWidget {
  const new({required this.number, required this.amount});

  final int number;
  final Money amount;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return MergeSemantics(
      child: Container(
        height: 56,
        padding: const EdgeInsets.symmetric(horizontal: 16),
        decoration: BoxDecoration(
          color: c.surface,
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: CheckoutColors.partEdge),
        ),
        child: Row(
          children: [
            ExcludeSemantics(
              child: PartCircle(
                size: 28,
                color: c.accentSoft,
                child: Text('$number', style: TextStyle(color: c.accentInk)),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Text(
                context.l10n.splitGuest(number),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: tokens.text.sm.body.copyWith(color: CheckoutColors.ink2),
              ),
            ),
            Text(
              formatRinggit(amount),
              style: tokens.text.md.heavy.body.tabular.copyWith(color: c.ink),
            ),
          ],
        ),
      ),
    );
  }
}
