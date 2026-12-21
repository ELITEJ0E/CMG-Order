import 'dart:async';
import 'dart:math';

import 'package:flutter/rendering.dart';
import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/scroll_fade.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_stage.dart';
import 'package:pos_terminal/features/checkout/domain/split_view.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';
import 'package:pos_terminal/features/checkout/ui/split_words.dart';

/// The parts of a split bill over the tender tabs (e25): paid ones with a
/// green check, the one being paid ([target]) in indigo, the others grey.
/// By amount the parts are the payments, with "The rest" last. A check
/// still to pay takes a tap ([onPick] with its part ID); a paid part does
/// with [onPaid], and has a green ring until those details close. While the
/// rest is paid as one it stands for every part still to pay. [trailing]
/// stands at the right. More parts than fit scroll sideways, no further than
/// it takes to see the one being paid.
class PartStrip extends StatefulWidget {
  const new({
    required this.view,
    super.key,
    this.target,
    this.onPick,
    this.onPaid,
    this.trailing,
  });

  final SplitView view;

  /// Null while none is being paid: an amount is typed, or all are paid.
  final PayTarget? target;
  final ValueChanged<String>? onPick;

  /// Shows how a part was paid, beside its chip (the context given).
  final Future<void> Function(BuildContext chip, SplitPartView part)? onPaid;
  final Widget? trailing;

  static const height = 44.0;

  @override
  State<PartStrip> createState() => _PartStripState();
}

class _PartStripState extends State<PartStrip> {
  /// How far inside the strip's edges the part being paid stays, so it isn't
  /// under their fade.
  static const double _margin = 24;

  final ScrollController _scroll = ScrollController();

  /// The chip of the part being paid.
  final GlobalKey _now = GlobalKey();

  /// A payment of the part whose details are open: its number may change
  /// under them.
  String? _open;

  Future<void> _details(BuildContext chip, SplitPartView part) async {
    setState(() => _open = part.payments.first.id);
    await widget.onPaid!(chip, part);
    if (mounted) setState(() => _open = null);
  }

  @override
  void initState() {
    super.initState();
    _reveal(Duration.zero);
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  @override
  void didUpdateWidget(PartStrip oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.target?.number != widget.target?.number) {
      _reveal(const Duration(milliseconds: 200));
    }
  }

  /// Scrolls the part being paid into view, and only as far as that takes:
  /// the parts before it stay in sight while there is room.
  void _reveal(Duration duration) {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final chip = _now.currentContext?.findRenderObject();
      if (chip == null || !_scroll.hasClients) return;
      final viewport = RenderAbstractViewport.of(chip);
      final position = _scroll.position;
      // Where the chip's left and right edges meet the margins.
      final most = viewport.getOffsetToReveal(chip, 0).offset - _margin;
      final least = viewport.getOffsetToReveal(chip, 1).offset + _margin;
      final from = position.pixels;
      final to = (from < least ? least : min(from, most)).clamp(
        position.minScrollExtent,
        position.maxScrollExtent,
      );
      if (to == from) return;
      if (duration == Duration.zero) {
        position.jumpTo(to);
      } else {
        unawaited(
          position.animateTo(to, duration: duration, curve: Curves.ease),
        );
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    final view = widget.view;
    final mode = view.split.mode;
    final target = widget.target;
    final rest = target != null && target.number == null;

    final chips = <Widget>[
      for (final part in view.parts)
        if (part.paid)
          Builder(
            key: ValueKey(part.number),
            builder: (chip) => _Chip.paid(
              amount: part.amount,
              label: l10n.partSemantics(
                l10n.partName(mode, part.number),
                part.amount,
                paid: true,
              ),
              ring: part.payments.any((payment) => payment.id == _open),
              // Covered by payments that named another part, or none: it has
              // no details of its own.
              onTap: widget.onPaid == null || part.payments.isEmpty
                  ? null
                  : () => unawaited(_details(chip, part)),
            ),
          )
        else if (part.number == target?.number)
          _paying(part.number, part.left, mode)
        else if (!rest)
          _due(part, mode),
      if (rest) _paying(null, target.amount, mode),
    ];
    // By amount the payment being taken is not one of the parts yet.
    if (mode == SplitMode.amount && target != null) {
      if (target.number case final number?) {
        chips.add(_paying(number, target.amount, mode));
      }
      final rest = view.left - target.amount;
      if (rest.isPositive) {
        chips.add(
          _Chip.due(
            amount: rest,
            text: l10n.splitTheRest,
            label: l10n.partSemantics(l10n.splitTheRest, rest),
          ),
        );
      }
    }

    return ConstrainedBox(
      constraints: const BoxConstraints(minHeight: PartStrip.height),
      child: Row(
        children: [
          Expanded(
            child: SideFade(
              overhang: _Chip.ringWidth,
              child: SingleChildScrollView(
                controller: _scroll,
                clipBehavior: Clip.none,
                scrollDirection: Axis.horizontal,
                child: Row(
                  children: [
                    for (final (index, chip) in chips.indexed) ...[
                      if (index > 0) const SizedBox(width: 8),
                      chip,
                    ],
                  ],
                ),
              ),
            ),
          ),
          if (widget.trailing case final trailing?) ...[
            const SizedBox(width: 12),
            trailing,
          ],
        ],
      ),
    );
  }

  /// The part being paid; with no [number], the rest as one.
  Widget _paying(int? number, Money amount, SplitMode mode) {
    final l10n = context.l10n;
    final name = number == null
        ? l10n.splitTheRest
        : l10n.partName(mode, number);
    return KeyedSubtree(
      key: _now,
      child: _Chip.now(
        number: number,
        text: number == null ? name : null,
        amount: amount,
        label: l10n.partSemantics(name, amount, now: true),
      ),
    );
  }

  Widget _due(SplitPartView part, SplitMode mode) {
    final l10n = context.l10n;
    final onTap = switch ((mode, widget.onPick, part.partId)) {
      (SplitMode.item, final onPick?, final partId?) => () => onPick(partId),
      _ => null,
    };
    return _Chip.due(
      key: ValueKey(part.number),
      number: part.number,
      amount: part.left,
      label: l10n.partSemantics(
        l10n.partName(mode, part.number),
        part.left,
        pick: onTap != null,
      ),
      onTap: onTap,
    );
  }
}

enum _ChipState { paid, now, due }

/// A part's chip: 44 tall, a circle with its number (a check once paid) and
/// its amount; [text] before the amount instead of a circle ("The rest").
class _Chip extends StatelessWidget {
  const new paid({
    required this.amount,
    required this.label,
    this.onTap,
    this.ring = false,
  }) : state = _ChipState.paid,
       number = null,
       text = null;

  const new now({
    required this.number,
    required this.text,
    required this.amount,
    required this.label,
  }) : state = _ChipState.now,
       ring = false,
       onTap = null;

  const new due({
    required this.amount,
    required this.label,
    super.key,
    this.number,
    this.text,
    this.onTap,
  }) : state = _ChipState.due,
       ring = false;

  final _ChipState state;
  final int? number;
  final String? text;
  final Money amount;

  /// For a screen reader.
  final String label;
  final VoidCallback? onTap;

  /// A green ring round it, [ringWidth] wide: its details are open.
  final bool ring;

  static const ringWidth = 2.0;
  static const _ring = Color(0xFF86EFAC);
  static const _paidEdge = Color(0xFFB5E8D6);
  static const _paidFill = Color(0xFFF2FBF7);
  static const _paidLip = Color(0xFFA9DEC8);
  static const _nowFill = Color(0xFFF8F8FF);

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final (edge, width, fill, ink) = switch (state) {
      _ChipState.paid => (_paidEdge, 1.0, _paidFill, CheckoutColors.ink2),
      _ChipState.now => (c.accent, 1.5, _nowFill, CheckoutColors.ink2),
      _ChipState.due => (CheckoutColors.partEdge, 1.0, c.surface, c.inkSubtle),
    };
    final circle = switch (state) {
      _ChipState.paid => PartCircle(
        size: 24,
        color: c.positive,
        child: Icon(LucideIcons.check, size: 14, color: c.surface),
      ),
      _ChipState.now when number != null => PartCircle(
        size: 24,
        color: c.accent,
        child: Text('$number', style: TextStyle(color: c.surface)),
      ),
      _ChipState.due when number != null => PartCircle(
        size: 24,
        color: CheckoutColors.track,
        child: Text(
          '$number',
          style: const TextStyle(color: CheckoutColors.ink2),
        ),
      ),
      _ChipState.now || _ChipState.due => null,
    };
    final paid = state == _ChipState.paid;
    final inner = BorderRadius.circular(12 - width);
    return Semantics(
      button: onTap != null,
      label: label,
      excludeSemantics: true,
      onTap: onTap,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: PartStrip.height,
          padding: EdgeInsets.all(width),
          decoration: BoxDecoration(
            color: edge,
            borderRadius: BorderRadius.circular(12),
            boxShadow: ring
                ? const [BoxShadow(color: _ring, spreadRadius: ringWidth)]
                : null,
          ),
          // A paid part's bottom edge is drawn inside its border (CSS's
          // inset shadow).
          child: DecoratedBox(
            decoration: BoxDecoration(
              color: paid ? _paidLip : fill,
              borderRadius: inner,
            ),
            child: Stack(
              alignment: Alignment.center,
              children: [
                if (paid)
                  Positioned.fill(
                    bottom: 3,
                    child: DecoratedBox(
                      decoration: BoxDecoration(
                        color: fill,
                        borderRadius: inner,
                      ),
                    ),
                  ),
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 12),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      if (circle != null) ...[circle, const SizedBox(width: 8)],
                      if (text case final text?) ...[
                        Text(text, style: tokens.text.sm.copyWith(color: ink)),
                        const SizedBox(width: 8),
                      ],
                      Text(
                        formatRinggit(amount),
                        style: tokens.text.sm.bold.tabular.copyWith(color: ink),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
