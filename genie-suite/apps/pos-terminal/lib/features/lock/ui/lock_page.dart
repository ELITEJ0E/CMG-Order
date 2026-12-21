import 'package:collection/collection.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/settings/device_settings_store.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/widgets/pin_pad.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/cash_setup/ui/summary_report_dialog.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/lock/ui/brand_panel.dart';
import 'package:pos_terminal/features/orders/domain/kitchen_queue.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';
import 'package:pos_terminal/features/staff/domain/pin_attempts.dart';
import 'package:pos_terminal/features/staff/domain/pin_checker.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:pos_terminal/features/staff/ui/approval_parts.dart';
import 'package:pos_terminal/features/staff/ui/clock_dialog.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/staff/ui/staff_avatar.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';

/// The lock screen (a01–a07): the outlet's panel on the left; on the right,
/// the person picked and a PIN pad, or the staff list to pick from, or the
/// business day still open from before.
///
/// Signing in is checked on the device, against the PIN hashes in the local
/// store, so it works offline. The router leaves this page once someone is
/// signed in.
class LockPage extends ConsumerStatefulWidget {
  const new({super.key});

  @override
  ConsumerState<LockPage> createState() => _LockPageState();
}

class _LockPageState extends ConsumerState<LockPage> {
  String? _pickedId;
  bool _picking = false;
  String _digits = '';
  bool _checking = false;
  bool _wrong = false;

  PinAttempts get _attempts =>
      ref.read(pinAttemptsProvider(PinPad.signIn).notifier);

  /// Who the pad is for: the person picked, else whoever was trying (so a
  /// locked pad stays locked), else who signed in last, else the first.
  StaffMember? _current(List<StaffMember> staff) {
    StaffMember? byId(String? id) =>
        id == null ? null : staff.firstWhereOrNull((s) => s.id == id);
    return byId(_pickedId) ??
        byId(ref.read(pinAttemptsProvider(PinPad.signIn)).staffId) ??
        byId(ref.read(lastSignedInStaffProvider)) ??
        staff.firstOrNull;
  }

  void _pick(StaffMember staff) {
    setState(() {
      _pickedId = staff.id;
      _picking = false;
      _digits = '';
      _wrong = false;
    });
  }

  Future<void> _digit(String digit, StaffMember staff) async {
    if (_digits.length >= Pin.length) return;
    setState(() {
      _digits += digit;
      _wrong = false;
    });
    if (_digits.length < Pin.length) return;

    _attempts.pick(staff.id);
    setState(() => _checking = true);
    final right = await ref.read(pinCheckerProvider)(_digits, staff.pinHash);
    if (!mounted) return;
    if (right) {
      _attempts.right();
      ref.read(signedInStaffProvider.notifier).signIn(staff);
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
    final day = ref.watch(businessDayProvider);
    final staff = ref.watch(staffListProvider).value ?? const [];

    final Widget stage;
    if (day is PreviousDayOpen) {
      stage = _PreviousDayOpen(date: day.date);
    } else if (staff.isEmpty) {
      stage = const _NoStaff();
    } else if (_picking) {
      stage = _StaffPicker(
        staff: staff,
        selectedId: _current(staff)?.id,
        onPick: _pick,
        onCancel: () => setState(() => _picking = false),
      );
    } else {
      final current = _current(staff)!;
      final attempts = ref.watch(pinAttemptsProvider(PinPad.signIn));
      final locked = attempts.staffId == current.id && attempts.locked;
      stage = _PinEntry(
        staff: current,
        filled: _checking ? Pin.length : _digits.length,
        wrong: _wrong,
        locked: locked,
        triesLeft: attempts.triesLeft,
        busy: _checking,
        onSwitch: () => setState(() => _picking = true),
        onDigit: (d) => _digit(d, current),
        onDelete: () => setState(() {
          if (_digits.isNotEmpty) {
            _digits = _digits.substring(0, _digits.length - 1);
          }
        }),
        onClear: () => setState(() => _digits = ''),
      );
    }

    return LockLayout(
      brand: _LockBrand(day: day),
      card: Column(
        children: [
          const LockCardBar(),
          Expanded(
            child: Center(child: SingleChildScrollView(child: stage)),
          ),
          _LockFooter(day: day),
        ],
      ),
    );
  }
}

/// The left panel (a01): the day's state and the counter; the outlet; the
/// date and clock; the outlet's figures. The prototype's merchant logo tile
/// before the outlet's name waits for the API to send a logo.
class _LockBrand extends ConsumerWidget {
  const new({required this.day});

  final BusinessDayState day;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final locale = Localizations.localeOf(context);
    final device = ref.watch(deviceSessionProvider).value;
    final now =
        ref.watch(wallClockProvider).value ?? ref.watch(clockProvider)();
    const dim = Color(0xFF94A3B8);

    final pill = switch (day) {
      BusinessDayOpen() => DayPill(
        label: l10n.lockDayOpen,
        background: const Color(0x290FB07A),
        foreground: const Color(0xFF6EE7B7),
        dot: const Color(0xFF10B981),
      ),
      PreviousDayOpen(:final date) => DayPill(
        label: l10n.lockDayStillOpen(formatWeekday(date, locale)),
        background: const Color(0x29FBBF24),
        foreground: const Color(0xFFFDE68A),
        dot: const Color(0xFFFBBF24),
      ),
      BusinessDayClosed() => DayPill(
        label: l10n.lockDayClosed,
        background: const Color(0x2E94A3B8),
        foreground: const Color(0xFFCBD5E1),
        dot: dim,
      ),
    };

    // The prototype's four groups, spread over the height (`.k-lk-left`,
    // `justify-content: space-between`): the day and the outlet, the date and
    // clock, the figures, and the device warnings. The last keeps its 48px
    // slot while there are none, so the others sit where the prototype has
    // them whatever the warnings.
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                pill,
                const Spacer(),
                if (device != null)
                  Text(
                    device.counterName,
                    style: tokens.text.xs.copyWith(color: dim),
                  ),
              ],
            ),
            SizedBox(height: tokens.space.x3),
            // The logo tile's row: 48 tall.
            SizedBox(
              height: 48,
              child: Align(
                alignment: Alignment.centerLeft,
                child: Text(
                  device?.outletName ?? '',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: tokens.text.xs.copyWith(color: dim),
                ),
              ),
            ),
          ],
        ),
        Transform.translate(
          offset: const Offset(0, 2),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              // `.k40-l2`: the date's 20px line, then 8 to the clock.
              Text(
                formatLongDate(now, locale),
                style: tokens.text.xs.copyWith(
                  color: dim,
                  height: 20 / 14,
                  leadingDistribution: TextLeadingDistribution.even,
                ),
              ),
              SizedBox(height: tokens.space.x2 + 1),
              Text(
                formatClockTime(now, locale),
                style: tokens.text.xl.tabular.copyWith(
                  color: const Color(0xFFFFFFFF),
                  fontWeight: FontWeight.w900,
                  height: 1,
                  letterSpacing: -0.8,
                  // As CSS sets a line: the line's room split evenly above and
                  // below the glyphs.
                  leadingDistribution: TextLeadingDistribution.even,
                ),
              ),
              if (day case BusinessDayClosed(:final next)) ...[
                SizedBox(height: tokens.space.x2),
                Text(
                  l10n.lockNextDay(formatShortDay(next, locale)),
                  style: tokens.text.xs.bold.copyWith(color: dim),
                ),
              ],
            ],
          ),
        ),
        _Kpis(quiet: day is! BusinessDayOpen),
        const SizedBox(height: _deviceWarningsHeight),
      ],
    );
  }
}

/// The device warnings' slot at the panel's foot (`.k40-strip`, 48 tall),
/// kept empty until device checks come.
const double _deviceWarningsHeight = 48;

/// The outlet's figures, 2 × 2. Occupied tables counts the tables seated or
/// billed of every table (none while no catalogue is stored); Staff on shift
/// the people clocked in now (distinct, at any counter); In kitchen queue the
/// Queue's New and Preparing cards (none while no catalogue is stored).
/// Pending online is a placeholder until online orders come (T15c).
class _Kpis extends ConsumerWidget {
  const new({required this.quiet});

  /// A day not open quiets the figures.
  final bool quiet;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final onShift = ref
        .watch(openClockEntriesProvider)
        .value
        ?.map((entry) => entry.staffId)
        .toSet()
        .length;
    final floor = ref.watch(floorViewProvider);
    final tables = floor == null
        ? null
        : l10n.tablesOccupiedOfTotal(floor.occupied, floor.tables.length);
    final kitchen = ref.watch(
      kitchenQueueProvider.select((queue) => queue?.inKitchen),
    );
    final labels = [
      l10n.lockKpiTables,
      l10n.lockKpiOnline,
      l10n.lockKpiKitchen,
      l10n.lockKpiStaff,
    ];
    Widget card(String label, [String? value]) => Expanded(
      child: _Kpi(label: label, value: value ?? l10n.lockKpiNone, quiet: quiet),
    );
    return Column(
      children: [
        Row(
          children: [
            card(labels[0], tables),
            const SizedBox(width: 12),
            card(labels[1]),
          ],
        ),
        const SizedBox(height: 12),
        Row(
          children: [
            card(labels[2], kitchen?.toString()),
            const SizedBox(width: 12),
            card(labels[3], onShift?.toString()),
          ],
        ),
      ],
    );
  }
}

class _Kpi extends StatelessWidget {
  const new({required this.label, required this.value, required this.quiet});

  final String label;
  final String value;
  final bool quiet;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: const Color(0x0FFFFFFF),
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: const Color(0x1AFFFFFF)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            value,
            style: tokens.text.lg.heavy.copyWith(
              color: quiet ? const Color(0xFF94A3B8) : const Color(0xFFFFFFFF),
            ),
          ),
          const SizedBox(height: 2),
          Text(
            label,
            style: tokens.text.xs.copyWith(color: const Color(0xFFA5B4CF)),
          ),
        ],
      ),
    );
  }
}

/// The card's top row: the connection on the left, the language on the
/// right.
class LockCardBar extends ConsumerWidget {
  const new({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final status = ref.watch(connectionMonitorProvider);
    final (label, color, dot) = switch (status) {
      ConnectionOnline() => (l10n.statusOnline, c.positive, c.positiveFill),
      ConnectionOffline() => (l10n.statusOffline, c.dangerInk, c.dangerInk),
      ConnectionChecking() => (l10n.statusConnecting, c.inkSubtle, c.inkSubtle),
    };
    final language = ref.watch(
      deviceSettingsControllerProvider.select((s) => s.language),
    );

    return Row(
      children: [
        Container(
          width: 8,
          height: 8,
          decoration: BoxDecoration(color: dot, shape: BoxShape.circle),
        ),
        SizedBox(width: tokens.space.x2),
        Text(label, style: tokens.text.xs.bold.copyWith(color: color)),
        const Spacer(),
        Container(
          padding: const EdgeInsets.all(4),
          decoration: BoxDecoration(
            color: c.surfaceTonal,
            borderRadius: BorderRadius.circular(12),
          ),
          child: Row(
            spacing: tokens.space.x1,
            children: [
              for (final option in AppLanguage.values)
                Semantics(
                  button: true,
                  selected: option == language,
                  child: GestureDetector(
                    behavior: HitTestBehavior.opaque,
                    onTap: () => ref
                        .read(deviceSettingsControllerProvider.notifier)
                        .setLanguage(option),
                    child: Container(
                      height: 40,
                      constraints: const BoxConstraints(minWidth: 48),
                      padding: const EdgeInsets.symmetric(horizontal: 12),
                      alignment: Alignment.center,
                      decoration: option == language
                          ? BoxDecoration(
                              color: c.surface,
                              borderRadius: BorderRadius.circular(9),
                              boxShadow: tokens.shadows.card,
                            )
                          : null,
                      child: Text(
                        option.label,
                        style: tokens.text.xs.bold.copyWith(
                          color: option == language ? c.ink : c.inkMuted,
                        ),
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

/// The person picked, their PIN's dots, a message and the pad (a01, a04).
class _PinEntry extends StatelessWidget {
  const new({
    required this.staff,
    required this.filled,
    required this.wrong,
    required this.locked,
    required this.triesLeft,
    required this.busy,
    required this.onSwitch,
    required this.onDigit,
    required this.onDelete,
    required this.onClear,
  });

  final StaffMember staff;
  final int filled;
  final bool wrong;
  final bool locked;
  final int triesLeft;
  final bool busy;
  final VoidCallback onSwitch;
  final ValueChanged<String> onDigit;
  final VoidCallback onDelete;
  final VoidCallback onClear;
  static const _padHeight =
      4 * 56 + 3 * KeypadGrid.gap + PosButton.keycapTravel;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final message = locked
        ? l10n.pinLocked
        : wrong
        ? l10n.pinWrong(triesLeft)
        : null;

    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        const SizedBox(height: PosButton.keycapTravel),
        Semantics(
          button: true,
          label: l10n.lockSwitchLabel(staff.name),
          child: GestureDetector(
            behavior: HitTestBehavior.opaque,
            onTap: busy ? null : onSwitch,
            child: Container(
              height: 48,
              padding: const EdgeInsets.only(left: 6, right: 14),
              decoration: BoxDecoration(
                color: c.surface,
                borderRadius: BorderRadius.circular(999),
                border: Border.all(color: const Color(0xFFD5DDEA), width: 1.5),
              ),
              child: ExcludeSemantics(
                // `.k40-who`: 12 between each part, a 16px chevron.
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: tokens.space.x3,
                  children: [
                    StaffAvatar(staff: staff, ring: 2),
                    Text(
                      staff.shortName,
                      style: tokens.text.sm.bold.copyWith(color: c.ink),
                    ),
                    Text(
                      l10n.lockSwitch,
                      style: tokens.text.xs.copyWith(color: c.inkSubtle),
                    ),
                    Icon(LucideIcons.chevronDown, size: 16, color: c.inkSubtle),
                  ],
                ),
              ),
            ),
          ),
        ),
        SizedBox(height: tokens.space.x3),
        PinDots(filled: filled, error: wrong || locked),
        SizedBox(height: tokens.space.x3),
        PinMessage(text: message),
        SizedBox(height: tokens.space.x2),
        SizedBox(
          height: _padHeight,
          child: PinKeypad(
            keyWidth: 104,
            enabled: !busy && !locked,
            onDigit: onDigit,
            onDelete: onDelete,
            onClear: onClear,
          ),
        ),
      ],
    );
  }
}

/// Picking who signs in (a03): the outlet's staff, 320 wide.
class _StaffPicker extends StatelessWidget {
  const new({
    required this.staff,
    required this.selectedId,
    required this.onPick,
    required this.onCancel,
  });

  final List<StaffMember> staff;
  final String? selectedId;
  final ValueChanged<StaffMember> onPick;
  final VoidCallback onCancel;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    return SizedBox(
      width: 320,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final member in staff) ...[
            Semantics(
              button: true,
              selected: member.id == selectedId,
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: () => onPick(member),
                child: Container(
                  height: 48,
                  padding: const EdgeInsets.only(left: 8, right: 16),
                  decoration: BoxDecoration(
                    color: c.surface,
                    borderRadius: BorderRadius.circular(999),
                    border: Border.all(
                      color: member.id == selectedId ? c.accent : c.lineStrong,
                      width: 1.5,
                    ),
                    boxShadow: member.id == selectedId
                        ? tokens.shadows.selected
                        : null,
                  ),
                  child: Row(
                    children: [
                      StaffAvatar(staff: member, ring: 2),
                      SizedBox(width: tokens.space.x3),
                      Text(
                        member.shortName,
                        style: tokens.text.sm.bold.copyWith(color: c.ink),
                      ),
                      const Spacer(),
                      Text(
                        member.roleLabel(l10n),
                        style: tokens.text.xs.copyWith(color: c.inkSubtle),
                      ),
                    ],
                  ),
                ),
              ),
            ),
            SizedBox(height: tokens.space.x2),
          ],
          SizedBox(height: tokens.space.x1),
          Center(
            child: PosButton(
              label: l10n.actionCancel,
              size: PosButtonSize.sm,
              colors: PosButtonColors(
                background: const Color(0x00000000),
                foreground: c.inkMuted,
                pressed: c.surfaceTonal,
              ),
              onPressed: onCancel,
            ),
          ),
        ],
      ),
    );
  }
}

/// No staff in the local store yet: the list comes with the first refresh.
class _NoStaff extends StatelessWidget {
  const new();

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return SizedBox(
      width: 400,
      child: Text(
        context.l10n.lockNoStaff,
        textAlign: TextAlign.center,
        style: tokens.text.sm.copyWith(color: tokens.colors.inkMuted),
      ),
    );
  }
}

/// An earlier business day still open (a02): a manager closes it before
/// anyone signs in. The approving manager is signed in, at End of day for
/// that day (call 19).
class _PreviousDayOpen extends ConsumerWidget {
  const new({required this.date});

  final DateTime date;

  Future<void> _close(BuildContext context, WidgetRef ref) async {
    final l10n = context.l10n;
    final approval = await requestApproval(
      context,
      Permission.closeBusinessDay,
      what: l10n.closeDayWhat(
        formatShortDay(date, Localizations.localeOf(context)),
      ),
      approveLabel: l10n.approveEndOfDay,
    );
    if (approval == null || !context.mounted) return;
    final staff = ref.read(staffListProvider).value ?? const [];
    final manager = staff.firstWhereOrNull((s) => s.id == approval.approverId);
    if (manager == null) return;
    ref.read(signedInStaffProvider.notifier).signIn(manager);
    // End of day closes the day before (g08), then shows it closed (g10).
    context.go(CashSetupSection.endOfDay.path);
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final locale = Localizations.localeOf(context);
    final weekday = formatWeekday(date, locale);
    return SizedBox(
      width: 440,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 76,
            height: 76,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: c.attentionSoft,
            ),
            child: Icon(LucideIcons.clock, size: 38, color: c.attention),
          ),
          SizedBox(height: tokens.space.x3),
          Text(
            l10n.lockPreviousDayTitle(weekday),
            textAlign: TextAlign.center,
            style: tokens.text.lg.copyWith(color: c.ink),
          ),
          SizedBox(height: tokens.space.x2),
          Text(
            l10n.lockPreviousDayBody(formatShortDay(date, locale)),
            textAlign: TextAlign.center,
            style: tokens.text.sm.copyWith(color: c.inkMuted),
          ),
          SizedBox(height: tokens.space.x6),
          PosButton(
            label: l10n.lockPreviousDayClose(weekday),
            icon: LucideIcons.lock,
            variant: PosButtonVariant.primary,
            size: PosButtonSize.lg,
            keycap: true,
            expand: true,
            onPressed: () => _close(context, ref),
          ),
        ],
      ),
    );
  }
}

/// The card's footer (call 19): Clock in / out (who picks themselves and
/// enters their PIN, then the clock dialog, nobody signed in), the summary
/// report, and End of day (a manager's approval signs them in to End of
/// day). End of day hides while no day is open, or an earlier one is.
class _LockFooter extends ConsumerWidget {
  const new({required this.day});

  final BusinessDayState day;

  Future<void> _clock(BuildContext context) async {
    final l10n = context.l10n;
    final staff = await confirmStaff(
      context,
      title: l10n.clockTitle,
      what: l10n.clockWho,
      pinLabel: l10n.clockYourPin,
      confirmLabel: l10n.clockContinue,
      noStaffLabel: l10n.clockNoStaff,
    );
    if (staff == null || !context.mounted) return;
    await showClockDialog(context, staff);
  }

  Future<void> _endOfDay(BuildContext context, WidgetRef ref) async {
    final approval = await requestApproval(
      context,
      Permission.closeBusinessDay,
      what: context.l10n.lockEndOfDayWhat,
      approveLabel: context.l10n.approveEndOfDay,
    );
    if (approval == null || !context.mounted) return;
    final staff = ref.read(staffListProvider).value ?? const [];
    final manager = staff.firstWhereOrNull((s) => s.id == approval.approverId);
    if (manager == null) return;
    ref.read(signedInStaffProvider.notifier).signIn(manager);
    context.go(CashSetupSection.endOfDay.path);
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final flat = PosButtonColors(
      background: const Color(0x00000000),
      foreground: c.inkMuted,
      pressed: c.surfaceTonal,
    );
    Widget button(String label, IconData icon, VoidCallback onPressed) =>
        PosButton(
          label: label,
          icon: icon,
          size: PosButtonSize.sm,
          // `.k-lk-fbtn`: 16 at each end, 8 between the buttons.
          padding: tokens.space.x4,
          colors: flat,
          onPressed: onPressed,
        );
    return Row(
      spacing: tokens.space.x2,
      children: [
        button(l10n.staffMenuClock, LucideIcons.clock, () => _clock(context)),
        button(
          l10n.lockSummaryReport,
          LucideIcons.fileText,
          () => showSummaryReport(context),
        ),
        const Spacer(),
        if (day is BusinessDayOpen)
          button(
            l10n.lockEndOfDay,
            LucideIcons.moon,
            () => _endOfDay(context, ref),
          ),
      ],
    );
  }
}
