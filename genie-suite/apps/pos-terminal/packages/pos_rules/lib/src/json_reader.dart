import 'package:pos_rules/src/money/money.dart';
import 'package:pos_rules/src/sync/time.dart';
import 'package:pos_rules/src/value_enum.dart';

/// Reads a document's JSON object member by member, by JSON type: a
/// [FormatException] naming the path for a member missing or of another type.
/// Members it is not asked for are ignored. The sync documents and the
/// report documents read with it; not exported.
final class JsonReader {
  new _(this._data, this._path);

  factory of(Object? json, String path) => json is Map<String, Object?>
      ? JsonReader._(json, path)
      : throw FormatException('$path is not an object', json);

  final Map<String, Object?> _data;
  final String _path;

  /// Whether the object has [key] (null or not): for a member a document
  /// written before it was added leaves out.
  bool has(String key) => _data.containsKey(key);

  String string(String key) => _as<String>(key, 'a string');

  String? stringOrNull(String key) => _as<String?>(key, 'a string or null');

  int integer(String key) => _as<int>(key, 'an integer');

  int? integerOrNull(String key) => _as<int?>(key, 'an integer or null');

  bool boolean(String key) => _as<bool>(key, 'true or false');

  Money money(String key) => Money.sen(integer(key));

  Money? moneyOrNull(String key) {
    final sen = integerOrNull(key);
    return sen == null ? null : Money.sen(sen);
  }

  DateTime time(String key) {
    final value = string(key);
    return Time.tryParse(value) ??
        (throw FormatException('${_pathOf(key)} is not a time', value));
  }

  DateTime? timeOrNull(String key) =>
      stringOrNull(key) == null ? null : time(key);

  /// A member of [values] by its wire value.
  T value<T extends ValueEnum>(String key, List<T> values) {
    final wire = string(key);
    return values.tryByValue(wire) ??
        (throw FormatException('${_pathOf(key)} has an unknown value', wire));
  }

  JsonReader object(String key) => JsonReader.of(_member(key), _pathOf(key));

  JsonReader? objectOrNull(String key) =>
      _member(key) == null ? null : object(key);

  /// An object member as it is (a flag's `detail`). An empty list is an
  /// empty object: PHP writes an empty array as `[]`.
  Map<String, Object?> raw(String key) => switch (_member(key)) {
    final Map<String, Object?> object => object,
    final List<Object?> list when list.isEmpty => const {},
    final other => throw FormatException(
      '${_pathOf(key)} is not an object',
      other,
    ),
  };

  /// A list member as it is.
  List<Object?> list(String key) => _as<List<Object?>>(key, 'a list');

  List<JsonReader> objects(String key) {
    final items = _as<List<Object?>>(key, 'a list');
    return [
      for (var index = 0; index < items.length; index++)
        JsonReader.of(items[index], '${_pathOf(key)}.$index'),
    ];
  }

  Object? _member(String key) {
    if (!_data.containsKey(key)) {
      throw FormatException('${_pathOf(key)} is missing');
    }
    return _data[key];
  }

  T _as<T>(String key, String what) {
    final value = _member(key);
    return value is T
        ? value
        : throw FormatException('${_pathOf(key)} is not $what', value);
  }

  String _pathOf(String key) => '$_path.$key';
}
