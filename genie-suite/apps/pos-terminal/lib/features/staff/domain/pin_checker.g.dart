// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pin_checker.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// [PinHash.check] on another isolate: a check takes tens of milliseconds
/// (cost 10), which would drop frames on the UI's. Tests override it.
///
/// A dev debug build also takes [devBypassPin] for anyone, at every PIN pad
/// and for the current PIN of a change.

@ProviderFor(pinChecker)
final pinCheckerProvider = PinCheckerProvider._();

/// [PinHash.check] on another isolate: a check takes tens of milliseconds
/// (cost 10), which would drop frames on the UI's. Tests override it.
///
/// A dev debug build also takes [devBypassPin] for anyone, at every PIN pad
/// and for the current PIN of a change.

final class PinCheckerProvider
    extends $FunctionalProvider<PinChecker, PinChecker, PinChecker>
    with $Provider<PinChecker> {
  /// [PinHash.check] on another isolate: a check takes tens of milliseconds
  /// (cost 10), which would drop frames on the UI's. Tests override it.
  ///
  /// A dev debug build also takes [devBypassPin] for anyone, at every PIN pad
  /// and for the current PIN of a change.
  PinCheckerProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'pinCheckerProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$pinCheckerHash();

  @$internal
  @override
  $ProviderElement<PinChecker> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  PinChecker create(Ref ref) {
    return pinChecker(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(PinChecker value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<PinChecker>(value),
    );
  }
}

String _$pinCheckerHash() => r'9e4c483b41d60ef2a0f94123b352dfaecdd263ef';
