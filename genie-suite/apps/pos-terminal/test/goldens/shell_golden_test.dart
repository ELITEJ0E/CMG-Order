// The shell's states drawn at the prototype's 1280×800, to compare with its
// screens: top bar `j06`, side rail `j01`, banners `h01`–`h03`.
//
// Remake after an intended change: fvm flutter test --update-goldens test/goldens
@Tags(['golden'])
library;

import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/tables/ui/tables_page.dart';

import '../helpers/goldens.dart';
import '../helpers/pump_app.dart';
import '../helpers/training.dart';

final _offlineSince = DateTime(2026, 12, 10, 14, 28);

void main() {
  golden('top bar', (tester) async {
    await pumpPosApp(tester);
    await matchesApp('shell_top_bar');
  });

  golden('side rail', (tester) async {
    await pumpPosApp(tester, layout: NavLayout.sideRail);
    await matchesApp('shell_side_rail');
  });

  golden('offline banner', (tester) async {
    await pumpPosApp(
      tester,
      connection: ConnectionOffline(since: _offlineSince),
      pendingSync: 3,
    );
    await matchesApp('banner_offline');
  });

  golden('training banner', (tester) async {
    final container = await pumpPosApp(tester);
    await startTraining(tester, container);
    await matchesApp('banner_training');
  });

  golden('training and offline banner', (tester) async {
    final container = await pumpPosApp(
      tester,
      connection: ConnectionOffline(since: _offlineSince),
      pendingSync: 3,
    );
    await startTraining(tester, container);
    await matchesApp('banner_training_offline');
  });

  golden('side rail with banner', (tester) async {
    await pumpPosApp(
      tester,
      layout: NavLayout.sideRail,
      connection: ConnectionOffline(since: _offlineSince),
      pendingSync: 3,
    );
    await matchesApp('shell_side_rail_offline');
  });

  golden('toast with undo', (tester) async {
    final container = await pumpPosApp(tester);
    final context = tester.element(find.byType(TablesPage));
    container
        .read(toastsProvider.notifier)
        .show(
          'Table 12 cleared',
          tone: ToastTone.success,
          action: ToastAction.undo(context, () {}),
        );
    await tester.pumpAndSettle();
    await matchesApp('toast');
    container.read(toastsProvider.notifier).dismiss();
  });

  golden('dialog', (tester) async {
    await pumpPosApp(tester);
    final context = tester.element(find.byType(TablesPage));
    unawaited(
      showPosDialog<void>(
        context: context,
        builder: (context) => PosDialog(
          title: 'Void this item?',
          subtitle: 'Nasi lemak ayam, table 12',
          body: const Text(
            'It is struck off the ticket, and the kitchen '
            'gets a void slip.',
          ),
          actions: [
            PosButton(label: 'Keep', onPressed: () {}),
            PosButton(
              label: 'Void item',
              variant: PosButtonVariant.danger,
              onPressed: () {},
            ),
          ],
        ),
      ),
    );
    await tester.pumpAndSettle();
    await matchesApp('dialog');
  });
}
