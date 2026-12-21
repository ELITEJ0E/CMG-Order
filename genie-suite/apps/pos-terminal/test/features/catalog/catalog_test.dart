import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/till.dart';

void main() {
  group('the catalogue', () {
    test('is fetched on the first sync, and again only when the feed says '
        'its version changed', () async {
      final till = Till();
      await till.pairAndSync();
      expect(till.server.catalogFetches, 1);

      await till.sync();
      expect(till.server.catalogFetches, 1);
      expect(till.server.catalogNotModified, 0);

      till.server.catalog = catalogJson(version: 'v2');
      await till.sync();
      expect(till.server.catalogFetches, 2);
      expect((await till.catalog())!.version, 'v2');
    });

    test('sends its ETag, and a 304 only marks it checked', () async {
      final till = Till();
      await till.pairAndSync();
      final fetched = (await till.catalogs.stored())!;
      till.now = till.now.add(const Duration(minutes: 20));

      expect(await till.catalogs.refresh(), isFalse);

      final request = till.api.adapter.requests.last;
      expect(request.headers['If-None-Match'], '"v1"');
      final row = (await till.catalogs.stored())!;
      expect(row.version, 'v1');
      expect(row.document, fetched.document);
      expect(row.fetchedAt, fetched.fetchedAt);
      expect(row.checkedAt, till.now);
      expect(Catalog.tryFromRow(row)!.syncedAt, till.now);
    });

    test('a new one replaces the stored one and refreshes the staff', () async {
      final till = Till();
      await till.pairAndSync();
      final staffFetches = till.server.staffFetches;
      till.server
        ..catalog = catalogJson(version: 'v2')
        ..staff = [
          for (final member in syncStaffJson())
            {...member, if (member['id'] == cashierId) 'short_name': 'Ais R.'},
        ];

      expect(await till.catalogs.refresh(), isTrue);

      expect((await till.catalog())!.version, 'v2');
      expect(till.server.staffFetches, staffFetches + 1);
      final staff = await till.db.select(till.db.staffMembers).get();
      expect(staff.firstWhere((s) => s.id == cashierId).shortName, 'Ais R.');
    });

    test('reads what the reducers need', () {
      final catalog = testCatalog();
      final [nasiLemak, teh] = catalog.reducerItems();
      expect(nasiLemak.id, nasiLemakId);
      expect(nasiLemak.price, const Money.sen(1290));
      expect(nasiLemak.modifierGroups.single.id, spiceGroupId);
      expect(teh.modifierGroups, isEmpty);
      final settings = catalog.outletSettings('Asia/Kuala_Lumpur');
      expect(settings.orderNumberPrefix, 'T');
      expect(settings.cashRounding, isTrue);
    });

    test('a stored document the app cannot read is no catalogue', () {
      final at = DateTime(2026, 12, 10);
      expect(
        Catalog.tryFromRow(
          StoredCatalog(
            outletId: syncOutletId,
            version: 'v1',
            document: '{"version": "v1"}',
            fetchedAt: at,
            checkedAt: at,
          ),
        ),
        isNull,
      );
    });
  });
}
