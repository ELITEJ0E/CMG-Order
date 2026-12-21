import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/network/update_required.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/mode_banner_shown.dart';
import 'package:pos_terminal/features/shell/domain/pending_sync.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/shell/ui/training_flows.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';

/// The mode banner (`h01`–`h03`): one 48px line under the top bar, for
/// training (amber) or offline (navy). Training and offline share the one
/// line, in training's colours. A blocked outbox (the server refused this
/// tablet's commands, so sending stopped) takes the offline line's place:
/// sales left unsent must not go unseen. A build the server says is out of
/// date comes next, ahead of offline: selling goes on, the line asks for an
/// update. Nothing is drawn while none is on.
class ModeBanner extends ConsumerWidget {
  const new({super.key, this.rounded = false, this.margin = EdgeInsets.zero});

  /// In the side rail layout the banner is a rounded card above the page.
  final bool rounded;

  /// Space around the banner, taken only while it shows.
  final EdgeInsets margin;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (!ref.watch(modeBannerShownProvider)) {
      return const SizedBox.shrink();
    }
    final training = ref.watch(trainingModeProvider);
    final connection = ref.watch(connectionMonitorProvider);
    final blocked = ref.watch(syncEngineProvider.select((s) => s.blocked));
    final updateRequired = ref.watch(appUpdateRequiredProvider) != null;
    final offlineSince = connection is ConnectionOffline
        ? connection.since
        : null;
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final pending = ref.watch(pendingSyncCountProvider);
    final since = offlineSince == null
        ? null
        : formatClockTime(
            offlineSince.toLocal(),
            Localizations.localeOf(context),
          );

    final text = switch ((training, since)) {
      (true, final String since) => l10n.bannerTrainingOffline(pending, since),
      (true, null) => l10n.bannerTraining,
      (false, _) when blocked => l10n.bannerSyncBlocked,
      (false, _) when updateRequired => l10n.bannerUpdateRequired,
      (false, final String since) => l10n.bannerOffline(pending, since),
      (false, null) => '',
    };
    final (background, foreground, edge) = training
        ? (c.attentionSoft, c.attentionInk, c.attentionLine)
        : (c.navy, c.surface, const Color(0x14FFFFFF));

    return Semantics(
      container: true,
      liveRegion: true,
      child: Container(
        height: tokens.sizes.banner,
        margin: margin,
        padding: EdgeInsets.only(
          left: tokens.space.x4,
          right: training ? tokens.space.x1 : tokens.space.x4,
        ),
        decoration: BoxDecoration(
          color: background,
          borderRadius: rounded
              ? BorderRadius.circular(tokens.radii.card)
              : null,
          border: rounded ? null : Border(bottom: BorderSide(color: edge)),
        ),
        child: Row(
          children: [
            Icon(
              training
                  ? LucideIcons.graduationCap
                  : blocked
                  ? LucideIcons.cloudAlert
                  : updateRequired
                  ? LucideIcons.download
                  : LucideIcons.wifiOff,
              size: tokens.sizes.icon,
              color: foreground,
            ),
            SizedBox(width: tokens.space.x2),
            Expanded(
              child: Text(
                text,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: tokens.text.sm.bold.copyWith(color: foreground),
              ),
            ),
            if (training) ...[
              SizedBox(width: tokens.space.x2),
              PosButton(
                label: l10n.bannerEndTraining,
                size: PosButtonSize.sm,
                onPressed: () => endTraining(context, ref),
                colors: PosButtonColors(
                  background: c.surface,
                  foreground: c.ink,
                  pressed: c.attentionSoft,
                  border: c.attentionLine,
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
