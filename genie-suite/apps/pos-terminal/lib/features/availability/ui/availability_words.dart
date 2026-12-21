import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/features/availability/domain/sale_channel.dart';

/// The availability dialog's words for what its domain says.
extension AvailabilityWords on AppLocalizations {
  String saleChannel(SaleChannel channel) => switch (channel) {
    SaleChannel.pos => availabilityChannelPos,
    SaleChannel.kiosk => availabilityChannelKiosk,
    SaleChannel.miniProgram => availabilityChannelMiniProgram,
    SaleChannel.mobileApp => availabilityChannelMobileApp,
  };

  /// The toast after [item] was marked available ([on]) or sold out on
  /// [channels]: all of them, or the one shown.
  String availabilityMarked(
    String item,
    List<SaleChannel> channels, {
    required bool on,
  }) {
    final where = channels.length == 1
        ? saleChannel(channels.single)
        : availabilityAllChannels;
    return on
        ? availabilityAvailableOn(item, where)
        : availabilitySoldOutOn(item, where);
  }
}
