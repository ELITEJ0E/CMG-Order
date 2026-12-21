// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'drawer.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// This counter's drawer as it changes; null while the tablet is not paired
/// or the sessions are not read yet.

@ProviderFor(currentDrawer)
final currentDrawerProvider = CurrentDrawerProvider._();

/// This counter's drawer as it changes; null while the tablet is not paired
/// or the sessions are not read yet.

final class CurrentDrawerProvider
    extends $FunctionalProvider<CounterDrawer?, CounterDrawer?, CounterDrawer?>
    with $Provider<CounterDrawer?> {
  /// This counter's drawer as it changes; null while the tablet is not paired
  /// or the sessions are not read yet.
  CurrentDrawerProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'currentDrawerProvider',
        isAutoDispose: true,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$currentDrawerHash();

  @$internal
  @override
  $ProviderElement<CounterDrawer?> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  CounterDrawer? create(Ref ref) {
    return currentDrawer(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(CounterDrawer? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<CounterDrawer?>(value),
    );
  }
}

String _$currentDrawerHash() => r'54e529d202c803fe67b0da6e9b5546ba6d96f61a';

/// The drawer actions of Current drawer (call 4, call 5): each one command
/// through [SyncOutbox.submit], applied here first so it works offline,
/// made by the signed-in staff member with the manager's [Approval] (always
/// asked, call 5). Each answers the session as it now stands, and throws
/// the reducers' [CommandRejected], or a [StateError] with no one signed
/// in, the tablet unpaired, or (but for [addFloat]) no drawer open.

@ProviderFor(DrawerActions)
final drawerActionsProvider = DrawerActionsProvider._();

/// The drawer actions of Current drawer (call 4, call 5): each one command
/// through [SyncOutbox.submit], applied here first so it works offline,
/// made by the signed-in staff member with the manager's [Approval] (always
/// asked, call 5). Each answers the session as it now stands, and throws
/// the reducers' [CommandRejected], or a [StateError] with no one signed
/// in, the tablet unpaired, or (but for [addFloat]) no drawer open.
final class DrawerActionsProvider
    extends $NotifierProvider<DrawerActions, void> {
  /// The drawer actions of Current drawer (call 4, call 5): each one command
  /// through [SyncOutbox.submit], applied here first so it works offline,
  /// made by the signed-in staff member with the manager's [Approval] (always
  /// asked, call 5). Each answers the session as it now stands, and throws
  /// the reducers' [CommandRejected], or a [StateError] with no one signed
  /// in, the tablet unpaired, or (but for [addFloat]) no drawer open.
  DrawerActionsProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'drawerActionsProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$drawerActionsHash();

  @$internal
  @override
  DrawerActions create() => DrawerActions();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(void value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<void>(value),
    );
  }
}

String _$drawerActionsHash() => r'12f2691c58895c11f325d399492ef76517466031';

/// The drawer actions of Current drawer (call 4, call 5): each one command
/// through [SyncOutbox.submit], applied here first so it works offline,
/// made by the signed-in staff member with the manager's [Approval] (always
/// asked, call 5). Each answers the session as it now stands, and throws
/// the reducers' [CommandRejected], or a [StateError] with no one signed
/// in, the tablet unpaired, or (but for [addFloat]) no drawer open.

abstract class _$DrawerActions extends $Notifier<void> {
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
