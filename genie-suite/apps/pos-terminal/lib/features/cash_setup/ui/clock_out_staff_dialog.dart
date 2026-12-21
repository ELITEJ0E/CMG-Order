import 'package:collection/collection.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/ledger_card.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:pos_terminal/features/staff/ui/clock_dialog.dart';
import 'package:pos_terminal/features/staff/ui/staff_avatar.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';

/// Clock out staff (g09), over End of day: everyone still clocked in, from
/// the outlet's open clock entries (so it works offline), each with Clock
/// out. Answers once it closes.
Future<void> showClockOutStaff(BuildContext context) => showPosDialog<void>(
  context: context,
  builder: (_) => const ClockOutStaffDialog(),
);

class ClockOutStaffDialog extends ConsumerStatefulWidget {
  const new({super.key});

  @override
  ConsumerState<ClockOutStaffDialog> createState() =>
      _ClockOutStaffDialogState();
}

class _ClockOutStaffDialogState extends ConsumerState<ClockOutStaffDialog> {
  /// Every entry shown since the dialog opened, earliest in first: one
  /// clocked out stays, its button replaced in place, so nothing moves.
  final _shown = <ClockEntryDocument>[];

  /// The entries clocked out here, by ID: the answer's clocked-out time.
  final _out = <String, ClockEntryDocument>{};

  final _busy = <String>{};

  void _merge(List<ClockEntryDocument> open) {
    for (final entry in open) {
      final at = _shown.indexWhere((shown) => shown.id == entry.id);
      if (at < 0) {
        _shown.add(entry);
      } else {
        _shown[at] = entry;
      }
    }
  }

  Future<void> _clockOut(ClockEntryDocument entry) async {
    setState(() => _busy.add(entry.id));
    final out = await recordClock(
      ref,
      (clock) => clock.clockOut(entry),
      refused: context.l10n.clockFailed,
    );
    if (!mounted) return;
    setState(() {
      _busy.remove(entry.id);
      if (out != null) _out[entry.id] = out;
    });
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final open = ref.watch(openClockEntriesProvider).value;
    if (open != null) _merge(open);
    final openIds = {
      for (final entry in open ?? const <ClockEntryDocument>[]) entry.id,
    };
    final staff = ref.watch(staffListProvider).value ?? const [];
    final signedInId = ref.watch(signedInStaffProvider)?.id;

    return PosDialog(
      title: l10n.clockOutStaffTitle,
      body: LedgerCard(
        striped: false,
        rowMinHeight: 56,
        rows: [
          if (_shown.isEmpty && open != null)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
              child: Text(
                l10n.clockEveryoneOut,
                style: tokens.text.sm.body.copyWith(
                  color: tokens.colors.inkSubtle,
                ),
              ),
            ),
          for (final entry in _shown)
            _ClockOutRow(
              entry: entry,
              staff: staff.firstWhereOrNull((s) => s.id == entry.staffId),
              you: entry.staffId == signedInId,
              out: _out[entry.id],
              gone: !openIds.contains(entry.id) && open != null,
              busy: _busy.contains(entry.id),
              onClockOut: () => _clockOut(entry),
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

/// A row of Clock out staff: the avatar 36 (navy, a 2px white ring), the
/// name 16/700 over "You" or the role 14/600 muted, "In since 9:56 am", and
/// a 128 slot at the right holding Clock out (40 tonal), or "Out at 2:31
/// pm" once out.
class _ClockOutRow extends ConsumerWidget {
  const new({
    required this.entry,
    required this.staff,
    required this.you,
    required this.out,
    required this.gone,
    required this.busy,
    required this.onClockOut,
  });

  final ClockEntryDocument entry;

  /// Null for someone this tablet's staff list no longer has.
  final StaffMember? staff;
  final bool you;

  /// The entry as clocked out here.
  final ClockEntryDocument? out;

  /// Clocked out elsewhere (another device, synced in).
  final bool gone;
  final bool busy;
  final VoidCallback onClockOut;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final staff = this.staff;
    final clockedOutAt = out?.clockedOutAt;
    final muted = tokens.text.xs.body.copyWith(color: c.inkSubtle);

    final Widget slot;
    if (clockedOutAt != null) {
      slot = Text(
        l10n.clockOutAt(formatOutletClockTime(context, ref, clockedOutAt)),
        style: tokens.text.xs.bold.body.copyWith(color: c.inkSubtle),
      );
    } else if (gone) {
      slot = Text(
        l10n.clockOutGone,
        style: tokens.text.xs.bold.body.copyWith(color: c.inkSubtle),
      );
    } else {
      slot = PosButton(
        label: l10n.clockOut,
        size: PosButtonSize.sm,
        variant: PosButtonVariant.tonal,
        onPressed: busy ? null : onClockOut,
      );
    }

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
      child: Row(
        spacing: tokens.space.x3,
        children: [
          // 36 with a 2px white ring, as the lock's (32 of navy in R).
          if (staff != null)
            StaffAvatar(staff: staff, ring: 2)
          else
            const SizedBox(width: 36, height: 36),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              spacing: tokens.space.x1,
              children: [
                Text(
                  staff?.shortName ?? '',
                  style: tokens.text.sm.bold.body.copyWith(color: c.ink),
                ),
                Text(
                  you ? l10n.clockOutStaffYou : (staff?.roleLabel(l10n) ?? ''),
                  style: muted,
                ),
              ],
            ),
          ),
          Text(
            l10n.clockInSince(
              formatOutletClockTime(context, ref, entry.clockedInAt),
            ),
            style: muted,
          ),
          // A Row, not an Align: a button fills the width an Align offers.
          SizedBox(
            width: 128,
            child: Row(
              mainAxisAlignment: MainAxisAlignment.end,
              children: [slot],
            ),
          ),
        ],
      ),
    );
  }
}
