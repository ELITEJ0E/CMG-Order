import 'package:flutter/widgets.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/checkout/ui/cash_stage.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';

/// A payment by amount being typed (e22, and e26 behind its card): payment
/// [number] of what is [left], on the sen-first keypad, "Pay remaining" for
/// all of it, and Continue to pay. What was typed and can't be taken is
/// said in red beside Pay remaining, until the next key.
class AmountSetup extends StatefulWidget {
  const new({
    required this.number,
    required this.left,
    required this.typed,
    required this.onKey,
    required this.onBackspace,
    required this.onPayRemaining,
    required this.onContinue,
    super.key,
  });

  final int number;

  /// What is left to pay before this payment.
  final Money left;

  /// The amount as typed; null while nothing is.
  final Money? typed;

  /// Answers the amount the key would have made, when that is above [left]
  /// and not taken.
  final Money? Function(String key) onKey;
  final VoidCallback onBackspace;
  final VoidCallback onPayRemaining;

  /// Null while the split is on its way.
  final VoidCallback? onContinue;

  @override
  State<AmountSetup> createState() => _AmountSetupState();
}

class _AmountSetupState extends State<AmountSetup> {
  /// The amount of the last key, above what is left.
  Money? _over;

  /// The commit was tapped at RM 0.00.
  bool _missing = false;

  void _key(String key) => setState(() {
    _missing = false;
    _over = widget.onKey(key);
  });

  void _backspace() {
    setState(() {
      _missing = false;
      _over = null;
    });
    widget.onBackspace();
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final left = widget.left;
    final typed = widget.typed ?? Money.zero;
    // Another till's change can leave less than was typed.
    final over = typed > left ? typed : _over;
    final error = over != null
        ? l10n.splitOverLeft(formatRinggit(over), formatRinggit(left))
        : _missing
        ? l10n.splitEnterAmount
        : null;
    final ready = typed.isPositive && typed <= left;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _AmountCard(
          title: l10n.paidPaymentNumber(widget.number),
          typed: typed,
          remaining: (left - typed).max(Money.zero),
          error: error,
          onPayRemaining: left.isPositive ? widget.onPayRemaining : null,
        ),
        SizedBox(height: tokens.space.x3),
        Expanded(
          child: CashKeypad(onKey: _key, onBackspace: _backspace),
        ),
        SizedBox(height: tokens.space.x3),
        CommitButton(
          label: typed.isPositive
              ? l10n.splitContinueAmount(formatRinggit(typed))
              : l10n.splitContinue,
          onPressed: ready ? widget.onContinue : null,
          onBlocked: typed.isPositive
              ? () {}
              : () => setState(() {
                  _over = null;
                  _missing = true;
                }),
        ),
      ],
    );
  }
}

/// The amount typed, what remains after it, and Pay remaining: 72 tall. An
/// [error] takes the place of what remains, so the keys never move; longer
/// than the room there, it wraps once.
class _AmountCard extends StatelessWidget {
  const new({
    required this.title,
    required this.typed,
    required this.remaining,
    required this.error,
    required this.onPayRemaining,
  });

  final String title;
  final Money typed;
  final Money remaining;
  final String? error;
  final VoidCallback? onPayRemaining;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final error = this.error;
    final label = tokens.text.xs.bold.body.copyWith(color: c.inkSubtle);
    final amount = Column(
      mainAxisAlignment: MainAxisAlignment.center,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(title, style: label),
        Text(
          formatRinggit(typed),
          maxLines: 1,
          style: tokens.text.lg
              .copyWith(fontWeight: FontWeight.w900)
              .lineHeight(1.15)
              .tabular
              .copyWith(color: typed.isPositive ? c.ink : c.inkSubtle),
        ),
      ],
    );
    return Container(
      height: 72,
      padding: const EdgeInsets.fromLTRB(16, 0, 12, 0),
      decoration: BoxDecoration(
        color: c.surface,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: c.line),
      ),
      child: Row(
        children: [
          if (error != null) ...[
            amount,
            const SizedBox(width: 16),
            Expanded(
              child: Semantics(
                liveRegion: true,
                child: Text(
                  error,
                  textAlign: TextAlign.end,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: tokens.text.sm.bold.body.copyWith(color: c.dangerInk),
                ),
              ),
            ),
          ] else ...[
            Expanded(child: amount),
            const SizedBox(width: 16),
            Column(
              mainAxisAlignment: MainAxisAlignment.center,
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Text(l10n.splitRemaining, style: label),
                Text(
                  formatRinggit(remaining),
                  style: tokens.text.md.heavy.body.tabular.copyWith(
                    color: c.ink,
                  ),
                ),
              ],
            ),
          ],
          const SizedBox(width: 16),
          PosButton(
            label: l10n.splitPayRemaining,
            size: PosButtonSize.sm,
            variant: PosButtonVariant.tonal,
            padding: 16,
            onPressed: onPayRemaining,
          ),
        ],
      ),
    );
  }
}
