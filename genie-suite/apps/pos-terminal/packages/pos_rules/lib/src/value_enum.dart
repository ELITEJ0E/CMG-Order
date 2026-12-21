/// An enum with a stable wire value: the string the backend's PHP enum is
/// backed by, which the APIs and the shared rule cases use
/// (`partially_refunded` for `OrderStatus.partiallyRefunded`).
abstract interface class ValueEnum implements Enum {
  /// The value on the wire.
  String get value;
}

/// Looks up an enum by its wire value, as PHP's `from` and `tryFrom` do.
extension ValueEnums<T extends ValueEnum> on List<T> {
  /// The member whose [ValueEnum.value] is [value]; an [ArgumentError] when
  /// there is none.
  T byValue(String value) =>
      tryByValue(value) ??
      (throw ArgumentError.value(value, 'value', 'No such value'));

  /// The member whose [ValueEnum.value] is [value], or null.
  T? tryByValue(String value) {
    for (final member in this) {
      if (member.value == value) return member;
    }
    return null;
  }
}
