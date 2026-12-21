import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/settings/device_settings_store.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/widgets/ledger_card.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_choice.dart';
import 'package:pos_terminal/core/widgets/pos_switch.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/cash_setup/ui/hub_parts.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/shell/ui/training_flows.dart';
import 'package:pos_terminal/features/sync/data/practice_store.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';

/// Counter & modes (g04 = g14, call 18): one card of this counter's modes
/// and settings. Training mode's switch starts it with a manager's approval
/// and ends it (T16b), the whole row its target; under it, while training
/// is off and practice orders are kept, a row clears them. Offline mode
/// test is drawn off and disabled, "Not available yet" beside it; Menu sync
/// says when the menu was last checked, with Sync now; Counter assignment
/// names the paired counter; Language; and T1's Layout (ours, after
/// Language).
class CounterModesSection extends ConsumerWidget {
  const new({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final tokens = PosTokens.of(context);
    final settings = ref.watch(deviceSettingsControllerProvider);
    final controller = ref.read(deviceSettingsControllerProvider.notifier);
    final syncedAt = ref.watch(catalogProvider).value?.syncedAt;
    final syncing = ref.watch(syncEngineProvider.select((s) => s.running));
    final counter = ref.watch(deviceSessionProvider).value?.counterName;
    final training = ref.watch(trainingModeProvider);
    final practice = ref.watch(practiceCountProvider).value ?? 0;
    void toggle() => unawaited(
      training ? endTraining(context, ref) : startTraining(context, ref),
    );

    return HubPage(
      head: HubHead(
        title: l10n.settingsCounterModes,
        subtitle: counter,
        maxWidth: HubWidth.narrow,
      ),
      children: [
        ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: HubWidth.narrow),
          child: LedgerCard(
            rowMinHeight: 56,
            striped: false,
            rows: [
              _ModeRow(
                title: l10n.settingsTrainingMode,
                line: l10n.settingsTrainingNote,
                onTap: toggle,
                trailing: PosSwitch(
                  value: training,
                  onChanged: (_) => toggle(),
                  label: l10n.settingsTrainingMode,
                ),
              ),
              if (!training && practice > 0)
                _ModeRow(
                  title: l10n.trainingPractice,
                  line: l10n.trainingPracticeCount(practice),
                  trailing: PosButton(
                    label: l10n.trainingClear,
                    size: PosButtonSize.sm,
                    padding: 12,
                    onPressed: () => unawaited(clearPractice(context, ref)),
                  ),
                ),
              _ModeRow(
                title: l10n.settingsOfflineTest,
                trailing: _Unavailable(
                  child: PosSwitch(
                    value: false,
                    onChanged: null,
                    label: l10n.settingsOfflineTest,
                  ),
                ),
              ),
              _ModeRow(
                title: l10n.settingsMenuSync,
                line: syncedAt == null
                    ? l10n.settingsMenuNotSynced
                    : l10n.settingsMenuSynced(
                        formatClockTime(
                          syncedAt,
                          Localizations.localeOf(context),
                        ),
                      ),
                trailing: PosButton(
                  label: l10n.settingsSyncNow,
                  size: PosButtonSize.sm,
                  // 14 to the label with the 2 px border, as the prototype.
                  padding: 12,
                  onPressed: syncing ? null : () => _syncNow(context, ref),
                ),
              ),
              _ModeRow(
                title: l10n.settingsCounterAssignment,
                trailing: Text(
                  counter ?? '',
                  style: tokens.text.md.body.copyWith(
                    color: tokens.colors.inkMuted,
                  ),
                ),
              ),
              _ModeRow(
                title: l10n.settingsLanguage,
                trailing: PosChoice<AppLanguage>(
                  options: [
                    for (final language in AppLanguage.values)
                      PosChoiceOption(language, language.label),
                  ],
                  selected: settings.language,
                  onSelected: controller.setLanguage,
                ),
              ),
              _ModeRow(
                title: l10n.settingsLayout,
                trailing: PosChoice<NavLayout>(
                  options: [
                    PosChoiceOption(
                      NavLayout.topBar,
                      l10n.settingsLayoutTopBar,
                    ),
                    PosChoiceOption(
                      NavLayout.sideRail,
                      l10n.settingsLayoutSideRail,
                    ),
                  ],
                  selected: settings.layout,
                  onSelected: controller.setLayout,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// A switch that waits for its slice (Offline mode test), off and disabled,
/// with "Not available yet" muted before it: beside the switch rather than
/// under the title, so the rows keep R's lines.
class _Unavailable extends StatelessWidget {
  const new({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Row(
      mainAxisSize: MainAxisSize.min,
      spacing: tokens.space.x3,
      children: [
        Text(
          context.l10n.settingsNotAvailable,
          style: tokens.text.xs.body.copyWith(color: tokens.colors.inkSubtle),
        ),
        child,
      ],
    );
  }
}

/// A row of Counter & modes (`.k45-set`, min 56 with its line, from the
/// card): padding 8 16; the [title] 18/700 on 22 with its [line] 14 muted
/// on 16 under it; the [trailing] control at the right.
class _ModeRow extends StatelessWidget {
  const new({
    required this.title,
    required this.trailing,
    this.line,
    this.onTap,
  });

  final String title;
  final String? line;
  final Widget trailing;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final line = this.line;
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    title,
                    style: tokens.text.md.bold
                        .lineHeight(22 / 18)
                        .copyWith(color: c.ink),
                  ),
                  if (line != null)
                    Text(
                      line,
                      style: tokens.text.xs
                          .lineHeight(16 / 14)
                          .copyWith(color: c.inkSubtle),
                    ),
                ],
              ),
            ),
            SizedBox(width: tokens.space.x4),
            trailing,
          ],
        ),
      ),
    );
  }
}

/// Sends what waits, reads the feed, then checks the menu (If-None-Match):
/// a toast says whether it changed. Needs the connection.
Future<void> _syncNow(BuildContext context, WidgetRef ref) async {
  final l10n = context.l10n;
  final toasts = ref.read(toastsProvider.notifier);
  if (ref.read(connectionMonitorProvider) is ConnectionOffline) {
    toasts.show(l10n.syncNeedsConnection, tone: ToastTone.failure);
    return;
  }
  final catalogs = ref.read(catalogRepositoryProvider);
  final before = (await catalogs.stored())?.version;
  // The pull fetches a changed menu itself; the refresh after it checks
  // the menu even when the feed did not say it changed.
  await ref.read(syncEngineProvider.notifier).syncNow();
  try {
    await catalogs.refresh();
    final stored = await catalogs.stored();
    final catalog = stored == null ? null : Catalog.tryFromRow(stored);
    toasts.show(
      catalog != null && catalog.version != before
          ? l10n.menuUpdated(catalog.items.length)
          : l10n.menuUpToDate,
      tone: ToastTone.success,
    );
  } on ApiFailure {
    toasts.show(l10n.syncFailed, tone: ToastTone.failure);
  }
}
