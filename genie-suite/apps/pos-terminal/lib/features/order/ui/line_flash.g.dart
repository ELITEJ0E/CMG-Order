// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'line_flash.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning

@ProviderFor(LineFlash)
final lineFlashProvider = LineFlashProvider._();

final class LineFlashProvider
    extends $NotifierProvider<LineFlash, FlashedLine?> {
  LineFlashProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'lineFlashProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$lineFlashHash();

  @$internal
  @override
  LineFlash create() => LineFlash();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(FlashedLine? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<FlashedLine?>(value),
    );
  }
}

String _$lineFlashHash() => r'6610a17d8ad35fd84fe716f8c57e419bf0ee84f7';

abstract class _$LineFlash extends $Notifier<FlashedLine?> {
  FlashedLine? build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<FlashedLine?, FlashedLine?>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<FlashedLine?, FlashedLine?>,
              FlashedLine?,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}
