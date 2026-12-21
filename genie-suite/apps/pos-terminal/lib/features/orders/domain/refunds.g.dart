// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'refunds.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Refunds at the till (slice T8 calls 7–11), as `DrawerActions` runs the
/// drawer's actions: each to the [OrderBook] (applied here at once, sent on
/// the next sync unless it is practice), with the signed-in staff member and
/// the manager's approval. A refusal by the local reducer throws its
/// `CommandRejected`.

@ProviderFor(RefundActions)
final refundActionsProvider = RefundActionsProvider._();

/// Refunds at the till (slice T8 calls 7–11), as `DrawerActions` runs the
/// drawer's actions: each to the [OrderBook] (applied here at once, sent on
/// the next sync unless it is practice), with the signed-in staff member and
/// the manager's approval. A refusal by the local reducer throws its
/// `CommandRejected`.
final class RefundActionsProvider
    extends $NotifierProvider<RefundActions, void> {
  /// Refunds at the till (slice T8 calls 7–11), as `DrawerActions` runs the
  /// drawer's actions: each to the [OrderBook] (applied here at once, sent on
  /// the next sync unless it is practice), with the signed-in staff member and
  /// the manager's approval. A refusal by the local reducer throws its
  /// `CommandRejected`.
  RefundActionsProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'refundActionsProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$refundActionsHash();

  @$internal
  @override
  RefundActions create() => RefundActions();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(void value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<void>(value),
    );
  }
}

String _$refundActionsHash() => r'fbfe03f77d1448e0257498f96c04cc67a87c94be';

/// Refunds at the till (slice T8 calls 7–11), as `DrawerActions` runs the
/// drawer's actions: each to the [OrderBook] (applied here at once, sent on
/// the next sync unless it is practice), with the signed-in staff member and
/// the manager's approval. A refusal by the local reducer throws its
/// `CommandRejected`.

abstract class _$RefundActions extends $Notifier<void> {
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
