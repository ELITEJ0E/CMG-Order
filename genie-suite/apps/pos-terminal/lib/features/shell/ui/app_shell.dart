import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/settings/device_settings_store.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/shell/domain/shell_tab.dart';
import 'package:pos_terminal/features/shell/ui/mode_banner.dart';
import 'package:pos_terminal/features/shell/ui/side_rail.dart';
import 'package:pos_terminal/features/shell/ui/top_bar.dart';
import 'package:pos_terminal/features/shell/ui/training_ended_dialog.dart';
import 'package:pos_terminal/features/tax_invoice/ui/tax_invoice_news_host.dart';

/// The frame around every page: the navigation (the top bar, or the side
/// rail, as Counter & modes sets it), the mode banner, and the page. It
/// shows the training notices (`TrainingNoticeHost`).
///
/// A screen that hides the navigation (checkout, split bill) is drawn with
/// [showNav] false; the banner stays. A page with sections of its own (Cash
/// & Setup) gives its [subRail], which the side rail layout docks beside
/// the side rail in one dark container (`.k-dual-rail.k88-dual`); with the
/// top bar the page draws it itself.
class AppShell extends ConsumerWidget {
  const new({
    required this.current,
    required this.onSelect,
    required this.onLock,
    required this.child,
    super.key,
    this.showNav = true,
    this.subRail,
  });

  final ShellTab current;
  final ValueChanged<ShellTab> onSelect;
  final VoidCallback onLock;
  final bool showNav;

  /// The page's own sub-rail, for the side rail layout's dual rail.
  final Widget? subRail;
  final Widget child;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final layout = ref.watch(
      deviceSettingsControllerProvider.select((s) => s.layout),
    );

    final Widget frame;
    if (layout == NavLayout.sideRail) {
      final gap = tokens.space.x4;
      frame = Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (showNav)
            Padding(
              padding: EdgeInsets.fromLTRB(gap, gap, 0, gap),
              child: switch (subRail) {
                final subRail? => _DualRail(
                  rail: SideRail(
                    current: current,
                    onSelect: onSelect,
                    onLock: onLock,
                    docked: true,
                  ),
                  subRail: subRail,
                ),
                null => SideRail(
                  current: current,
                  onSelect: onSelect,
                  onLock: onLock,
                ),
              },
            ),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ModeBanner(
                  rounded: true,
                  margin: EdgeInsets.fromLTRB(gap, gap, gap, 0),
                ),
                Expanded(child: child),
              ],
            ),
          ),
        ],
      );
    } else {
      frame = Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (showNav)
            TopBar(current: current, onSelect: onSelect, onLock: onLock),
          const ModeBanner(),
          Expanded(child: child),
        ],
      );
    }

    return TrainingNoticeHost(
      child: TaxInvoiceNewsHost(
        child: ColoredBox(
          color: tokens.colors.background,
          child: SafeArea(child: frame),
        ),
      ),
    );
  }
}

/// The side rail and a page's sub-rail in one dark container
/// (`.k-dual-rail.k88-dual`): `#0E1322`, radius 16, the side rail at its
/// left and the sub-rail 8 in from its top, right and bottom, 8 after the
/// side rail.
class _DualRail extends StatelessWidget {
  const new({required this.rail, required this.subRail});

  final Widget rail;
  final Widget subRail;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: tokens.colors.navyDeep,
        borderRadius: BorderRadius.circular(tokens.radii.rail),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          rail,
          SizedBox(width: tokens.space.x2),
          Padding(
            padding: EdgeInsets.fromLTRB(
              0,
              tokens.space.x2,
              tokens.space.x2,
              tokens.space.x2,
            ),
            child: subRail,
          ),
        ],
      ),
    );
  }
}
