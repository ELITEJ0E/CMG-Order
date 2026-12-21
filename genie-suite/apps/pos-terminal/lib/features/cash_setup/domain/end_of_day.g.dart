// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'end_of_day.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// End of day of business day [date] (`yyyy-MM-dd`: the open day's, or an
/// earlier day still open). Read and closed on the server only (B7).
///
/// Kept while the app runs, so the rail's badge keeps the last answer. The
/// section calls [load] when it opens, and again after Clock out staff
/// closes or a drawer is counted.

@ProviderFor(EndOfDay)
final endOfDayProvider = EndOfDayFamily._();

/// End of day of business day [date] (`yyyy-MM-dd`: the open day's, or an
/// earlier day still open). Read and closed on the server only (B7).
///
/// Kept while the app runs, so the rail's badge keeps the last answer. The
/// section calls [load] when it opens, and again after Clock out staff
/// closes or a drawer is counted.
final class EndOfDayProvider
    extends $NotifierProvider<EndOfDay, EndOfDayState> {
  /// End of day of business day [date] (`yyyy-MM-dd`: the open day's, or an
  /// earlier day still open). Read and closed on the server only (B7).
  ///
  /// Kept while the app runs, so the rail's badge keeps the last answer. The
  /// section calls [load] when it opens, and again after Clock out staff
  /// closes or a drawer is counted.
  EndOfDayProvider._({
    required EndOfDayFamily super.from,
    required String super.argument,
  }) : super(
         retry: null,
         name: r'endOfDayProvider',
         isAutoDispose: false,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$endOfDayHash();

  @override
  String toString() {
    return r'endOfDayProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  EndOfDay create() => EndOfDay();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(EndOfDayState value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<EndOfDayState>(value),
    );
  }

  @override
  bool operator ==(Object other) {
    return other is EndOfDayProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$endOfDayHash() => r'7fc2568eed8448df7ddd16461bdadd3a86a6e9e0';

/// End of day of business day [date] (`yyyy-MM-dd`: the open day's, or an
/// earlier day still open). Read and closed on the server only (B7).
///
/// Kept while the app runs, so the rail's badge keeps the last answer. The
/// section calls [load] when it opens, and again after Clock out staff
/// closes or a drawer is counted.

final class EndOfDayFamily extends $Family
    with
        $ClassFamilyOverride<
          EndOfDay,
          EndOfDayState,
          EndOfDayState,
          EndOfDayState,
          String
        > {
  EndOfDayFamily._()
    : super(
        retry: null,
        name: r'endOfDayProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: false,
      );

  /// End of day of business day [date] (`yyyy-MM-dd`: the open day's, or an
  /// earlier day still open). Read and closed on the server only (B7).
  ///
  /// Kept while the app runs, so the rail's badge keeps the last answer. The
  /// section calls [load] when it opens, and again after Clock out staff
  /// closes or a drawer is counted.

  EndOfDayProvider call(String date) =>
      EndOfDayProvider._(argument: date, from: this);

  @override
  String toString() => r'endOfDayProvider';
}

/// End of day of business day [date] (`yyyy-MM-dd`: the open day's, or an
/// earlier day still open). Read and closed on the server only (B7).
///
/// Kept while the app runs, so the rail's badge keeps the last answer. The
/// section calls [load] when it opens, and again after Clock out staff
/// closes or a drawer is counted.

abstract class _$EndOfDay extends $Notifier<EndOfDayState> {
  late final _$args = ref.$arg as String;
  String get date => _$args;

  EndOfDayState build(String date);
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<EndOfDayState, EndOfDayState>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<EndOfDayState, EndOfDayState>,
              EndOfDayState,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, () => build(_$args));
  }
}

/// The last day closed's Z-report, for the Day closed card (call 13): the
/// one the close answered, kept while the app runs; after a restart, the
/// last of `GET business-days/{closed}/z-reports` when online. Null while
/// the day is not closed, or closed and not known here (offline after a
/// restart: "The Z-report shows when back online.").

@ProviderFor(LastZReport)
final lastZReportProvider = LastZReportProvider._();

/// The last day closed's Z-report, for the Day closed card (call 13): the
/// one the close answered, kept while the app runs; after a restart, the
/// last of `GET business-days/{closed}/z-reports` when online. Null while
/// the day is not closed, or closed and not known here (offline after a
/// restart: "The Z-report shows when back online.").
final class LastZReportProvider
    extends $AsyncNotifierProvider<LastZReport, ZReport?> {
  /// The last day closed's Z-report, for the Day closed card (call 13): the
  /// one the close answered, kept while the app runs; after a restart, the
  /// last of `GET business-days/{closed}/z-reports` when online. Null while
  /// the day is not closed, or closed and not known here (offline after a
  /// restart: "The Z-report shows when back online.").
  LastZReportProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'lastZReportProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$lastZReportHash();

  @$internal
  @override
  LastZReport create() => LastZReport();
}

String _$lastZReportHash() => r'3c6d386b91207716a2d8a36325e21e37305fecce';

/// The last day closed's Z-report, for the Day closed card (call 13): the
/// one the close answered, kept while the app runs; after a restart, the
/// last of `GET business-days/{closed}/z-reports` when online. Null while
/// the day is not closed, or closed and not known here (offline after a
/// restart: "The Z-report shows when back online.").

abstract class _$LastZReport extends $AsyncNotifier<ZReport?> {
  FutureOr<ZReport?> build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<AsyncValue<ZReport?>, ZReport?>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<AsyncValue<ZReport?>, ZReport?>,
              AsyncValue<ZReport?>,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}
