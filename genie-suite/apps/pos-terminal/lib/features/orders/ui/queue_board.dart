import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/orders/domain/kitchen_queue.dart';
import 'package:pos_terminal/features/orders/domain/queue_actions.dart';
import 'package:pos_terminal/features/orders/ui/queue_card.dart';
import 'package:pos_terminal/features/orders/ui/queue_words.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';

/// The Orders hub's Queue (f03, slice T15a): New, Preparing and Ready side by
/// side, 16 apart, each scrolling by itself. A card's button moves it on; the
/// waits grow each minute.
class QueueBoard extends ConsumerStatefulWidget {
  const new({super.key});

  @override
  ConsumerState<QueueBoard> createState() => _QueueBoardState();
}

class _QueueBoardState extends ConsumerState<QueueBoard> {
  /// How long the board ignores taps after a move: the next card slides
  /// under the finger, and a double tap would move that one too.
  static const _settle = Duration(milliseconds: 300);

  bool _moving = false;
  Timer? _settling;

  @override
  void dispose() {
    _settling?.cancel();
    super.dispose();
  }

  Future<void> _move(QueueCard card, RoundStatus to) async {
    if (_moving) return;
    _moving = true;
    try {
      await _QueueMover.of(context).move(card, to);
    } finally {
      if (mounted) _settling = Timer(_settle, () => _moving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final queue = ref.watch(kitchenQueueProvider);
    final now = ref.watch(wallClockProvider).value ?? ref.read(clockProvider)();
    // Not read yet: nothing, rather than "No orders".
    if (queue == null) return const SizedBox.expand();
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final main = queue.mainRoundId(now);
    Widget column(
      String label,
      List<QueueCard> cards, {
      required Color fill,
      required Color ink,
    }) => Expanded(
      child: _Column(
        label: label,
        count: cards.length,
        fill: fill,
        ink: ink,
        cards: [
          for (final card in cards)
            QueueCardView(
              key: ValueKey(card.roundId),
              card: card,
              now: now,
              main: card.roundId == main,
              onMove: (to) => unawaited(_move(card, to)),
            ),
        ],
      ),
    );
    return Row(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: tokens.space.x4,
      children: [
        column(l10n.queueNew, queue.newCards, fill: c.surfaceTonal, ink: c.ink),
        column(
          l10n.queuePreparing,
          queue.preparing,
          fill: const Color(0xFFFEF7E6),
          ink: c.attentionInk,
        ),
        column(
          l10n.queueReady,
          queue.ready,
          fill: const Color(0xFFE6F5EE),
          ink: c.positive,
        ),
      ],
    );
  }
}

/// A move and its toast, with what they need taken from a live context: the
/// Undo outlives the board, as the toast stays when the cashier leaves.
final class _QueueMover {
  new _(this._l10n, this._container);

  factory of(BuildContext context) => _QueueMover._(
    context.l10n,
    ProviderScope.containerOf(context, listen: false),
  );

  final AppLocalizations _l10n;
  final ProviderContainer _container;

  Toasts get _toasts => _container.read(toastsProvider.notifier);
  QueueActions get _actions => _container.read(queueActionsProvider.notifier);

  Future<void> move(QueueCard card, RoundStatus to) async {
    if (!await _run(card, () => _actions.move(card, to))) return;
    switch (to) {
      case RoundStatus.newRound || RoundStatus.preparing:
        break;
      case RoundStatus.ready:
        _toasts.show(
          _l10n.queueToastReady(card.number),
          tone: ToastTone.success,
        );
      case RoundStatus.collected:
        _toasts.show(
          card.allVoided
              ? _l10n.queueToastCleared(card.number)
              : _l10n.queueToastCollected(card.number),
          tone: ToastTone.success,
          action: ToastAction(
            label: _l10n.toastUndo,
            onPressed: () => unawaited(_undo(card)),
          ),
        );
    }
  }

  Future<void> _undo(QueueCard card) async {
    // The till was locked meanwhile: no one to do it.
    if (_container.read(signedInStaffProvider) == null) return;
    await _run(card, () => _actions.undoCollected(card));
  }

  /// Whether [action] was taken; a refusal says why in a toast.
  Future<bool> _run(QueueCard card, Future<void> Function() action) async {
    try {
      await action();
      return true;
    } on CommandRejected catch (refused) {
      _toasts.show(
        queueRefused(
          _l10n,
          card,
          refused,
          training: _container.read(trainingModeProvider),
        ),
        tone: ToastTone.failure,
      );
      return false;
    }
  }
}

/// One column: radius 18, padding 12, its head (a white pill with a dot, and
/// the count) and its [cards] 12 apart, all scrolling together.
class _Column extends StatelessWidget {
  const new({
    required this.label,
    required this.count,
    required this.fill,
    required this.ink,
    required this.cards,
  });

  final String label;
  final int count;
  final Color fill;
  final Color ink;
  final List<Widget> cards;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final rows = [
      SizedBox(
        height: 37,
        child: Padding(
          padding: EdgeInsets.symmetric(horizontal: tokens.space.x1),
          child: Row(
            spacing: tokens.space.x2,
            children: [
              Flexible(
                child: _Pill(label: label, ink: ink),
              ),
              Text(
                '$count',
                style: tokens.text.sm.bold.body.copyWith(color: c.inkSubtle),
              ),
            ],
          ),
        ),
      ),
      if (cards.isEmpty) const _NoOrders() else ...cards,
    ];
    return Container(
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(
        color: fill,
        borderRadius: BorderRadius.circular(18),
      ),
      child: ListView.separated(
        // Three lists side by side: none is the page's own.
        primary: false,
        padding: EdgeInsets.all(tokens.space.x3),
        itemCount: rows.length,
        separatorBuilder: (context, index) => SizedBox(height: tokens.space.x3),
        itemBuilder: (context, index) => rows[index],
      ),
    );
  }
}

class _Pill extends StatelessWidget {
  const new({required this.label, required this.ink});

  final String label;
  final Color ink;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Container(
      padding: EdgeInsets.symmetric(
        horizontal: tokens.space.x3,
        vertical: tokens.space.x1,
      ),
      decoration: BoxDecoration(
        color: tokens.colors.surface,
        borderRadius: BorderRadius.circular(999),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        spacing: tokens.space.x2,
        children: [
          Container(
            width: 8,
            height: 8,
            decoration: BoxDecoration(color: ink, shape: BoxShape.circle),
          ),
          Flexible(
            child: Semantics(
              header: true,
              child: Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: tokens.text.sm.bold.body.copyWith(color: ink),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// A column with no cards: the inbox on a white circle, "No orders".
class _NoOrders extends StatelessWidget {
  const new();

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return SizedBox(
      height: 160,
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        spacing: tokens.space.x2,
        children: [
          Container(
            width: 48,
            height: 48,
            decoration: BoxDecoration(color: c.surface, shape: BoxShape.circle),
            child: Icon(LucideIcons.inbox, size: 24, color: c.inkSubtle),
          ),
          Text(
            context.l10n.queueNone,
            style: tokens.text.md.heavy.body.copyWith(color: c.ink),
          ),
        ],
      ),
    );
  }
}
