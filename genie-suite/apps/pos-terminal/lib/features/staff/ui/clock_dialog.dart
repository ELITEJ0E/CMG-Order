import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/time/outlet_clock.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/staff/domain/clock.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:pos_terminal/features/staff/ui/staff_avatar.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';

/// Clock in / out (a05 without its schedule, call 10) for [staff]: whether
/// they are clocked in, since when and where, and the one button that
/// changes it. From the staff menu (the signed-in person) with
/// [onSwitchStaff] (Switch staff locks, as the lock button does); from the
/// lock screen, after the person picked themselves and entered their PIN,
/// with nobody signed in.
Future<void> showClockDialog(
  BuildContext context,
  StaffMember staff, {
  VoidCallback? onSwitchStaff,
}) => showPosDialog<void>(
  context: context,
  builder: (_) => ClockDialog(staff: staff, onSwitchStaff: onSwitchStaff),
);

class ClockDialog extends ConsumerStatefulWidget {
  const new({required this.staff, super.key, this.onSwitchStaff});

  final StaffMember staff;
  final VoidCallback? onSwitchStaff;

  @override
  ConsumerState<ClockDialog> createState() => _ClockDialogState();
}

class _ClockDialogState extends ConsumerState<ClockDialog> {
  bool _busy = false;

  Future<void> _run(
    Future<ClockEntryDocument> Function(ClockActions) action, {
    required bool clockingIn,
  }) async {
    setState(() => _busy = true);
    final l10n = context.l10n;
    final toasts = ref.read(toastsProvider.notifier);
    final entry = await recordClock(ref, action, refused: l10n.clockFailed);
    if (mounted) setState(() => _busy = false);
    if (entry == null || !mounted) return;
    final time = formatOutletClockTime(
      context,
      ref,
      clockingIn ? entry.clockedInAt : entry.clockedOutAt!,
    );
    toasts.show(
      clockingIn ? l10n.clockToastIn(time) : l10n.clockToastOut(time),
      tone: ToastTone.success,
    );
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final staff = widget.staff;
    final onSwitchStaff = widget.onSwitchStaff;
    final entryValue = ref.watch(openClockEntryProvider(staff.id));
    final entry = entryValue.value;
    final known = entryValue.hasValue;
    final device = ref.watch(deviceSessionProvider).value;

    return PosDialog(
      title: l10n.clockTitle,
      subtitle: l10n.clockSubtitle(staff.name, staff.roleLabel(l10n)),
      // `.k40-clk`: 1px `#DCE2EE`, radius 14.
      body: Container(
        constraints: const BoxConstraints(minHeight: 74),
        // The row's padding 8 12 8 16, inside the 1px edge (min 72).
        padding: const EdgeInsets.fromLTRB(16, 8, 12, 8),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(14),
          border: Border.all(color: c.line),
        ),
        child: Row(
          spacing: tokens.space.x4,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  entry == null ? l10n.clockNotClockedIn : l10n.clockClockedIn,
                  style: tokens.text.xs.bold.copyWith(
                    color: c.inkSubtle,
                    height: 1.45,
                    leadingDistribution: TextLeadingDistribution.even,
                  ),
                ),
                Text(
                  entry == null
                      ? '—'
                      : formatOutletClockTime(context, ref, entry.clockedInAt),
                  style: tokens.text.lg.heavy.copyWith(
                    color: c.ink,
                    height: 32 / 28,
                    leadingDistribution: TextLeadingDistribution.even,
                  ),
                ),
              ],
            ),
            Expanded(
              child: Text(
                entry != null && entry.counterId == device?.counterId
                    ? device!.counterName
                    : '',
                style: tokens.text.xs.copyWith(
                  color: c.inkSubtle,
                  height: 1.45,
                  leadingDistribution: TextLeadingDistribution.even,
                ),
              ),
            ),
            if (entry == null)
              PosButton(
                label: l10n.clockIn,
                size: PosButtonSize.sm,
                variant: PosButtonVariant.primary,
                onPressed: _busy || !known
                    ? null
                    : () => _run(
                        (clock) => clock.clockIn(staff),
                        clockingIn: true,
                      ),
              )
            else
              PosButton(
                label: l10n.clockOut,
                size: PosButtonSize.sm,
                variant: PosButtonVariant.danger,
                // R: 94 across for a 66 label, its 1.5px border included.
                padding: 12.5,
                onPressed: _busy
                    ? null
                    : () => _run(
                        (clock) => clock.clockOut(entry),
                        clockingIn: false,
                      ),
              ),
          ],
        ),
      ),
      footerHint: onSwitchStaff == null
          ? null
          // A Row, not an Align: a button fills the width an Align offers.
          : Row(
              children: [
                PosButton(
                  label: l10n.clockSwitchStaff,
                  onPressed: () {
                    Navigator.of(context).pop();
                    onSwitchStaff();
                  },
                ),
              ],
            ),
      actions: [
        PosButton(
          label: l10n.clockDone,
          variant: PosButtonVariant.tonal,
          padding: 16,
          onPressed: () => Navigator.of(context).pop(),
        ),
      ],
    );
  }
}

/// Runs a clock [action] (call 10): the entry it answers, or null after a
/// refusal ([CommandRejected]), which toasts [refused] with its code.
Future<ClockEntryDocument?> recordClock(
  WidgetRef ref,
  Future<ClockEntryDocument> Function(ClockActions) action, {
  required String Function(String code) refused,
}) async {
  final toasts = ref.read(toastsProvider.notifier);
  try {
    return await action(ref.read(clockActionsProvider.notifier));
  } on CommandRejected catch (refusal) {
    toasts.show(refused(refusal.code), tone: ToastTone.failure);
    return null;
  }
}

/// [time] as the outlet's clock reads it ("9:56 am").
String formatOutletClockTime(
  BuildContext context,
  WidgetRef ref,
  DateTime time,
) => formatClockTime(
  outletClock(time, ref.read(deviceSessionProvider).value?.outletTimezone),
  Localizations.localeOf(context),
);
