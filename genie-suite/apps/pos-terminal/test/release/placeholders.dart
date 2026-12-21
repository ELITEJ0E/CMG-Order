import '../helpers/catalog_fixtures.dart';
import 'release_scenarios.dart';
import 'scenario_run.dart';

const nowPlaceholder = '{{now}}';
const todayPlaceholder = '{{today}}';

Map<String, String> idPlaceholders() {
  final json = hungryHouseCatalogJson();
  List<Map<String, Object?>> listOf(String key) =>
      (json[key]! as List<Object?>).cast<Map<String, Object?>>();
  return {
    cashierId: '{{staff}}',
    managerId: '{{manager}}',
    scenarioOutletId: '{{outlet}}',
    scenarioCounterId: '{{counter}}',
    scenarioDeviceId: '{{device}}',
    scenarioMemberId: '{{member}}',
    for (final item in listOf('items'))
      item['id']! as String: '{{item:${item['code']}}}',
    for (final category in listOf('categories'))
      category['id']! as String: '{{category:${category['code']}}}',
    for (final discount in listOf('discounts'))
      discount['id']! as String: '{{discount:${discount['code']}}}',
    for (final group in listOf('modifier_groups')) ...{
      group['id']! as String: '{{group:${group['code']}}}',
      for (final option
          in (group['options']! as List<Object?>).cast<Map<String, Object?>>())
        option['id']! as String: '{{option:${option['code']}}}',
    },
    for (final area in listOf('areas'))
      for (final table
          in (area['tables']! as List<Object?>).cast<Map<String, Object?>>())
        table['id']! as String: '{{table:${table['name']}}}',
  };
}

Object? withPlaceholders(Object? value, Map<String, String> ids) {
  switch (value) {
    case final Map<String, Object?> map:
      return {
        for (final MapEntry(:key, value: entry) in map.entries)
          key: key == 'occurred_at'
              ? nowPlaceholder
              : withPlaceholders(entry, ids),
      };
    case final List<Object?> list:
      return [for (final entry in list) withPlaceholders(entry, ids)];
    case final String text:
      if (text == scenarioBusinessDate) return todayPlaceholder;
      return ids[text] ?? text;
    default:
      return value;
  }
}
