import 'package:pos_rules/src/sync/rejection.dart';
import 'package:pos_rules/src/sync/time.dart';

/// Reads one JSON object of a command (as `jsonDecode` gives it) field by
/// field, strictly: the right JSON type (an integer is never a float or a
/// string), within its bounds, and no field the schema does not have. Each
/// problem is noted by its JSON path, and [finish] refuses the command with
/// all of them, so a client sees every mistake at once. A field read wrong
/// answers a placeholder (0, '', false), which is never used: [finish] throws
/// first.
///
/// A port of the backend's `App\Domain\Sync\PayloadReader`, with its answers
/// for the same input, PHP's view of JSON included: PHP decodes `[]` and `{}`
/// alike, and an object whose keys are `"0"`, `"1"`, … in order as a list, so
/// an empty list is read as an empty object, an empty object as an empty
/// list, and such an object as a list (`docs/plans/pos/notes-T4.md`, "Where
/// PHP and Dart differ").
final class PayloadReader {
  new _(this._data, this._path, this._problems);

  /// A reader of [value], which must be a JSON object, at [path] (`payload`,
  /// or '' for the envelope).
  factory of(Object? value, [String path = '']) =>
      PayloadReader._read(value, path, <String, String>{});

  factory _read(Object? value, String path, Map<String, String> problems) {
    final object = _asObject(value);
    if (object == null) {
      problems.putIfAbsent(
        path == '' ? '(root)' : path,
        () => 'must be an object',
      );
      return PayloadReader._(const {}, path, problems);
    }
    return PayloadReader._(object, path, problems);
  }

  /// A UUID in its canonical lowercase form.
  static final RegExp uuidPattern = RegExp(
    r'^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$',
  );

  /// A UUIDv7, as a device makes for its records and commands.
  static final RegExp uuid7Pattern = RegExp(
    r'^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
  );

  /// A calendar date, as a business date is sent.
  static final RegExp _datePattern = RegExp(r'^(\d{4})-(\d{2})-(\d{2})$');

  /// The most sen an amount may be.
  static const int maxSen = 1000000000;

  /// The largest 64-bit integer: PHP's `PHP_INT_MAX`.
  static const int maxInt = 9223372036854775807;

  final Map<String, Object?> _data;
  final String _path;

  /// Shared by a reader and the readers of its nested objects, in the order
  /// noted.
  final Map<String, String> _problems;
  final Set<String> _read = {};
  final List<PayloadReader> _children = [];

  /// Refuses the command with every problem noted, if any, here or in a
  /// nested object.
  void finish() {
    _noteUnknownFields();
    if (_problems.isNotEmpty) throw CommandRejected.malformed(_problems);
  }

  /// Whether the field is present and null, marking it read: for a nullable
  /// field, `reader.isNull('x') ? null : reader.string('x', 40)`. A missing
  /// field is not null: its read notes it.
  bool isNull(String key) {
    if (!_data.containsKey(key) || _data[key] != null) return false;
    _read.add(key);
    return true;
  }

  /// Whether the field is present (null counts as present).
  bool has(String key) => _data.containsKey(key);

  String uuid(String key) => _matching(key, uuidPattern, 'a UUID in lowercase');

  /// A UUIDv7, for the IDs a device makes.
  String uuid7(String key) =>
      _matching(key, uuid7Pattern, 'a UUIDv7 in lowercase');

  int integer(String key, int min, int max) {
    final value = _value(key);
    if (value is! int || value < min || value > max) {
      problem(key, 'must be an integer from $min to $max');
      return 0;
    }
    return value;
  }

  /// An amount in sen, zero or more.
  int sen(String key) => integer(key, 0, maxSen);

  /// A string of [minLength] to [maxLength] characters (Unicode code points,
  /// as PHP's `mb_strlen` counts them), of valid UTF-16.
  String string(String key, int maxLength, [int minLength = 0]) {
    final value = _value(key);
    final length = value is String && _isWellFormed(value)
        ? value.runes.length
        : -1;
    if (length < minLength || length > maxLength) {
      problem(
        key,
        minLength > 0
            ? 'must be a string of $minLength to $maxLength characters'
            : 'must be a string of at most $maxLength characters',
      );
      return '';
    }
    return value! as String;
  }

  bool boolean(String key) {
    final value = _value(key);
    if (value is! bool) {
      problem(key, 'must be true or false');
      return false;
    }
    return value;
  }

  /// One of [allowed] (string values); the first of them when it is not.
  String oneOf(String key, List<String> allowed) {
    final value = _value(key);
    if (value is! String || !allowed.contains(value)) {
      problem(key, 'must be one of: ${allowed.join(', ')}');
      return allowed.first;
    }
    return value;
  }

  /// A calendar date, `YYYY-MM-DD`, that exists (a business date: the
  /// outlet's day, which has no time or zone). The placeholder for a wrong
  /// one is `1970-01-01`.
  String date(String key) {
    final value = _value(key);
    final match = value is String ? _datePattern.firstMatch(value) : null;
    if (match == null ||
        !Time.isDate(
          int.parse(match.group(1)!),
          int.parse(match.group(2)!),
          int.parse(match.group(3)!),
        )) {
      problem(key, 'must be a date, as 2026-12-10');
      return '1970-01-01';
    }
    return value! as String;
  }

  /// An RFC 3339 time with its offset, as the device's clock gave it
  /// ([Time.tryParse]), in UTC.
  DateTime timestamp(String key) {
    final value = _value(key);
    final time = value is String ? Time.tryParse(value) : null;
    if (time == null) {
      problem(
        key,
        'must be an RFC 3339 time with an offset, as '
        '2026-12-10T14:31:05.120+08:00',
      );
      return DateTime.utc(1970);
    }
    return time;
  }

  /// A nested object; null when it is null and [nullable], or when it is
  /// missing or no object (a problem noted).
  PayloadReader? object(String key, {bool nullable = false}) {
    final value = _value(key);
    if (value == null && nullable && has(key)) return null;

    final object = _asObject(value);
    if (object == null) {
      problem(key, 'must be an object');
      return null;
    }
    return _child(object, _pathOf(key));
  }

  /// A nested object's fields as they are, for another reader to read later
  /// (an envelope's payload).
  Map<String, Object?> fields(String key) {
    final object = _asObject(_value(key));
    if (object == null) {
      problem(key, 'must be an object');
      return const {};
    }
    return object;
  }

  /// A list of objects, of [min] to [max] items.
  List<PayloadReader> objects(String key, int min, int max) {
    final items = _list(key, min, max);
    return [
      for (var index = 0; index < items.length; index++)
        _childOf(items[index], '${_pathOf(key)}.$index'),
    ];
  }

  /// A list of distinct UUIDv7s, of [min] to [max] items.
  List<String> uuid7s(String key, int min, int max) {
    final items = _list(key, min, max);
    final ids = <String>[];
    for (var index = 0; index < items.length; index++) {
      final item = items[index];
      final path = '${_pathOf(key)}.$index';
      if (item is! String || !uuid7Pattern.hasMatch(item)) {
        _problems[path] = 'must be a UUIDv7 in lowercase';
      } else if (ids.contains(item)) {
        _problems[path] = 'is listed twice';
      } else {
        ids.add(item);
      }
    }
    return ids;
  }

  /// Notes a problem the caller found with a field it read ([key] within
  /// this object). The first problem noted at a path is the one kept.
  void problem(String key, String message) =>
      _problems.putIfAbsent(_pathOf(key), () => message);

  PayloadReader _child(Map<String, Object?> value, String path) {
    final child = PayloadReader._(value, path, _problems);
    _children.add(child);
    return child;
  }

  PayloadReader _childOf(Object? value, String path) {
    final child = PayloadReader._read(value, path, _problems);
    _children.add(child);
    return child;
  }

  /// [value] as a JSON object, as PHP decodes one: an object that PHP does
  /// not read as a list, or an empty list. Null when it is no object.
  static Map<String, Object?>? _asObject(Object? value) {
    if (value is List<Object?> && value.isEmpty) return const {};
    if (value is Map<String, Object?> &&
        (value.isEmpty || _phpList(value) == null)) {
      return value;
    }
    return null;
  }

  /// [value] as a JSON list, as PHP decodes one: a list, or an object whose
  /// keys are `"0"`, `"1"`, … in order (PHP makes them integer keys, and the
  /// array a list). Null when it is no list.
  static List<Object?>? _asList(Object? value) => switch (value) {
    final List<Object?> list => list,
    final Map<String, Object?> map => _phpList(map),
    _ => null,
  };

  static List<Object?>? _phpList(Map<String, Object?> map) {
    var index = 0;
    for (final key in map.keys) {
      if (key != '$index') return null;
      index++;
    }
    return map.values.toList();
  }

  List<Object?> _list(String key, int min, int max) {
    final value = _asList(_value(key));
    if (value == null || value.length < min || value.length > max) {
      problem(key, 'must be a list of $min to $max items');
      return const [];
    }
    return value;
  }

  String _matching(String key, RegExp pattern, String what) {
    final value = _value(key);
    if (value is! String || !pattern.hasMatch(value)) {
      problem(key, 'must be $what');
      return '';
    }
    return value;
  }

  Object? _value(String key) {
    _read.add(key);
    if (!_data.containsKey(key)) {
      problem(key, 'is required');
      return null;
    }
    return _data[key];
  }

  /// Every field nobody read, here or in a nested object, is one the schema
  /// does not have.
  void _noteUnknownFields() {
    for (final key in _data.keys) {
      if (!_read.contains(key)) problem(key, 'is not a field of this object');
    }
    for (final child in _children) {
      child._noteUnknownFields();
    }
  }

  String _pathOf(String key) => _path == '' ? key : '$_path.$key';

  /// Whether [value] is valid UTF-16, as PHP's `mb_check_encoding` wants
  /// valid UTF-8: no lone surrogate. (PHP's `json_decode` refuses a lone
  /// surrogate before any reader sees it.)
  static bool _isWellFormed(String value) {
    for (var index = 0; index < value.length; index++) {
      final unit = value.codeUnitAt(index);
      if (unit >= 0xD800 && unit <= 0xDBFF) {
        if (index + 1 >= value.length) return false;
        final next = value.codeUnitAt(index + 1);
        if (next < 0xDC00 || next > 0xDFFF) return false;
        index++;
      } else if (unit >= 0xDC00 && unit <= 0xDFFF) {
        return false;
      }
    }
    return true;
  }
}
