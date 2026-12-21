// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'sale_channel.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The channels an item's availability is shown and set for.
///
/// All four, as the prototype, though only the POS reads its own yet. For an
/// outlet whose other channels are not connected, `[SaleChannel.pos]` here
/// leaves the POS alone: in the table, in what Mark sold out sends, in the
/// Sold out filter, and in the words.

@ProviderFor(saleChannels)
final saleChannelsProvider = SaleChannelsProvider._();

/// The channels an item's availability is shown and set for.
///
/// All four, as the prototype, though only the POS reads its own yet. For an
/// outlet whose other channels are not connected, `[SaleChannel.pos]` here
/// leaves the POS alone: in the table, in what Mark sold out sends, in the
/// Sold out filter, and in the words.

final class SaleChannelsProvider
    extends
        $FunctionalProvider<
          List<SaleChannel>,
          List<SaleChannel>,
          List<SaleChannel>
        >
    with $Provider<List<SaleChannel>> {
  /// The channels an item's availability is shown and set for.
  ///
  /// All four, as the prototype, though only the POS reads its own yet. For an
  /// outlet whose other channels are not connected, `[SaleChannel.pos]` here
  /// leaves the POS alone: in the table, in what Mark sold out sends, in the
  /// Sold out filter, and in the words.
  SaleChannelsProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'saleChannelsProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$saleChannelsHash();

  @$internal
  @override
  $ProviderElement<List<SaleChannel>> $createElement(
    $ProviderPointer pointer,
  ) => $ProviderElement(pointer);

  @override
  List<SaleChannel> create(Ref ref) {
    return saleChannels(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(List<SaleChannel> value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<List<SaleChannel>>(value),
    );
  }
}

String _$saleChannelsHash() => r'83002092e78d5fd8ba1d0828445c1525f1708a12';
