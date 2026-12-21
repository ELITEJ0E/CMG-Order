import 'package:flutter/foundation.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'tender_options.g.dart';

/// A card type or e-wallet provider the record forms offer as a tile: its
/// stable [code], sent as the payment's `provider`, and the [label] the
/// tile shows, sent as its `provider_name` (the Paid card shows the
/// payment's name as sold).
@immutable
class TenderOption {
  const new({required this.code, required this.label});

  final String code;
  final String label;

  @override
  bool operator ==(Object other) =>
      other is TenderOption && other.code == code && other.label == label;

  @override
  int get hashCode => Object.hash(code, label);

  @override
  String toString() => 'TenderOption($code)';
}

/// The card types and e-wallet providers on offer, in the catalogue's
/// order.
@immutable
class TenderOptions {
  const new({required this.cardTypes, required this.eWalletProviders});

  /// None: the outlet offers none, or there is no catalogue yet. The record
  /// forms then show no tiles and send no provider.
  static const none = TenderOptions(cardTypes: [], eWalletProviders: []);

  final List<TenderOption> cardTypes;
  final List<TenderOption> eWalletProviders;
}

/// The card types and e-wallet providers the Card, E-wallet and Offline
/// tabs offer: the stored catalogue's (`tender_options`, B4b), so offline
/// too; none while there is no catalogue (the Back Office owns the lists).
@riverpod
TenderOptions tenderOptions(Ref ref) =>
    ref.watch(catalogProvider).value?.tenderOptions ?? TenderOptions.none;

/// The slip fields' limits, the contract's.
abstract final class SlipLimits {
  static const int approvalCode = 20;
  static const int traceNumber = 20;
  static const int reference = 64;
}
