// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'business_day.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The business day as this tablet knows it, against today's date on the
/// tablet's clock.
///
/// Once the first pull is done (the feed's cursor is stored), or once the
/// device has opened a day itself, it comes from the business days in the
/// local store: the server's as the feed sent them, with this device's
/// unsent `BusinessDayOpened` folded on. Before that, from what the server
/// last said of the device (`business_day` on pairing and `GET /device`).

@ProviderFor(BusinessDay)
final businessDayProvider = BusinessDayProvider._();

/// The business day as this tablet knows it, against today's date on the
/// tablet's clock.
///
/// Once the first pull is done (the feed's cursor is stored), or once the
/// device has opened a day itself, it comes from the business days in the
/// local store: the server's as the feed sent them, with this device's
/// unsent `BusinessDayOpened` folded on. Before that, from what the server
/// last said of the device (`business_day` on pairing and `GET /device`).
final class BusinessDayProvider
    extends $NotifierProvider<BusinessDay, BusinessDayState> {
  /// The business day as this tablet knows it, against today's date on the
  /// tablet's clock.
  ///
  /// Once the first pull is done (the feed's cursor is stored), or once the
  /// device has opened a day itself, it comes from the business days in the
  /// local store: the server's as the feed sent them, with this device's
  /// unsent `BusinessDayOpened` folded on. Before that, from what the server
  /// last said of the device (`business_day` on pairing and `GET /device`).
  BusinessDayProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'businessDayProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$businessDayHash();

  @$internal
  @override
  BusinessDay create() => BusinessDay();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(BusinessDayState value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<BusinessDayState>(value),
    );
  }
}

String _$businessDayHash() => r'e1ae7cd1aca7b86ecff410f7d67911243ec67724';

/// The business day as this tablet knows it, against today's date on the
/// tablet's clock.
///
/// Once the first pull is done (the feed's cursor is stored), or once the
/// device has opened a day itself, it comes from the business days in the
/// local store: the server's as the feed sent them, with this device's
/// unsent `BusinessDayOpened` folded on. Before that, from what the server
/// last said of the device (`business_day` on pairing and `GET /device`).

abstract class _$BusinessDay extends $Notifier<BusinessDayState> {
  BusinessDayState build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<BusinessDayState, BusinessDayState>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<BusinessDayState, BusinessDayState>,
              BusinessDayState,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}
