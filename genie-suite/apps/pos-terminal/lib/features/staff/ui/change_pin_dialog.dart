import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pin_pad.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';
import 'package:pos_terminal/features/staff/domain/pin_checker.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/ui/approval_parts.dart';
import 'package:pos_terminal/features/staff/ui/staff_avatar.dart';

/// Change my PIN (g05): the signed-in staff member's current PIN, a new one
/// and the new one again. Online only: the server checks the current PIN
/// and keeps the count of wrong ones.
Future<void> showChangePinDialog(BuildContext context) => showPosDialog<void>(
  context: context,
  dismissible: false,
  builder: (_) => const ChangePinDialog(),
);

enum _Field { current, fresh, confirm }

class ChangePinDialog extends ConsumerStatefulWidget {
  const new({super.key});

  @override
  ConsumerState<ChangePinDialog> createState() => _ChangePinDialogState();
}

class _ChangePinDialogState extends ConsumerState<ChangePinDialog> {
  final Map<_Field, String> _values = {for (final f in _Field.values) f: ''};

  /// The field tapped, else the first short of six digits.
  _Field? _picked;
  bool _saving = false;

  /// The server's answer about a field (a wrong current PIN, a weak new
  /// one), until that field changes.
  final _serverErrors = <_Field, String>{};

  /// A failure that is not about one field (locked, no connection).
  String? _error;

  _Field get _active =>
      _picked ??
      _Field.values.firstWhere(
        (f) => _values[f]!.length < Pin.length,
        orElse: () => _Field.confirm,
      );

  bool _full(_Field f) => _values[f]!.length == Pin.length;

  String? _fieldError(AppLocalizations l10n, _Field field) {
    final server = _serverErrors[field];
    if (server != null) return server;
    switch (field) {
      case _Field.current:
        return null;
      case _Field.fresh:
        if (!_full(_Field.fresh)) return null;
        final weak = Pin.validate(_values[_Field.fresh]!);
        return weak == null ? null : _weakPin(l10n, weak);
      case _Field.confirm:
        if (!_full(_Field.confirm)) return null;
        return _values[_Field.confirm] == _values[_Field.fresh]
            ? null
            : l10n.changePinMismatch;
    }
  }

  static String _weakPin(AppLocalizations l10n, PinError error) =>
      switch (error) {
        PinError.notSixDigits => l10n.pinRuleSixDigits,
        PinError.allSameDigit => l10n.pinRuleSameDigit,
        PinError.sequential => l10n.pinRuleSequential,
      };

  void _edit(_Field field, String value) {
    setState(() {
      _values[field] = value;
      _serverErrors.remove(field);
      _error = null;
      // Once a tapped field is full, the next empty one takes the keys.
      if (_picked == field && value.length == Pin.length) _picked = null;
    });
  }

  Future<void> _save() async {
    final l10n = context.l10n;
    final staff = ref.read(signedInStaffProvider);
    if (staff == null) return;
    final repository = ref.read(staffRepositoryProvider);
    final newPin = _values[_Field.fresh]!;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await repository.changePin(
        staffId: staff.id,
        currentPin: _values[_Field.current]!,
        newPin: newPin,
      );
      _done();
    } on ApiProblem catch (problem) {
      _failed(problem, l10n);
    } on ApiFailure {
      // No answer (or one outside the contract): the PIN may have changed.
      // The contract's way to tell is the new PIN against a fresh hash.
      try {
        final landed = await repository.pinChangeLanded(
          staffId: staff.id,
          newPin: newPin,
          check: ref.read(pinCheckerProvider),
        );
        if (landed) return _done();
        _fail(l10n.changePinNotChanged);
      } on ApiFailure {
        _fail(l10n.changePinNoAnswer);
      }
    }
  }

  void _done() {
    if (!mounted) return;
    ref
        .read(toastsProvider.notifier)
        .show(context.l10n.changePinDone, tone: ToastTone.success);
    Navigator.of(context).pop();
  }

  void _fail(String message) {
    if (!mounted) return;
    setState(() {
      _saving = false;
      _error = message;
    });
  }

  void _failed(ApiProblem problem, AppLocalizations l10n) {
    if (!mounted) return;
    setState(() {
      _saving = false;
      switch (problem.code) {
        case 'pin_incorrect':
          _values[_Field.current] = '';
          _picked = _Field.current;
          _serverErrors[_Field.current] = l10n.changePinWrongCurrent(
            problem.triesLeft ?? 0,
          );
        case 'pin_change_locked':
          final minutes = ((problem.retryAfter?.inSeconds ?? 300) / 60).ceil();
          _error = l10n.changePinLocked(minutes);
        case 'pin_not_six_digits':
          _serverErrors[_Field.fresh] = l10n.pinRuleSixDigits;
        case 'pin_all_same_digit':
          _serverErrors[_Field.fresh] = l10n.pinRuleSameDigit;
        case 'pin_sequential':
          _serverErrors[_Field.fresh] = l10n.pinRuleSequential;
        default:
          _error = l10n.changePinFailed(problem.code);
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final staff = ref.watch(signedInStaffProvider);
    final online = ref.watch(connectionMonitorProvider) is ConnectionOnline;
    if (staff == null) return const SizedBox.shrink();

    final errors = {for (final f in _Field.values) f: _fieldError(l10n, f)};
    final ready =
        _Field.values.every(_full) && errors.values.every((e) => e == null);
    final active = _active;
    final labels = {
      _Field.current: l10n.changePinCurrent,
      _Field.fresh: l10n.changePinNew,
      _Field.confirm: l10n.changePinConfirm,
    };

    final note =
        _error ??
        errors.values.whereType<String>().firstOrNull ??
        (online ? l10n.changePinNote : l10n.changePinOffline);
    final noteIsError = _error != null || errors.values.any((e) => e != null);

    final left = Padding(
      padding: EdgeInsets.all(tokens.space.x6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Semantics(
            header: true,
            child: Text(
              l10n.staffMenuChangePin,
              style: tokens.text.lg.lineHeight(1.2).copyWith(color: c.ink),
            ),
          ),
          SizedBox(height: tokens.space.x1),
          Text(
            '${staff.name}, ${staff.roleLabel(l10n)}',
            style: tokens.text.sm.copyWith(color: c.inkMuted),
          ),
          const SizedBox(height: 25),
          for (final (i, field) in _Field.values.indexed) ...[
            if (i > 0) SizedBox(height: tokens.space.x2),
            _StepRow(
              number: i + 1,
              label: labels[field]!,
              filled: _values[field]!.length,
              active: field == active,
              done: _full(field) && errors[field] == null,
              error: errors[field] != null,
              onTap: _saving ? null : () => setState(() => _picked = field),
            ),
          ],
          const Spacer(),
          SizedBox(height: tokens.space.x4),
          Align(
            alignment: Alignment.centerLeft,
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 320),
              child: Text(
                note,
                style: tokens.text.sm.copyWith(
                  color: noteIsError ? c.dangerInk : c.inkMuted,
                ),
              ),
            ),
          ),
        ],
      ),
    );

    final value = _values[active]!;
    final pane = Container(
      width: 360,
      padding: EdgeInsets.fromLTRB(
        tokens.space.x6,
        tokens.space.x6,
        tokens.space.x6,
        21,
      ),
      decoration: const BoxDecoration(
        color: ApprovalColors.panel,
        border: Border(left: BorderSide(color: ApprovalColors.panelEdge)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const SizedBox(height: 3),
          Text(
            labels[active]!,
            style: tokens.text.xs.copyWith(color: c.inkMuted),
          ),
          const SizedBox(height: 26),
          SizedBox(
            height: 52,
            child: Center(
              child: PinDots(
                filled: value.length,
                error: errors[active] != null,
              ),
            ),
          ),
          SizedBox(height: tokens.space.x4),
          PinKeypad(
            keyHeight: 52,
            enabled: !_saving,
            onDigit: (d) {
              if (value.length < Pin.length) _edit(active, value + d);
            },
            onDelete: () {
              if (value.isNotEmpty) {
                _edit(active, value.substring(0, value.length - 1));
              }
            },
            onClear: () => _edit(active, ''),
          ),
        ],
      ),
    );

    final right = Stack(
      children: [
        pane,
        Positioned(
          top: tokens.space.x4,
          right: tokens.space.x4,
          child: IgnorePointer(
            ignoring: _saving,
            child: DialogCloseButton(
              onPressed: () => Navigator.of(context).pop(),
            ),
          ),
        ),
      ],
    );

    return ApprovalCard(
      width: PosDialogWidth.keypad.width,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Flexible(
            child: SingleChildScrollView(
              child: IntrinsicHeight(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Expanded(child: left),
                    right,
                  ],
                ),
              ),
            ),
          ),
          ApprovalFooter(
            actions: [
              PosButton(
                label: l10n.actionCancel,
                variant: PosButtonVariant.tonal,
                padding: tokens.space.x6,
                onPressed: _saving ? null : () => Navigator.of(context).pop(),
              ),
              ConstrainedBox(
                constraints: const BoxConstraints(minWidth: 248),
                child: PosButton(
                  label: l10n.changePinSave,
                  variant: PosButtonVariant.primary,
                  keycap: true,
                  onPressed: ready && online && !_saving ? _save : null,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

/// One of the three PINs: its step number, label and small dots.
class _StepRow extends StatelessWidget {
  const new({
    required this.number,
    required this.label,
    required this.filled,
    required this.active,
    required this.done,
    required this.error,
    required this.onTap,
  });

  final int number;
  final String label;
  final int filled;
  final bool active;
  final bool done;
  final bool error;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Semantics(
      button: true,
      selected: active,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          constraints: const BoxConstraints(minHeight: 56),
          padding: EdgeInsets.symmetric(horizontal: tokens.space.x4),
          decoration: BoxDecoration(
            color: active ? c.accentSoft : c.surface,
            borderRadius: BorderRadius.circular(tokens.radii.card),
            border: Border.all(
              color: error
                  ? c.dangerInk
                  : active
                  ? c.accent
                  : const Color(0xFFD5DCEB),
              width: 1.5,
            ),
          ),
          child: Row(
            children: [
              StepBadge(number: number, done: done),
              SizedBox(width: tokens.space.x3),
              Expanded(
                child: Text(
                  label,
                  style: tokens.text.sm.bold.copyWith(color: c.ink),
                ),
              ),
              PinDots(filled: filled, size: 10, gap: 6, color: c.ink),
            ],
          ),
        ),
      ),
    );
  }
}
