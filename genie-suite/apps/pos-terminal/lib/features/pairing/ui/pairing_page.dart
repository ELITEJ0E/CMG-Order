import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/features/lock/ui/brand_panel.dart';
import 'package:pos_terminal/features/lock/ui/lock_page.dart';
import 'package:pos_terminal/features/pairing/data/device_repository.dart';
import 'package:pos_terminal/features/pairing/domain/pairing_code.dart';

/// Pairing (no prototype screen: ours, built from the lock screen's look):
/// the first screen of a tablet not paired, and after the Back Office
/// revokes it. Staff type the 8-character code the Back Office shows; the
/// tablet becomes that outlet's counter.
class PairingPage extends ConsumerStatefulWidget {
  const new({super.key});

  @override
  ConsumerState<PairingPage> createState() => _PairingPageState();
}

class _PairingPageState extends ConsumerState<PairingPage> {
  final _code = TextEditingController();
  final _focus = FocusNode();
  bool _busy = false;
  String? _error;
  PairedDevice? _paired;

  @override
  void initState() {
    super.initState();
    _code.addListener(() {
      if (_error != null) setState(() => _error = null);
    });
  }

  @override
  void dispose() {
    _code.dispose();
    _focus.dispose();
    super.dispose();
  }

  PairingCode? get _parsed => PairingCode.tryParse(_code.text);

  Future<void> _pair() async {
    final code = _parsed;
    if (code == null || _busy) return;
    final l10n = context.l10n;
    final repository = ref.read(deviceRepositoryProvider);
    final unsent = await repository.unsentCount();
    if (!mounted) return;
    if (unsent.commands > 0 && !await _confirmUnsent(unsent.orders)) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final device = await repository.pair(code);
      if (!mounted) return;
      setState(() {
        _busy = false;
        _paired = device;
      });
    } on ApiFailure catch (failure) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _error = pairingError(l10n, failure);
      });
    }
  }

  /// Orders kept from a revoked pairing go with a pairing at the same outlet
  /// and are lost at another: asks before the code is used.
  Future<bool> _confirmUnsent(int orders) async {
    final confirmed = await showPosDialog<bool>(
      context: context,
      builder: (context) {
        final l10n = context.l10n;
        return PosDialog(
          title: l10n.pairingUnsentTitle,
          width: PosDialogWidth.narrow,
          body: Text(l10n.pairingUnsentBody(orders)),
          actions: [
            PosButton(
              label: l10n.actionCancel,
              onPressed: () => Navigator.of(context).pop(false),
            ),
            PosButton(
              label: l10n.pairingUnsentContinue,
              variant: PosButtonVariant.primary,
              onPressed: () => Navigator.of(context).pop(true),
            ),
          ],
        );
      },
    );
    return confirmed ?? false;
  }

  @override
  Widget build(BuildContext context) {
    final paired = _paired;
    return LockLayout(
      brand: const _PairingBrand(),
      card: Column(
        children: [
          const LockCardBar(),
          Expanded(
            child: Center(
              child: SingleChildScrollView(
                child: paired != null
                    ? _Paired(
                        device: paired,
                        onContinue: () => context.go(Routes.lock),
                      )
                    : _CodeForm(
                        controller: _code,
                        focus: _focus,
                        busy: _busy,
                        error: _error,
                        onPair: _pair,
                      ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// What a failed pairing tells staff, by the problem's code.
String pairingError(
  AppLocalizations l10n,
  ApiFailure failure,
) => switch (failure) {
  ApiProblem(code: 'pairing_code_invalid') => l10n.pairingErrorInvalid,
  ApiProblem(code: 'counter_has_device') => l10n.pairingErrorCounterHasDevice,
  ApiProblem(code: 'pos_not_entitled') => l10n.pairingErrorNotEntitled,
  ApiProblem(status: 429) => l10n.pairingErrorTooMany,
  ApiProblem(code: 'validation_failed') => l10n.pairingErrorInvalid,
  ApiProblem(:final code) => l10n.pairingErrorOther(code),
  ApiUnreachable() => l10n.pairingErrorOffline,
  ApiBadResponse(:final status) => l10n.pairingErrorOther('${status ?? '-'}'),
};

class _PairingBrand extends StatelessWidget {
  const new();

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    const dim = Color(0xFF94A3B8);
    final steps = [l10n.pairingStep1, l10n.pairingStep2, l10n.pairingStep3];
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          l10n.appTitle,
          style: tokens.text.md.heavy.copyWith(color: const Color(0xFFFFFFFF)),
        ),
        const Spacer(),
        Text(
          l10n.pairingBrandTitle,
          style: tokens.text.lg.heavy.copyWith(color: const Color(0xFFFFFFFF)),
        ),
        SizedBox(height: tokens.space.x6),
        for (final (i, step) in steps.indexed) ...[
          if (i > 0) SizedBox(height: tokens.space.x4),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 28,
                height: 28,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: const Color(0x0FFFFFFF),
                  border: Border.all(color: const Color(0x1AFFFFFF)),
                ),
                child: Text(
                  '${i + 1}',
                  style: tokens.text.xs.bold.copyWith(
                    color: const Color(0xFFFFFFFF),
                    height: 1,
                  ),
                ),
              ),
              SizedBox(width: tokens.space.x3),
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text(
                    step,
                    style: tokens.text.sm.copyWith(
                      color: const Color(0xFFCBD5E1),
                    ),
                  ),
                ),
              ),
            ],
          ),
        ],
        const Spacer(),
        Text(
          l10n.pairingBrandFoot,
          style: tokens.text.xs.bold.copyWith(color: dim),
        ),
      ],
    );
  }
}

class _CodeForm extends StatelessWidget {
  const new({
    required this.controller,
    required this.focus,
    required this.busy,
    required this.error,
    required this.onPair,
  });

  final TextEditingController controller;
  final FocusNode focus;
  final bool busy;
  final String? error;
  final VoidCallback onPair;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    return SizedBox(
      width: 440,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Center(
            child: Container(
              width: 76,
              height: 76,
              alignment: Alignment.center,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: c.accentSoft,
              ),
              child: Icon(
                LucideIcons.tabletSmartphone,
                size: 38,
                color: c.accent,
              ),
            ),
          ),
          SizedBox(height: tokens.space.x3),
          Semantics(
            header: true,
            child: Text(
              l10n.pairingTitle,
              textAlign: TextAlign.center,
              style: tokens.text.lg.copyWith(color: c.ink),
            ),
          ),
          SizedBox(height: tokens.space.x2),
          Text(
            l10n.pairingBody,
            textAlign: TextAlign.center,
            style: tokens.text.sm.copyWith(color: c.inkMuted),
          ),
          SizedBox(height: tokens.space.x6),
          ValueListenableBuilder(
            valueListenable: controller,
            builder: (context, value, _) {
              final valid = PairingCode.tryParse(value.text) != null;
              OutlineInputBorder border(Color color) => OutlineInputBorder(
                borderRadius: BorderRadius.circular(tokens.radii.card),
                borderSide: BorderSide(color: color, width: 1.5),
              );
              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  // TextField draws on a Material; the lock layout has none.
                  Material(
                    type: MaterialType.transparency,
                    child: TextField(
                      controller: controller,
                      focusNode: focus,
                      autofocus: true,
                      enabled: !busy,
                      textAlign: TextAlign.center,
                      textCapitalization: TextCapitalization.characters,
                      autocorrect: false,
                      enableSuggestions: false,
                      keyboardType: TextInputType.visiblePassword,
                      textInputAction: TextInputAction.go,
                      onSubmitted: (_) => onPair(),
                      inputFormatters: [_PairingCodeFormatter()],
                      style: tokens.text.lg.heavy.tabular.copyWith(
                        color: c.ink,
                        letterSpacing: 6,
                      ),
                      decoration: InputDecoration(
                        hintText: l10n.pairingHint,
                        hintStyle: tokens.text.lg.copyWith(
                          color: c.lineStrong,
                          letterSpacing: 6,
                        ),
                        contentPadding: const EdgeInsets.symmetric(
                          vertical: 14,
                        ),
                        enabledBorder: border(
                          error != null ? c.dangerInk : c.lineStrong,
                        ),
                        disabledBorder: border(c.line),
                        focusedBorder: border(
                          error != null ? c.dangerInk : c.accent,
                        ),
                      ),
                    ),
                  ),
                  SizedBox(height: tokens.space.x2),
                  SizedBox(
                    height: 48,
                    child: Text(
                      error ?? '',
                      textAlign: TextAlign.center,
                      style: tokens.text.xs.bold.copyWith(color: c.dangerInk),
                    ),
                  ),
                  PosButton(
                    label: busy ? l10n.pairingBusy : l10n.pairingPair,
                    variant: PosButtonVariant.primary,
                    size: PosButtonSize.lg,
                    keycap: true,
                    expand: true,
                    onPressed: valid && !busy ? onPair : null,
                  ),
                ],
              );
            },
          ),
        ],
      ),
    );
  }
}

/// Keeps the field to a code's characters: upper case, from the alphabet,
/// at most 8 (a pasted "abcd-2345" becomes "ABCD2345").
class _PairingCodeFormatter extends TextInputFormatter {
  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    final text = newValue.text
        .toUpperCase()
        .split('')
        .where(PairingCode.alphabet.contains)
        .take(PairingCode.length)
        .join();
    return TextEditingValue(
      text: text,
      selection: TextSelection.collapsed(offset: text.length),
    );
  }
}

class _Paired extends StatelessWidget {
  const new({required this.device, required this.onContinue});

  final PairedDevice device;
  final VoidCallback onContinue;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    return SizedBox(
      width: 440,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Center(
            child: Container(
              width: 76,
              height: 76,
              alignment: Alignment.center,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                color: c.positiveSoft,
              ),
              child: Icon(LucideIcons.check, size: 38, color: c.positive),
            ),
          ),
          SizedBox(height: tokens.space.x3),
          Semantics(
            header: true,
            child: Text(
              l10n.pairingDoneTitle,
              textAlign: TextAlign.center,
              style: tokens.text.lg.copyWith(color: c.ink),
            ),
          ),
          SizedBox(height: tokens.space.x2),
          Text(
            l10n.pairingDoneBody(device.counterName, device.outletName),
            textAlign: TextAlign.center,
            style: tokens.text.sm.copyWith(color: c.inkMuted),
          ),
          SizedBox(height: tokens.space.x6),
          PosButton(
            label: l10n.pairingContinue,
            variant: PosButtonVariant.primary,
            size: PosButtonSize.lg,
            keycap: true,
            expand: true,
            onPressed: onContinue,
          ),
        ],
      ),
    );
  }
}
