// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'catalog_photos.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The folder the photos are kept in: in the app's support directory, which
/// Android does not empty under storage pressure (the cache would be), as
/// the photos must last offline as the menu does.

@ProviderFor(catalogPhotoDirectory)
final catalogPhotoDirectoryProvider = CatalogPhotoDirectoryProvider._();

/// The folder the photos are kept in: in the app's support directory, which
/// Android does not empty under storage pressure (the cache would be), as
/// the photos must last offline as the menu does.

final class CatalogPhotoDirectoryProvider
    extends
        $FunctionalProvider<
          AsyncValue<Directory>,
          Directory,
          FutureOr<Directory>
        >
    with $FutureModifier<Directory>, $FutureProvider<Directory> {
  /// The folder the photos are kept in: in the app's support directory, which
  /// Android does not empty under storage pressure (the cache would be), as
  /// the photos must last offline as the menu does.
  CatalogPhotoDirectoryProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'catalogPhotoDirectoryProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$catalogPhotoDirectoryHash();

  @$internal
  @override
  $FutureProviderElement<Directory> $createElement($ProviderPointer pointer) =>
      $FutureProviderElement(pointer);

  @override
  FutureOr<Directory> create(Ref ref) {
    return catalogPhotoDirectory(ref);
  }
}

String _$catalogPhotoDirectoryHash() =>
    r'e9a5cc7f5209d3c494dd66e2df869001c311fd17';

/// The photos' own [Dio]: none of the terminal API's interceptors, so no
/// device token reaches a photo's host (it may be another), and a 401 from
/// one never reports the device revoked.

@ProviderFor(catalogPhotoDio)
final catalogPhotoDioProvider = CatalogPhotoDioProvider._();

/// The photos' own [Dio]: none of the terminal API's interceptors, so no
/// device token reaches a photo's host (it may be another), and a 401 from
/// one never reports the device revoked.

final class CatalogPhotoDioProvider extends $FunctionalProvider<Dio, Dio, Dio>
    with $Provider<Dio> {
  /// The photos' own [Dio]: none of the terminal API's interceptors, so no
  /// device token reaches a photo's host (it may be another), and a 401 from
  /// one never reports the device revoked.
  CatalogPhotoDioProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'catalogPhotoDioProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$catalogPhotoDioHash();

  @$internal
  @override
  $ProviderElement<Dio> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  Dio create(Ref ref) {
    return catalogPhotoDio(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(Dio value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<Dio>(value),
    );
  }
}

String _$catalogPhotoDioHash() => r'1cf8b9e1e626a676ac1df4afe990c68358e43450';

/// Keeps a file for each photo the stored catalogue lists, so the menu shows
/// them offline: it fills the store when built (app start), when the
/// catalogue's version changes, and when the sync engine nudges it after
/// each pull ([fillSoon]), which is how a failed download is tried again.
///
/// A fill deletes what the catalogue no longer lists, then downloads what is
/// missing, four at a time in the catalogue's order, adding each to the
/// shelf as it lands. A photo refused for good (a 4xx, too large, its
/// content not its name twice) is not asked for again until the catalogue's
/// version changes; after a fill with a failure worth retrying, the next
/// waits 1 minute, doubling to 15. Nothing runs while offline.

@ProviderFor(CatalogPhotos)
final catalogPhotosProvider = CatalogPhotosProvider._();

/// Keeps a file for each photo the stored catalogue lists, so the menu shows
/// them offline: it fills the store when built (app start), when the
/// catalogue's version changes, and when the sync engine nudges it after
/// each pull ([fillSoon]), which is how a failed download is tried again.
///
/// A fill deletes what the catalogue no longer lists, then downloads what is
/// missing, four at a time in the catalogue's order, adding each to the
/// shelf as it lands. A photo refused for good (a 4xx, too large, its
/// content not its name twice) is not asked for again until the catalogue's
/// version changes; after a fill with a failure worth retrying, the next
/// waits 1 minute, doubling to 15. Nothing runs while offline.
final class CatalogPhotosProvider
    extends $AsyncNotifierProvider<CatalogPhotos, PhotoShelf> {
  /// Keeps a file for each photo the stored catalogue lists, so the menu shows
  /// them offline: it fills the store when built (app start), when the
  /// catalogue's version changes, and when the sync engine nudges it after
  /// each pull ([fillSoon]), which is how a failed download is tried again.
  ///
  /// A fill deletes what the catalogue no longer lists, then downloads what is
  /// missing, four at a time in the catalogue's order, adding each to the
  /// shelf as it lands. A photo refused for good (a 4xx, too large, its
  /// content not its name twice) is not asked for again until the catalogue's
  /// version changes; after a fill with a failure worth retrying, the next
  /// waits 1 minute, doubling to 15. Nothing runs while offline.
  CatalogPhotosProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'catalogPhotosProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$catalogPhotosHash();

  @$internal
  @override
  CatalogPhotos create() => CatalogPhotos();
}

String _$catalogPhotosHash() => r'1c4369367ac6903ae980fee44b356f7b3731a543';

/// Keeps a file for each photo the stored catalogue lists, so the menu shows
/// them offline: it fills the store when built (app start), when the
/// catalogue's version changes, and when the sync engine nudges it after
/// each pull ([fillSoon]), which is how a failed download is tried again.
///
/// A fill deletes what the catalogue no longer lists, then downloads what is
/// missing, four at a time in the catalogue's order, adding each to the
/// shelf as it lands. A photo refused for good (a 4xx, too large, its
/// content not its name twice) is not asked for again until the catalogue's
/// version changes; after a fill with a failure worth retrying, the next
/// waits 1 minute, doubling to 15. Nothing runs while offline.

abstract class _$CatalogPhotos extends $AsyncNotifier<PhotoShelf> {
  FutureOr<PhotoShelf> build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<AsyncValue<PhotoShelf>, PhotoShelf>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<AsyncValue<PhotoShelf>, PhotoShelf>,
              AsyncValue<PhotoShelf>,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}
