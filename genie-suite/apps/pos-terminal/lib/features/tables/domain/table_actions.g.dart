// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'table_actions.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// Move and merge (slice T9 call 15): each one command to the
/// [OrderBook] (applied here at once, sent on the next sync unless it is
/// practice) with the signed-in staff
/// member. A refusal by the local reducer throws its [CommandRejected] to
/// the caller, with its code (`order_has_payment`,
/// `one_bill_discount_per_order`, `discount_applied_twice`, …).

@ProviderFor(TableActions)
final tableActionsProvider = TableActionsProvider._();

/// Move and merge (slice T9 call 15): each one command to the
/// [OrderBook] (applied here at once, sent on the next sync unless it is
/// practice) with the signed-in staff
/// member. A refusal by the local reducer throws its [CommandRejected] to
/// the caller, with its code (`order_has_payment`,
/// `one_bill_discount_per_order`, `discount_applied_twice`, …).
final class TableActionsProvider extends $NotifierProvider<TableActions, void> {
  /// Move and merge (slice T9 call 15): each one command to the
  /// [OrderBook] (applied here at once, sent on the next sync unless it is
  /// practice) with the signed-in staff
  /// member. A refusal by the local reducer throws its [CommandRejected] to
  /// the caller, with its code (`order_has_payment`,
  /// `one_bill_discount_per_order`, `discount_applied_twice`, …).
  TableActionsProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'tableActionsProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$tableActionsHash();

  @$internal
  @override
  TableActions create() => TableActions();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(void value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<void>(value),
    );
  }
}

String _$tableActionsHash() => r'18dac0c6741cbfdb10910128960e5b3c98702c60';

/// Move and merge (slice T9 call 15): each one command to the
/// [OrderBook] (applied here at once, sent on the next sync unless it is
/// practice) with the signed-in staff
/// member. A refusal by the local reducer throws its [CommandRejected] to
/// the caller, with its code (`order_has_payment`,
/// `one_bill_discount_per_order`, `discount_applied_twice`, …).

abstract class _$TableActions extends $Notifier<void> {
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
