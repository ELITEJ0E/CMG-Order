// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'queue_actions.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The Queue's moves (slice T15a call 8): each one command to the
/// [OrderBook], applied here at once and sent on the next sync (a practice
/// order's is not), by the signed-in
/// staff member. No PIN and no confirmation. They work offline, on another
/// till's order too. An order voided meanwhile throws the local reducer's
/// [CommandRejected] (`order_closed`, `round_not_found`).

@ProviderFor(QueueActions)
final queueActionsProvider = QueueActionsProvider._();

/// The Queue's moves (slice T15a call 8): each one command to the
/// [OrderBook], applied here at once and sent on the next sync (a practice
/// order's is not), by the signed-in
/// staff member. No PIN and no confirmation. They work offline, on another
/// till's order too. An order voided meanwhile throws the local reducer's
/// [CommandRejected] (`order_closed`, `round_not_found`).
final class QueueActionsProvider extends $NotifierProvider<QueueActions, void> {
  /// The Queue's moves (slice T15a call 8): each one command to the
  /// [OrderBook], applied here at once and sent on the next sync (a practice
  /// order's is not), by the signed-in
  /// staff member. No PIN and no confirmation. They work offline, on another
  /// till's order too. An order voided meanwhile throws the local reducer's
  /// [CommandRejected] (`order_closed`, `round_not_found`).
  QueueActionsProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'queueActionsProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$queueActionsHash();

  @$internal
  @override
  QueueActions create() => QueueActions();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(void value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<void>(value),
    );
  }
}

String _$queueActionsHash() => r'03abdbd846f10ffb4ce914247ab41d0d0fa5e363';

/// The Queue's moves (slice T15a call 8): each one command to the
/// [OrderBook], applied here at once and sent on the next sync (a practice
/// order's is not), by the signed-in
/// staff member. No PIN and no confirmation. They work offline, on another
/// till's order too. An order voided meanwhile throws the local reducer's
/// [CommandRejected] (`order_closed`, `round_not_found`).

abstract class _$QueueActions extends $Notifier<void> {
  void build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<void, void>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<void, void>,
              void,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}
