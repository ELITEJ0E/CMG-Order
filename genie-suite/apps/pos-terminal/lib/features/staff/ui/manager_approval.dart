import 'package:collection/collection.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pin_pad.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/pin_attempts.dart';
import 'package:pos_terminal/features/staff/domain/pin_checker.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:pos_terminal/features/staff/ui/approval_parts.dart';

export 'package:pos_terminal/features/staff/domain/approval.dart';

/// A reason a manager picks for an approval (a void's, a discount's).
typedef ApprovalReason = ReasonChoice;

/// Asks a manager to approve [permission] (g16–g18), and gives their
/// approval, or null when cancelled.
///
/// [what] says what is being approved ("Start training mode on Counter 1").
/// With [reasons], the manager picks one first (the 848 wide card); without,
/// the card is the PIN pad alone (440). The approvers are the staff whose
/// permissions hold [permission]; their PIN is checked against the hash in
/// the local store, so it works offline. [approveLabel] names the commit
/// button after the action ("Approve and open"); "Approve" by default.
Future<Approval?> requestApproval(
  BuildContext context,
  Permission permission, {
  required String what,
  List<ApprovalReason> reasons = const [],
  String? approveLabel,
}) => showPosDialog<Approval>(
  context: context,
  dismissible: false,
  builder: (_) => ManagerApprovalDialog(
    permission: permission,
    what: what,
    reasons: reasons,
    approveLabel: approveLabel,
  ),
);

/// Asks someone on the staff list to pick themselves and enter their PIN
/// (the lock screen's Clock in / out, call 19): the approval card's picker
/// and PIN pad over every active staff member, the PIN checked offline as
/// [requestApproval] checks it. Gives the person, or null when cancelled.
/// Nobody is signed in by it.
Future<StaffMember?> confirmStaff(
  BuildContext context, {
  required String title,
  required String what,
  required String pinLabel,
  required String confirmLabel,
  required String noStaffLabel,
}) async {
  final container = ProviderScope.containerOf(context, listen: false);
  final answer = await showPosDialog<Approval>(
    context: context,
    dismissible: false,
    builder: (_) => ManagerApprovalDialog.anyStaff(
      title: title,
      what: what,
      pinLabel: pinLabel,
      approveLabel: confirmLabel,
      noStaffLabel: noStaffLabel,
    ),
  );
  if (answer == null) return null;
  final staff = container.read(staffListProvider).value ?? const [];
  return staff.firstWhereOrNull((s) => s.id == answer.approverId);
}

/// The approval card (g16–g18): the approvers, those holding [permission],
/// with the PIN pad; or, as [ManagerApprovalDialog.anyStaff], every staff
/// member picking themselves ([confirmStaff]).
class ManagerApprovalDialog extends ConsumerStatefulWidget {
  const new({
    required Permission this.permission,
    required this.what,
    super.key,
    this.reasons = const [],
    this.approveLabel,
  }) : title = null,
       pinLabel = null,
       noStaffLabel = null;

  /// Anyone on the staff list confirms who they are: [title] over [what],
  /// [pinLabel] over the staff and the PIN pad, no reasons.
  const new anyStaff({
    required String this.title,
    required this.what,
    required String this.pinLabel,
    required String this.approveLabel,
    required String this.noStaffLabel,
    super.key,
  }) : permission = null,
       reasons = const [];

  /// The approvers' permission; null for anyone
  /// ([ManagerApprovalDialog.anyStaff]).
  final Permission? permission;
  final String what;
  final List<ApprovalReason> reasons;
  final String? approveLabel;

  /// "Manager approval" unless given.
  final String? title;

  /// "Manager PIN" unless given.
  final String? pinLabel;

  /// The line with nobody to pick; "No one … can approve this." unless
  /// given.
  final String? noStaffLabel;

  @override
  ConsumerState<ManagerApprovalDialog> createState() =>
      _ManagerApprovalDialogState();
}

class _ManagerApprovalDialogState extends ConsumerState<ManagerApprovalDialog> {
  String? _reasonId;
  String? _managerId;
  String _digits = '';
  bool _checking = false;
  bool _wrong = false;

  bool get _solo => widget.reasons.isEmpty;

  PinAttempts get _attempts =>
      ref.read(pinAttemptsProvider(PinPad.approval).notifier);

  List<StaffMember> _managers(List<StaffMember> staff) {
    final permission = widget.permission;
    return permission == null
        ? staff
        : staff.where((s) => s.holds(permission)).toList();
  }

  void _pick(StaffMember manager) {
    if (_checking) return;
    _attempts.pick(manager.id);
    setState(() {
      _managerId = manager.id;
      _digits = '';
      _wrong = false;
    });
  }

  void _digit(String d) {
    if (_digits.length >= Pin.length) return;
    setState(() {
      _digits += d;
      _wrong = false;
    });
  }

  Future<void> _approve(StaffMember manager) async {
    _attempts.pick(manager.id);
    setState(() => _checking = true);
    final right = await ref.read(pinCheckerProvider)(_digits, manager.pinHash);
    if (!mounted) return;
    if (right) {
      _attempts.right();
      Navigator.of(context)
          .pop(Approval(approverId: manager.id, reasonId: _reasonId));
      return;
    }
    _attempts.wrong();
    setState(() {
      _checking = false;
      _digits = '';
      _wrong = true;
    });
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final managers = _managers(ref.watch(staffListProvider).value ?? const []);

    final attempts = ref.watch(pinAttemptsProvider(PinPad.approval));
    // Until someone is picked: whoever was tried last (their count stands),
    // else the first.
    final manager =
        managers.firstWhereOrNull((m) => m.id == _managerId) ??
        managers.firstWhereOrNull((m) => m.id == attempts.staffId) ??
        managers.firstOrNull;
    final locked =
        manager != null && attempts.staffId == manager.id && attempts.locked;

    final reasonDone = _solo || _reasonId != null;
    final canApprove =
        manager != null &&
        reasonDone &&
        _digits.length == Pin.length &&
        !_checking &&
        !locked;

    final message = manager == null
        ? null
        : locked
        ? l10n.approvalLocked
        : _wrong
        ? l10n.pinWrong(attempts.triesLeft)
        : null;

    final head = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Semantics(
          header: true,
          child: Text(
            widget.title ?? l10n.approvalTitle,
            // A 31 px line (not lg's 35) with 2 px more under it: the title
            // and the line below sit 2 px higher, the head as tall as before
            // (`.k62-title`).
            style: tokens.text.lg.copyWith(color: c.ink, height: 31 / 28),
          ),
        ),
        SizedBox(height: tokens.space.x1 + 2),
        Text(widget.what, style: tokens.text.sm.copyWith(color: c.inkMuted)),
        const SizedBox(height: 2),
      ],
    );

    final pinPanel = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        StepHeading(
          number: _solo ? null : 2,
          label: widget.pinLabel ?? l10n.approvalManagerPin,
        ),
        SizedBox(height: tokens.space.x4),
        if (managers.isEmpty)
          Padding(
            padding: EdgeInsets.symmetric(vertical: tokens.space.x6),
            child: Text(
              widget.noStaffLabel ?? l10n.approvalNoManagers,
              textAlign: TextAlign.center,
              style: tokens.text.sm.copyWith(color: c.inkMuted),
            ),
          )
        else ...[
          _ManagerGrid(
            managers: managers,
            selectedId: manager?.id,
            onPick: _pick,
          ),
          SizedBox(height: tokens.space.x5),
          Center(
            child: PinDots(
              filled: _checking ? Pin.length : _digits.length,
              error: _wrong,
            ),
          ),
          PinMessage(text: message, height: 20),
          PinKeypad(
            keyHeight: 52,
            enabled: !_checking && !locked,
            onDigit: _digit,
            onDelete: () => setState(() {
              if (_digits.isNotEmpty) {
                _digits = _digits.substring(0, _digits.length - 1);
              }
            }),
            onClear: () => setState(() => _digits = ''),
          ),
        ],
      ],
    );

    // `.k-btn.lg`: 24 at each end.
    final footer = ApprovalFooter(
      actions: [
        PosButton(
          label: l10n.actionCancel,
          variant: PosButtonVariant.tonal,
          padding: tokens.space.x6,
          onPressed: _checking ? null : () => Navigator.of(context).pop(),
        ),
        PosButton(
          label: widget.approveLabel ?? l10n.approvalApprove,
          variant: PosButtonVariant.primary,
          keycap: true,
          padding: tokens.space.x6,
          onPressed: canApprove ? () => _approve(manager) : null,
        ),
      ],
    );

    // The keypad's last keycap lip is laid out, so it takes 4 of the
    // panel's bottom 24 (`.k62-right`).
    final pinBottom = tokens.space.x6 - (managers.isEmpty ? 0 : 4);
    final Widget body;
    if (_solo) {
      body = Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: EdgeInsets.fromLTRB(
              tokens.space.x6,
              tokens.space.x6,
              tokens.space.x6,
              0,
            ),
            child: head,
          ),
          Padding(
            padding: EdgeInsets.fromLTRB(
              tokens.space.x6,
              tokens.space.x4,
              tokens.space.x6,
              pinBottom,
            ),
            child: pinPanel,
          ),
        ],
      );
    } else {
      body = IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Expanded(
              child: Padding(
                padding: EdgeInsets.all(tokens.space.x6),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    head,
                    SizedBox(height: tokens.space.x6),
                    StepHeading(
                      number: 1,
                      done: _reasonId != null,
                      label: l10n.approvalReason,
                      pill: _reasonId == null
                          ? StepPill(
                              label: l10n.approvalRequired,
                              background: const Color(0xFFFEF3C7),
                              foreground: const Color(0xFF92400E),
                            )
                          : StepPill(
                              label: l10n.approvalSelected,
                              background: c.positiveSoft,
                              foreground: c.positive,
                            ),
                    ),
                    SizedBox(height: tokens.space.x4),
                    ReasonList(
                      reasons: widget.reasons,
                      selectedId: _reasonId,
                      onPick: (id) => setState(() => _reasonId = id),
                    ),
                  ],
                ),
              ),
            ),
            Container(
              width: 360,
              padding: EdgeInsets.fromLTRB(
                tokens.space.x6,
                tokens.space.x6,
                tokens.space.x6,
                pinBottom,
              ),
              decoration: const BoxDecoration(
                color: ApprovalColors.panel,
                border: Border(
                  left: BorderSide(color: ApprovalColors.panelEdge),
                ),
              ),
              child: pinPanel,
            ),
          ],
        ),
      );
    }

    return ApprovalCard(
      width: _solo
          ? PosDialogWidth.narrow.width
          : PosDialogWidth.approval.width,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Flexible(child: SingleChildScrollView(child: body)),
          footer,
        ],
      ),
    );
  }
}

class _ManagerGrid extends StatelessWidget {
  const new({
    required this.managers,
    required this.selectedId,
    required this.onPick,
  });

  final List<StaffMember> managers;
  final String? selectedId;
  final ValueChanged<StaffMember> onPick;

  @override
  Widget build(BuildContext context) {
    // Rows of two (one when there is one manager), laid out without a
    // LayoutBuilder: the two-column card sizes itself by IntrinsicHeight.
    const gap = 8.0;
    final columns = managers.length == 1 ? 1 : 2;
    final rows = managers.slices(columns).toList();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (i, row) in rows.indexed) ...[
          if (i > 0) const SizedBox(height: gap),
          Row(
            children: [
              for (var j = 0; j < columns; j++) ...[
                if (j > 0) const SizedBox(width: gap),
                Expanded(
                  child: j < row.length
                      ? StaffChoice(
                          staff: row[j],
                          selected: row[j].id == selectedId,
                          onTap: () => onPick(row[j]),
                        )
                      : const SizedBox.shrink(),
                ),
              ],
            ],
          ),
        ],
      ],
    );
  }
}
