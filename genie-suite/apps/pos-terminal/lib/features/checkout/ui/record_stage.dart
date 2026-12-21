import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_segmented.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/core/widgets/scroll_fade.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_controller.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/domain/tender_options.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// The stage of the tabs that record a payment taken elsewhere (C6): Card,
/// DuitNow QR and E-wallet show an instruction and the slip's fields; the
/// Offline tab (e12, e17, e18) shows the card / e-wallet switch, the reason
/// and the slip, its fields optional. Keyed by the tab (and the offline
/// kind), so each slip's fields start from what that slip holds.
class RecordStage extends ConsumerStatefulWidget {
  const new({
    required this.orderId,
    required this.catalog,
    required this.state,
    super.key,
    this.part,
  });

  final String orderId;
  final Catalog catalog;
  final CheckoutState state;

  /// The part of a split bill being paid ("Guest 1"): named over the form,
  /// so a slip is not recorded against the wrong guest.
  final String? part;

  @override
  ConsumerState<RecordStage> createState() => _RecordStageState();
}

class _RecordStageState extends ConsumerState<RecordStage> {
  late final TextEditingController _approval;
  late final TextEditingController _trace;
  late final TextEditingController _reference;

  @override
  void initState() {
    super.initState();
    final slip = widget.state.slip;
    _approval = TextEditingController(text: slip.approvalCode);
    _trace = TextEditingController(text: slip.traceNumber);
    _reference = TextEditingController(text: slip.reference);
  }

  @override
  void dispose() {
    _approval.dispose();
    _trace.dispose();
    _reference.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final state = widget.state;
    final controller = ref.read(
      checkoutControllerProvider(widget.orderId).notifier,
    );
    final options = ref.watch(tenderOptionsProvider);
    final offline = state.tab == CheckoutTab.offline;
    final card = offline
        ? state.offlineKind == OfflineKind.card
        : state.tab == CheckoutTab.card;
    final wallet = offline
        ? state.offlineKind == OfflineKind.eWallet
        : state.tab == CheckoutTab.eWallet;
    // The tiles of the tab's tender: none offered hides the row.
    final kinds = card
        ? options.cardTypes
        : wallet
        ? options.eWalletProviders
        : const <TenderOption>[];

    final body = <Widget>[
      if (offline)
        _Reasons(
          reasons: widget.catalog.reasons(api.ReasonKind.offlinePayment),
          selectedId: state.reasonId,
          onPick: controller.pickReason,
        )
      else
        Text(switch (state.tab) {
          CheckoutTab.card => l10n.checkoutCardHint,
          CheckoutTab.duitNow => l10n.checkoutDuitNowHint,
          _ => l10n.checkoutEWalletHint,
        }, style: tokens.text.sm.body.copyWith(color: c.inkMuted)),
      _Slip(
        optional: offline,
        children: [
          if (kinds.isNotEmpty)
            _Field(
              label: card
                  ? l10n.checkoutCardType
                  : l10n.checkoutEWalletProvider,
              child: _Kinds(
                kinds: kinds,
                picked: state.slip.provider,
                onPick: controller.pickProvider,
              ),
            ),
          if (card)
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: SlipField(
                    label: l10n.checkoutApprovalCode,
                    hint: l10n.checkoutApprovalCodeHint,
                    controller: _approval,
                    onChanged: controller.setApprovalCode,
                    maxLength: SlipLimits.approvalCode,
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: SlipField(
                    label: l10n.checkoutTraceNumber,
                    hint: l10n.checkoutTraceNumberHint,
                    controller: _trace,
                    onChanged: controller.setTraceNumber,
                    maxLength: SlipLimits.traceNumber,
                    keyboardType: TextInputType.number,
                  ),
                ),
              ],
            )
          else
            SlipField(
              label: l10n.checkoutReference,
              hint: l10n.checkoutReferenceHint,
              controller: _reference,
              onChanged: controller.setReference,
              maxLength: SlipLimits.reference,
              keyboardType: TextInputType.visiblePassword,
            ),
        ],
      ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (widget.part case final part?) ...[
          Text(part, style: tokens.text.md.heavy.body.copyWith(color: c.ink)),
          const SizedBox(height: 8),
        ],
        if (offline) ...[
          // Offline card / Offline e-wallet: a mode, so a switch rather
          // than tiles.
          PosSegmented(
            segments: [
              PosSegment(
                value: OfflineKind.card,
                label: l10n.checkoutOfflineCard,
                icon: LucideIcons.creditCard,
              ),
              PosSegment(
                value: OfflineKind.eWallet,
                label: l10n.checkoutOfflineEWallet,
                icon: LucideIcons.wallet,
              ),
            ],
            value: state.offlineKind,
            onChanged: controller.pickOfflineKind,
          ),
          const SizedBox(height: 12),
        ],
        Expanded(
          child: ScrollFade(
            child: SingleChildScrollView(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final (index, part) in body.indexed) ...[
                    if (index > 0) SizedBox(height: offline ? 16 : 12),
                    part,
                  ],
                ],
              ),
            ),
          ),
        ),
      ],
    );
  }
}

/// "Reason for offline payment" with its Required pill (Selected once one
/// is picked), over the grouped list of the catalogue's reasons.
class _Reasons extends StatelessWidget {
  const new({
    required this.reasons,
    required this.selectedId,
    required this.onPick,
  });

  final List<api.CatalogReasonResource> reasons;
  final String? selectedId;
  final void Function(String id, String text) onPick;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final texts = {for (final reason in reasons) reason.id: reason.text};
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Row(
          children: [
            Text(
              l10n.checkoutOfflineReason,
              style: tokens.text.sm.bold.body.copyWith(
                color: tokens.colors.ink,
              ),
            ),
            const SizedBox(width: 8),
            if (selectedId == null)
              CheckoutPill.required(context, l10n.checkoutRequired)
            else
              CheckoutPill.done(context, l10n.checkoutSelected),
          ],
        ),
        const SizedBox(height: 8),
        ReasonList(
          reasons: [
            for (final reason in reasons)
              ReasonChoice(id: reason.id, label: reason.text),
          ],
          selectedId: selectedId,
          inset: 14,
          onPick: (id) => onPick(id, texts[id]!),
        ),
      ],
    );
  }
}

/// The slip tray (`.k60-slip`): "Slip details" (with Optional on the
/// Offline tab) over the fields; #F6F8FC, radius 14, padded 16, 12 apart.
class _Slip extends StatelessWidget {
  const new({required this.optional, required this.children});

  final bool optional;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final heading = Text(
      l10n.checkoutSlipDetails,
      style: tokens.text.sm.bold.body.copyWith(color: tokens.colors.ink),
    );
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: CheckoutColors.tray,
        borderRadius: BorderRadius.circular(14),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (optional)
            Row(
              children: [
                heading,
                const SizedBox(width: 8),
                CheckoutPill(label: l10n.checkoutOptional),
              ],
            )
          else
            heading,
          for (final child in children) ...[const SizedBox(height: 12), child],
        ],
      ),
    );
  }
}

/// A slip field's label (xs 700) over its control, 8 apart.
class _Field extends StatelessWidget {
  const new({required this.label, required this.child});

  final String label;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          label,
          style: tokens.text.xs.bold.body.copyWith(color: tokens.colors.ink),
        ),
        const SizedBox(height: 8),
        child,
      ],
    );
  }
}

/// The card type or provider tiles (`.k60-kinds`): equal columns, 8
/// apart, 48 tall; the picked one indigo. A second tap unpicks it. With no
/// options (none offered, no catalogue yet) the row is not shown.
class _Kinds extends StatelessWidget {
  const new({required this.kinds, required this.picked, required this.onPick});

  final List<TenderOption> kinds;
  final TenderOption? picked;
  final ValueChanged<TenderOption> onPick;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Row(
      children: [
        for (final (index, kind) in kinds.indexed) ...[
          if (index > 0) const SizedBox(width: 8),
          Expanded(
            child: Semantics(
              button: true,
              selected: kind == picked,
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: () => onPick(kind),
                child: Container(
                  height: 48,
                  padding: const EdgeInsets.symmetric(horizontal: 8),
                  alignment: Alignment.center,
                  decoration: BoxDecoration(
                    color: kind == picked ? c.accentSoft : c.surface,
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(
                      color: kind == picked
                          ? c.accent
                          : CheckoutColors.tileEdge,
                      width: 1.5,
                    ),
                  ),
                  child: Text(
                    kind.label,
                    textAlign: TextAlign.center,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: tokens.text.sm.bold
                        .lineHeight(1.15)
                        .copyWith(color: kind == picked ? c.accentInk : c.ink),
                  ),
                ),
              ),
            ),
          ),
        ],
      ],
    );
  }
}
