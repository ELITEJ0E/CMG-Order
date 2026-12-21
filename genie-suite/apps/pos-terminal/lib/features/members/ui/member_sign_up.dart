import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';
import 'package:pos_rules/pos_rules.dart' show ReceiptRequested;
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_text_field.dart';
import 'package:pos_terminal/core/widgets/pos_tick.dart';
import 'package:pos_terminal/features/members/domain/member_finder.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';
import 'package:pos_terminal/features/members/domain/my_phone.dart';
import 'package:pos_terminal/features/members/ui/find_member_dialog.dart';

/// What the customer gives beside their number, as typed: kept while the
/// dialog goes between the keypad and the step, in memory only.
class MemberForm {
  final firstName = TextEditingController();
  final email = TextEditingController();

  /// An answer per channel (ADR-023); each starts ticked.
  bool sms = true;
  bool whatsapp = true;
  bool emailConsent = true;

  /// An empty address is none; another must read as one.
  bool get emailValid =>
      _text(email) == null || ReceiptRequested.isEmail(_text(email)!);

  MemberDetails details(String digits) => MemberDetails(
    phone: MyPhone.e164(digits),
    firstName: _text(firstName),
    email: _text(email),
    sms: sms,
    emailConsent: emailConsent,
    whatsapp: whatsapp,
  );

  static String? _text(TextEditingController field) {
    final text = field.text.trim();
    return text.isEmpty ? null : text;
  }

  void clear() {
    firstName.clear();
    email.clear();
    sms = whatsapp = emailConsent = true;
  }

  void dispose() {
    firstName.dispose();
    email.dispose();
  }
}

/// The second step of Find member: a number with no member signed up, or one
/// saved for the CDP to resolve. A name and an email, both optional; the
/// privacy notice under the number, and consent to each channel.
class MemberSignUp extends StatefulWidget {
  const new({
    required this.form,
    required this.finder,
    required this.onEmailChanged,
    required this.onBack,
    required this.onSubmit,
    super.key,
  });

  final MemberForm form;
  final MemberFinderState finder;
  final VoidCallback onEmailChanged;
  final VoidCallback onBack;
  final ValueChanged<MemberDetails> onSubmit;

  @override
  State<MemberSignUp> createState() => _MemberSignUpState();
}

class _MemberSignUpState extends State<MemberSignUp>
    with WidgetsBindingObserver {
  final _emailFocus = FocusNode();
  bool _keyboardUp = false;

  @override
  void initState() {
    super.initState();
    // The address is judged once the cashier leaves it.
    _emailFocus.addListener(_redraw);
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _keyboardUp = View.of(context).viewInsets.bottom > 0;
  }

  /// Closing the keyboard (Android's back) leaves the address too: the field
  /// would keep the focus, and the held button say nothing.
  @override
  void didChangeMetrics() {
    final up = View.of(context).viewInsets.bottom > 0;
    if (_keyboardUp && !up) _emailFocus.unfocus();
    _keyboardUp = up;
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _emailFocus.dispose();
    super.dispose();
  }

  void _redraw() {
    if (mounted) setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final MemberSignUp(:form, :finder) = widget;
    final busy = finder.busy;
    final saving = finder.step == MemberStep.save;
    final valid = form.emailValid;
    final emailError = finder.emailRefused || (!valid && !_emailFocus.hasFocus);

    // What is wrong with a field stands beside its label: under the field,
    // the footer would cover it while the keyboard is up.
    Widget label(String text, {String? error}) => Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ExcludeSemantics(
            child: Text(
              text,
              style: tokens.text.xs.bold.body.copyWith(color: c.ink),
            ),
          ),
          if (error != null) ...[
            const SizedBox(width: 12),
            Expanded(
              child: Semantics(
                liveRegion: true,
                child: Text(
                  error,
                  textAlign: TextAlign.end,
                  style: tokens.text.xs.bold.body.copyWith(color: c.danger),
                ),
              ),
            ),
          ],
        ],
      ),
    );

    return FindMemberLayout(
      title: saving ? l10n.memberSaveNumber : l10n.memberNew,
      subtitle: saving ? l10n.memberSaveSubtitle : l10n.memberNewSubtitle,
      left: IgnorePointer(
        ignoring: busy,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            label(l10n.memberFirstName),
            PosTextField(
              controller: form.firstName,
              large: true,
              personal: true,
              maxLength: 100,
              keyboardType: TextInputType.name,
              textInputAction: TextInputAction.next,
              semanticLabel: l10n.memberFirstName,
            ),
            const SizedBox(height: 16),
            label(
              l10n.memberEmail,
              error: emailError ? l10n.memberEmailRefused : null,
            ),
            PosTextField(
              controller: form.email,
              focusNode: _emailFocus,
              large: true,
              personal: true,
              maxLength: 254,
              keyboardType: TextInputType.emailAddress,
              textInputAction: TextInputAction.done,
              semanticLabel: l10n.memberEmail,
              onChanged: (_) {
                widget.onEmailChanged();
                _redraw();
              },
            ),
            if (_notice(l10n) case final notice?)
              Padding(padding: const EdgeInsets.only(top: 16), child: notice),
          ],
        ),
      ),
      right: [
        MemberNumberBox(
          digits: finder.digits,
          onTap: busy ? null : widget.onBack,
        ),
        const SizedBox(height: 16),
        Text(
          l10n.memberNotice,
          style: tokens.text.xs.body.copyWith(
            color: c.inkSubtle,
            fontWeight: FontWeight.w600,
          ),
        ),
        const SizedBox(height: 8),
        IgnorePointer(
          ignoring: busy,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              _Consent(
                label: l10n.memberSms,
                ticked: form.sms,
                onTap: () => setState(() => form.sms = !form.sms),
              ),
              _Consent(
                label: l10n.memberWhatsapp,
                ticked: form.whatsapp,
                onTap: () => setState(() => form.whatsapp = !form.whatsapp),
              ),
              _Consent(
                label: l10n.memberEmail,
                ticked: form.emailConsent,
                onTap: () =>
                    setState(() => form.emailConsent = !form.emailConsent),
              ),
            ],
          ),
        ),
      ],
      secondary: (l10n.memberBack, busy ? null : widget.onBack),
      mainLabel: finder.saves ? l10n.memberSaveToOrder : l10n.memberCreate,
      onMain: busy || !valid || finder.emailRefused
          ? null
          : () => widget.onSubmit(form.details(finder.digits)),
    );
  }

  /// Why the sign-up did not go through. The save step says it in its
  /// subtitle.
  Widget? _notice(AppLocalizations l10n) {
    if (widget.finder.step == MemberStep.save) return null;
    return switch (widget.finder.status) {
      MemberStatus.unavailable => MemberNotice(
        l10n.memberUnavailable,
        l10n.memberUnavailableHint,
      ),
      MemberStatus.tooMany => MemberNotice.error(l10n.memberTooMany),
      _ => null,
    };
  }
}

/// Consent to one channel: a 48-tall row, its tick box and its name.
class _Consent extends StatelessWidget {
  const new({required this.label, required this.ticked, required this.onTap});

  final String label;
  final bool ticked;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Semantics(
      checked: ticked,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: SizedBox(
          height: 48,
          child: Row(
            children: [
              PosTick(ticked: ticked),
              const SizedBox(width: 12),
              Expanded(
                child: Text(
                  label,
                  style: tokens.text.sm.bold.copyWith(color: tokens.colors.ink),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
