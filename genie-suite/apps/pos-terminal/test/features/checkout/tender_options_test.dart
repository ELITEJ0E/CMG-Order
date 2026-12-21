import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/domain/tender_options.dart';

import '../../helpers/catalog_fixtures.dart';

/// The card types and e-wallets the record forms offer: the catalogue's
/// `tender_options` (B4b), none without a catalogue.
void main() {
  test("the catalogue's options, by tender and in its order, named as it "
      'names them', () {
    final options = hungryHouseCatalog().tenderOptions;
    expect(options.cardTypes, const [
      TenderOption(code: 'visa', label: 'Visa'),
      TenderOption(code: 'mastercard', label: 'Mastercard'),
      TenderOption(code: 'mydebit', label: 'MyDebit'),
      TenderOption(code: 'amex', label: 'Amex'),
    ]);
    expect(options.eWalletProviders, const [
      TenderOption(code: 'tng_ewallet', label: "Touch 'n Go eWallet"),
      TenderOption(code: 'grabpay', label: 'GrabPay'),
      TenderOption(code: 'boost', label: 'Boost'),
      TenderOption(code: 'shopeepay', label: 'ShopeePay'),
      TenderOption(code: 'maybank_qr', label: 'Maybank QR'),
    ]);
  });

  test('an outlet that offers none, or an option of a tender this app does '
      'not know, gives no tile', () {
    final none = hungryHouseCatalog(
      change: (json) => json['tender_options'] = <Object?>[],
    ).tenderOptions;
    expect(none.cardTypes, isEmpty);
    expect(none.eWalletProviders, isEmpty);

    final later = hungryHouseCatalog(
      change: (json) => json['tender_options'] = [
        {'id': visaOptionId, 'code': 'visa', 'tender': 'card', 'name': 'Visa'},
        {
          'id': grabPayOptionId,
          'code': 'atome',
          'tender': 'bnpl',
          'name': 'Atome',
        },
      ],
    );
    expect(later.tenderOptions.cardTypes, hasLength(1));
    expect(later.tenderOptions.eWalletProviders, isEmpty);
    expect(later.reducerTenderOptions().map((option) => option.code), ['visa']);
  });

  test('the reducers read each served option as offered and active', () {
    final options = hungryHouseCatalog().reducerTenderOptions();
    expect(options, hasLength(9));
    final grabPay = options.firstWhere((option) => option.code == 'grabpay');
    expect(grabPay.tender, Tender.eWallet);
    expect(grabPay.name, 'GrabPay');
    expect(grabPay.active, isTrue);
    expect(grabPay.offered, isTrue);
  });

  group('the provider', () {
    TenderOptions read(Catalog? catalog) {
      final container = ProviderContainer(
        overrides: [catalogProvider.overrideWithValue(AsyncData(catalog))],
      );
      addTearDown(container.dispose);
      return container.read(tenderOptionsProvider);
    }

    test("gives the stored catalogue's (offline too)", () {
      final catalog = hungryHouseCatalog();
      expect(read(catalog).cardTypes, catalog.tenderOptions.cardTypes);
      expect(
        read(catalog).eWalletProviders,
        catalog.tenderOptions.eWalletProviders,
      );
    });

    test('gives none while there is no catalogue: no built-in list', () {
      final none = read(null);
      expect(none.cardTypes, isEmpty);
      expect(none.eWalletProviders, isEmpty);
    });
  });
}
