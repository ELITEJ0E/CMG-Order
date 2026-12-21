import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// The pieces every Cash & Setup section is drawn from (the prototype's
/// `.k-hub-*` and `.k45-*` rules): the page card, its head, the status pill
/// and the actions card. The ledger card is `core/widgets/ledger_card.dart`
/// (an order's detail draws one too).

/// The hub's own colours, between the theme's roles.
abstract final class HubColors {
  /// The page card's 1px edge, `rgba(15,23,42,.12)`.
  static const cardEdge = Color(0x1F0F172A);

  /// The line under a section's head (`#EAEEF5`).
  static const headRule = Color(0xFFEAEEF5);

  /// The actions card's fill (`#F6F8FC`).
  static const actions = Color(0xFFF6F8FC);

  /// The plain pill's and the selected rail row's badge fill (`#EEF1F6`).
  static const plain = Color(0xFFEEF1F6);

  /// The warn pill's fill (`#FEF3C7`).
  static const warn = Color(0xFFFEF3C7);
}

/// A section head's width: 840 (Current drawer), 884 (End of day), 600
/// ("narrow": Drawer history, Devices, Counter & modes).
abstract final class HubWidth {
  static const regular = 840.0;
  static const endOfDay = 884.0;
  static const narrow = 600.0;
}

/// The page card of a section (`.k-hub-main`): white, a 1px edge, radius
/// 18, padding 24 28; its [head] then [children], 18 apart, scrolling.
class HubPage extends StatelessWidget {
  const new({required this.head, super.key, this.children = const []});

  final Widget head;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final radius = BorderRadius.circular(tokens.radii.dialog);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: tokens.colors.surface,
        borderRadius: radius,
        border: Border.all(color: HubColors.cardEdge),
      ),
      child: ClipRRect(
        borderRadius: radius,
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(29, 25, 29, 25),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              head,
              for (final child in children) ...[
                const SizedBox(height: 18),
                child,
              ],
            ],
          ),
        ),
      ),
    );
  }
}

/// A section's head (`.k-hub-head`): the title 28/800 with its status
/// [pill], the [subtitle] under it, the section's [trailing] button at the
/// right; 14 above a 1px line, at most [maxWidth] wide.
class HubHead extends StatelessWidget {
  const new({
    required this.title,
    super.key,
    this.pill,
    this.subtitle,
    this.trailing,
    this.maxWidth = HubWidth.regular,
  });

  final String title;
  final Widget? pill;
  final String? subtitle;
  final Widget? trailing;
  final double maxWidth;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final pill = this.pill;
    final subtitle = this.subtitle;
    final trailing = this.trailing;
    return ConstrainedBox(
      constraints: BoxConstraints(maxWidth: maxWidth),
      child: Container(
        padding: const EdgeInsets.only(bottom: 14),
        decoration: const BoxDecoration(
          border: Border(bottom: BorderSide(color: HubColors.headRule)),
        ),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Row(
                    children: [
                      Flexible(
                        child: Semantics(
                          header: true,
                          child: Text(
                            title,
                            style: tokens.text.lg.heavy
                                .lineHeight(1.2)
                                .copyWith(color: c.ink),
                          ),
                        ),
                      ),
                      if (pill != null) ...[
                        SizedBox(width: tokens.space.x3),
                        pill,
                      ],
                    ],
                  ),
                  if (subtitle != null)
                    Text(
                      subtitle,
                      style: tokens.text.sm.body.copyWith(color: c.inkSubtle),
                    ),
                ],
              ),
            ),
            if (trailing != null) ...[
              SizedBox(width: tokens.space.x3),
              trailing,
            ],
          ],
        ),
      ),
    );
  }
}

/// The colours of a [HubPill].
enum HubPillTone { plain, ok, warn }

/// A section's status pill (`.k45-pill`): 24 tall, padding 0 12, 14/700.
class HubPill extends StatelessWidget {
  const new({required this.label, super.key, this.tone = HubPillTone.plain});

  final String label;
  final HubPillTone tone;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final (fill, ink) = switch (tone) {
      HubPillTone.plain => (HubColors.plain, c.inkMuted),
      HubPillTone.ok => (c.positiveSoft, c.positive),
      HubPillTone.warn => (HubColors.warn, c.attentionInk),
    };
    return Container(
      height: 24,
      padding: EdgeInsets.symmetric(horizontal: tokens.space.x3),
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: fill,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Text(
        label,
        maxLines: 1,
        style: tokens.text.xs.bold.lineHeight(1).copyWith(color: ink),
      ),
    );
  }
}

/// The card of a section's actions (`.k-hub-actions`): `#F6F8FC`, a 1px
/// `#DCE2EE` edge, radius 14, padding 16, its [children] 12 apart.
class HubActionsCard extends StatelessWidget {
  const new({required this.children, super.key});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: HubColors.actions,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: tokens.colors.line),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (i, child) in children.indexed) ...[
            if (i > 0) SizedBox(height: tokens.space.x3),
            child,
          ],
        ],
      ),
    );
  }
}

/// The actions card's divider: 1px `#DCE2EE` with 4 above and below.
class HubActionsDivider extends StatelessWidget {
  const new({super.key});

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 4),
    child: Container(height: 1, color: PosTokens.of(context).colors.line),
  );
}

/// A figure row of End of day's Day summary card and the Day closed card's
/// figure box (`.k-eod-sum-row`): padding 4 0, the [label] 16/600 ink2 and
/// the [value] 16/800 (ink, or [valueColor]) at the right, on one baseline.
class HubSumRow extends StatelessWidget {
  const new({
    required this.label,
    required this.value,
    super.key,
    this.valueColor,
  });

  final String label;
  final String value;
  final Color? valueColor;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.baseline,
        textBaseline: TextBaseline.alphabetic,
        children: [
          Expanded(
            child: Text(
              label,
              style: tokens.text.sm.body.copyWith(color: c.inkMuted),
            ),
          ),
          SizedBox(width: tokens.space.x3),
          Text(
            value,
            maxLines: 1,
            softWrap: false,
            style: tokens.text.sm.heavy.body.copyWith(
              color: valueColor ?? c.ink,
            ),
          ),
        ],
      ),
    );
  }
}

/// A section's page card with one [child] centred in it and no head (the
/// Day closed card, `.k-eod-closed-wrap`): the card of [HubPage], its
/// [child] scrolling when taller.
class HubCentredPage extends StatelessWidget {
  const new({required this.child, super.key});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final radius = BorderRadius.circular(tokens.radii.dialog);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: tokens.colors.surface,
        borderRadius: radius,
        border: Border.all(color: HubColors.cardEdge),
      ),
      child: ClipRRect(
        borderRadius: radius,
        child: LayoutBuilder(
          builder: (context, constraints) => SingleChildScrollView(
            padding: const EdgeInsets.all(1),
            child: ConstrainedBox(
              constraints: BoxConstraints(
                minHeight: constraints.maxHeight - 2,
                minWidth: constraints.maxWidth - 2,
              ),
              child: Center(child: child),
            ),
          ),
        ),
      ),
    );
  }
}
