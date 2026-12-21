import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart' as api;

part 'sale_channel.g.dart';

/// Where an item is sold, in the order the availability dialog shows them.
enum SaleChannel { pos, kiosk, miniProgram, mobileApp }

/// Whether an item is on sale, by channel.
typedef ItemChannels = Map<SaleChannel, bool>;

/// The channels an item's availability is shown and set for.
///
/// All four, as the prototype, though only the POS reads its own yet. For an
/// outlet whose other channels are not connected, `[SaleChannel.pos]` here
/// leaves the POS alone: in the table, in what Mark sold out sends, in the
/// Sold out filter, and in the words.
@Riverpod(keepAlive: true)
List<SaleChannel> saleChannels(Ref ref) => SaleChannel.values;

/// An item's availability as the catalogue serves it, by channel.
ItemChannels channelsOf(api.CatalogItemResourceAvailability availability) => {
  SaleChannel.pos: availability.pos,
  SaleChannel.kiosk: availability.kiosk,
  SaleChannel.miniProgram: availability.miniProgram,
  SaleChannel.mobileApp: availability.mobileApp,
};
