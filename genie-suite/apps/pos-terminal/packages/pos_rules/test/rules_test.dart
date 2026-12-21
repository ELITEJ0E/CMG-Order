import 'package:pos_rules/pos_rules.dart';
import 'package:pos_rules/src/order/line.dart' show phpTrim;
import 'package:test/test.dart';

/// What the shared cases do not cover: the places Dart and PHP differ, and
/// the API's own pieces.
void main() {
  Line line({
    String note = '',
    List<SelectedOption> options = const [],
    LineStatus status = LineStatus.unsent,
  }) => Line(
    id: 'l',
    itemId: 'COM-002',
    categoryId: 'combos',
    unitPrice: const Money.sen(2580),
    quantity: 1,
    note: note,
    options: options,
    status: status,
  );

  group('a note compares trimmed as PHP trims, in any case', () {
    test("trims PHP's characters: space, tab, newlines, NUL, vertical tab", () {
      expect(phpTrim(' \t\n\r\x00\x0Bno onions \t\n\r\x00\x0B'), 'no onions');
      expect(phpTrim('   '), '');
      expect(phpTrim(''), '');
    });

    test('keeps the Unicode spaces PHP keeps (Dart would trim them)', () {
      expect(phpTrim(' no onions　'), ' no onions　');
      expect(
        line(note: 'no onions ').canMergeWith(line(note: 'no onions')),
        isFalse,
      );
    });

    test('compares the ASCII letters in any case, other letters as typed', () {
      expect(
        line(note: '  Sans Oignons, CAFé ')
            .canMergeWith(line(note: 'sans oignons, café')),
        isTrue,
      );
      expect(line(note: 'CAFÉ').canMergeWith(line(note: 'café')), isFalse);
    });
  });

  test('merges the same options in any order, repeats added', () {
    final a = line(
      options: [
        SelectedOption(groupId: 'MOD-008', optionId: 'BBQ Sauce', quantity: 2),
        SelectedOption(groupId: 'MOD-003', optionId: 'Regular Fries'),
      ],
    );
    final b = line(
      options: [
        SelectedOption(groupId: 'MOD-003', optionId: 'Regular Fries'),
        SelectedOption(groupId: 'MOD-008', optionId: 'BBQ Sauce'),
        SelectedOption(groupId: 'MOD-008', optionId: 'BBQ Sauce'),
      ],
    );

    expect(a.canMergeWith(b), isTrue);
    expect(LineMergeKey.of(a), LineMergeKey.of(b));
    expect(LineMergeKey.of(line(status: LineStatus.sent)), isNull);
  });

  test('moves a line through its states', () {
    final sent = line().transitionTo(LineStatus.sent);

    expect(sent.status, LineStatus.sent);
    expect(
      () => sent.transitionTo(LineStatus.unsent),
      throwsA(isA<IllegalTransition>()),
    );
  });

  test('refuses a negative price or a quantity below 1 on a line', () {
    expect(
      () => Line(
        id: 'l',
        itemId: 'i',
        categoryId: 'c',
        unitPrice: const Money.sen(-1),
        quantity: 0,
      ),
      throwsA(isA<InvalidAmount>()),
    );
    expect(
      () => Line(
        id: 'l',
        itemId: 'i',
        categoryId: 'c',
        unitPrice: Money.zero,
        quantity: 0,
      ),
      throwsA(isA<InvalidQuantity>()),
    );
  });

  test('refuses a negative discount amount or cap', () {
    expect(
      () => Discount.billAmount('d', const Money.sen(-1)),
      throwsA(isA<InvalidAmount>()),
    );
    expect(
      () => Discount.billPercentage(
        'd',
        Rate.basisPoints(1000),
        cap: const Money.sen(-1),
      ),
      throwsA(isA<InvalidAmount>()),
    );
  });

  test('prices a valid selection only, then refuses a negative item price', () {
    final groups = [
      ModifierGroup(
        id: 'g',
        min: 0,
        max: 1,
        isRequired: false,
        options: [ModifierOption(id: 'o', price: const Money.sen(100))],
      ),
    ];

    expect(
      () => ModifierSelection().unitPrice(const Money.sen(-1), groups),
      throwsA(isA<InvalidAmount>()),
    );
    expect(
      () => ModifierOption(id: 'o', price: const Money.sen(-1)),
      throwsA(isA<InvalidAmount>()),
    );
  });

  test('looks up enums by their wire values', () {
    expect(
      OrderStatus.values.byValue('partially_refunded'),
      OrderStatus.partiallyRefunded,
    );
    expect(OrderType.values.byValue('dine_in'), OrderType.dineIn);
    expect(OrderStatus.values.tryByValue('lost'), isNull);
    expect(() => OrderStatus.values.byValue('lost'), throwsArgumentError);
  });

  test('knows the final orders and the charged lines', () {
    expect(OrderStatus.values.where((status) => status.isFinal), [
      OrderStatus.cancelled,
      OrderStatus.voided,
      OrderStatus.refunded,
      OrderStatus.merged,
    ]);
    expect(LineStatus.values.where((status) => !status.isCharged), [
      LineStatus.voided,
    ]);
  });

  test('gives every violation a code a switch can name', () {
    String describe(RuleViolation violation) => switch (violation) {
      InvalidSplit(:final error) => 'split ${error.value}',
      InvalidPin(:final error) => 'pin ${error.value}',
      InvalidModifierSelection(:final violations) =>
        'options ${violations.length}',
      _ => violation.code,
    };

    expect(describe(InvalidPin(PinError.sequential)), 'pin pin_sequential');
    expect(
      describe(const InvalidSplit(SplitError.emptyCheck, 'x')),
      'split empty_check',
    );
    expect(describe(DiscountAppliedTwice('d')), 'discount_applied_twice');
  });

  group('checks a PIN against its hash as a device does offline', () {
    const hash =
        r'$2b$10$kFpem4zWiQtdQD71q82rxuWev1pqk5zzuzgCCwtUG5g4x0ElLoVVe';

    test('matches nothing against a hash that is not bcrypt', () {
      for (final bad in [
        '',
        'not a hash',
        hash.substring(0, 59),
        hash.replaceFirst(r'$2b$10$', r'$2x$10$'),
        hash.replaceFirst(r'$2b$10$', r'$2b$03$'),
        hash.replaceFirst(r'$2b$10$', r'$2b$32$'),
        r'$argon2id$v=19$m=65536,t=4,p=1$c29tZXNhbHQ$aGFzaA',
      ]) {
        expect(PinHash.check('482915', bad), isFalse, reason: bad);
      }
    });

    test(r'reads the $2y$ and $2a$ forms of the same hash too', () {
      expect(
        PinHash.check('482915', hash.replaceFirst(r'$2b$', r'$2y$')),
        isTrue,
      );
      expect(
        PinHash.check('482915', hash.replaceFirst(r'$2b$', r'$2a$')),
        isTrue,
      );
    });

    test('refuses anything typed that is not six digits, without hashing', () {
      expect(PinHash.check('482915\u0000', hash), isFalse);
      expect(PinHash.check('482915${'0' * 80}', hash), isFalse);
    });

    test('takes a moment, not seconds', () {
      final watch = Stopwatch()..start();
      expect(PinHash.check('482915', hash), isTrue);
      // Logged for the notes; T3 checks off the UI isolate whatever it is.
      printOnFailure('One check took ${watch.elapsedMilliseconds} ms.');
      expect(watch.elapsed, lessThan(const Duration(seconds: 2)));
    });
  });

  test('never shows the digits of a PIN', () {
    expect(Pin.parse('482915').toString(), isNot(contains('482915')));
  });
}
