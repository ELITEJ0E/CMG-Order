import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/features/shell/domain/training_notice.dart';
import 'package:pos_terminal/features/shell/ui/training_flows.dart';

/// Says that the mode changed without anyone here asking (calls 5, 6 and
/// 14): a dialog that needs OK, since a toast is too easy to miss when the
/// next order is real money.
Future<void> showTrainingNotice(BuildContext context, TrainingNotice notice) =>
    showPosDialog<void>(
      context: context,
      dismissible: false,
      builder: (context) {
        final l10n = context.l10n;
        final resumed = notice == TrainingNotice.resumed;
        return PosDialog(
          width: PosDialogWidth.narrow,
          title: resumed ? l10n.trainingResumedTitle : l10n.trainingEndedTitle,
          subtitle: resumed ? l10n.trainingResumedBody : l10n.trainingEndedBody,
          actions: [
            PosButton(
              label: l10n.trainingOk,
              variant: PosButtonVariant.primary,
              padding: 26,
              onPressed: () => Navigator.of(context).pop(),
            ),
          ],
        );
      },
    );

/// Shows the training notice, in `AppShell`: one that came while the lock
/// screen was up waits for the sign-in. `ended` and `resumed` first close
/// every dialog and go home; `leftOn` comes with the sign-in, and only says
/// so.
class TrainingNoticeHost extends ConsumerStatefulWidget {
  const new({required this.child, super.key});

  final Widget child;

  @override
  ConsumerState<TrainingNoticeHost> createState() => _TrainingNoticeHostState();
}

class _TrainingNoticeHostState extends ConsumerState<TrainingNoticeHost> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) _take(ref.read(trainingNoticesProvider));
    });
  }

  void _take(TrainingNotice? notice) {
    if (notice == null) return;
    ref.read(trainingNoticesProvider.notifier).dismiss();
    unawaited(_tell(notice));
  }

  Future<void> _tell(TrainingNotice notice) async {
    if (notice != TrainingNotice.leftOn) {
      await leaveForHome(context);
      await WidgetsBinding.instance.endOfFrame;
    }
    if (!mounted) return;
    await showTrainingNotice(context, notice);
  }

  @override
  Widget build(BuildContext context) {
    ref.listen(trainingNoticesProvider, (_, next) => _take(next));
    return widget.child;
  }
}
