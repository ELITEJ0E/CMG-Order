// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'toasts.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The one toast on screen, if any. A new toast replaces the current one.
///
/// It goes after [ToastMessage.duration]: 2.6s, or 5s with an action, as the
/// prototype's `toast()`.

@ProviderFor(Toasts)
final toastsProvider = ToastsProvider._();

/// The one toast on screen, if any. A new toast replaces the current one.
///
/// It goes after [ToastMessage.duration]: 2.6s, or 5s with an action, as the
/// prototype's `toast()`.
final class ToastsProvider extends $NotifierProvider<Toasts, ToastMessage?> {
  /// The one toast on screen, if any. A new toast replaces the current one.
  ///
  /// It goes after [ToastMessage.duration]: 2.6s, or 5s with an action, as the
  /// prototype's `toast()`.
  ToastsProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'toastsProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$toastsHash();

  @$internal
  @override
  Toasts create() => Toasts();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(ToastMessage? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<ToastMessage?>(value),
    );
  }
}

String _$toastsHash() => r'a158bf3c417ce70aeb78bb001eb36e289c3daab7';

/// The one toast on screen, if any. A new toast replaces the current one.
///
/// It goes after [ToastMessage.duration]: 2.6s, or 5s with an action, as the
/// prototype's `toast()`.

abstract class _$Toasts extends $Notifier<ToastMessage?> {
  ToastMessage? build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<ToastMessage?, ToastMessage?>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<ToastMessage?, ToastMessage?>,
              ToastMessage?,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}
