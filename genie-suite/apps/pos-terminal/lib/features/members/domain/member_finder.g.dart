// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'member_finder.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The Find member dialog: a number typed, searched, and then linked,
/// signed up or saved. It lives while the dialog is open; closing it drops
/// the call in flight.

@ProviderFor(MemberFinder)
final memberFinderProvider = MemberFinderFamily._();

/// The Find member dialog: a number typed, searched, and then linked,
/// signed up or saved. It lives while the dialog is open; closing it drops
/// the call in flight.
final class MemberFinderProvider
    extends $NotifierProvider<MemberFinder, MemberFinderState> {
  /// The Find member dialog: a number typed, searched, and then linked,
  /// signed up or saved. It lives while the dialog is open; closing it drops
  /// the call in flight.
  MemberFinderProvider._({
    required MemberFinderFamily super.from,
    required bool super.argument,
  }) : super(
         retry: null,
         name: r'memberFinderProvider',
         isAutoDispose: true,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$memberFinderHash();

  @override
  String toString() {
    return r'memberFinderProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  MemberFinder create() => MemberFinder();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(MemberFinderState value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<MemberFinderState>(value),
    );
  }

  @override
  bool operator ==(Object other) {
    return other is MemberFinderProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$memberFinderHash() => r'7e49037ff6201c1e9010b671dac2eef4e075e495';

/// The Find member dialog: a number typed, searched, and then linked,
/// signed up or saved. It lives while the dialog is open; closing it drops
/// the call in flight.

final class MemberFinderFamily extends $Family
    with
        $ClassFamilyOverride<
          MemberFinder,
          MemberFinderState,
          MemberFinderState,
          MemberFinderState,
          bool
        > {
  MemberFinderFamily._()
    : super(
        retry: null,
        name: r'memberFinderProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: true,
      );

  /// The Find member dialog: a number typed, searched, and then linked,
  /// signed up or saved. It lives while the dialog is open; closing it drops
  /// the call in flight.

  MemberFinderProvider call({required bool onOrder}) =>
      MemberFinderProvider._(argument: onOrder, from: this);

  @override
  String toString() => r'memberFinderProvider';
}

/// The Find member dialog: a number typed, searched, and then linked,
/// signed up or saved. It lives while the dialog is open; closing it drops
/// the call in flight.

abstract class _$MemberFinder extends $Notifier<MemberFinderState> {
  late final _$args = ref.$arg as bool;
  bool get onOrder => _$args;

  MemberFinderState build({required bool onOrder});
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<MemberFinderState, MemberFinderState>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<MemberFinderState, MemberFinderState>,
              MemberFinderState,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, () => build(onOrder: _$args));
  }
}
