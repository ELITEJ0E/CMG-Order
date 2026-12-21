import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/members/domain/my_phone.dart';

void main() {
  String typed(String keys) => keys.split('').fold('', MyPhone.press);

  group('typing', () {
    test('drops the leading 0 of a local number', () {
      expect(typed('0123456789'), '123456789');
      expect(typed('00'), '');
      expect(typed('100'), '100');
    });

    test('takes ten digits, and ignores an eleventh', () {
      expect(typed('1123456789'), '1123456789');
      expect(typed('11234567890'), '1123456789');
      expect(typed('011234567890'), '1123456789');
    });

    test('takes a tenth digit of any number, for it to be refused', () {
      // Left out, the rest would read as another customer's number.
      expect(typed('01712345678'), '1712345678');
      expect(MyPhone.isMobile(typed('01712345678')), isFalse);
    });

    test('backspace takes the last digit, and nothing from none', () {
      expect(MyPhone.backspace('123'), '12');
      expect(MyPhone.backspace(''), '');
    });
  });

  group('grouping', () {
    for (final (digits, shown) in const [
      ('', ''),
      ('1', '1'),
      ('12', '12'),
      ('123', '12 3'),
      ('12345', '12 345'),
      ('123456', '12 345 6'),
      ('123456789', '12 345 6789'),
      // An 11-number from its second digit, so it doesn't jump at the tenth.
      ('11234', '11 234'),
      ('112345', '11 2345'),
      ('1123456789', '11 2345 6789'),
      ('1523456789', '15 2345 6789'),
      ('152345', '15 2345'),
      ('1223456789', '12 2345 6789'),
    ]) {
      test('"$digits" reads "$shown"', () {
        expect(MyPhone.format(digits), shown);
      });
    }
  });

  test('a number is complete from nine digits, an 11 or 15 from ten', () {
    expect(MyPhone.isComplete('12345678'), isFalse);
    expect(MyPhone.isComplete('123456789'), isTrue);
    for (final prefix in ['11', '15']) {
      expect(MyPhone.isComplete('${prefix}2345678'), isFalse);
      expect(MyPhone.isComplete('${prefix}23456789'), isTrue);
    }
  });

  test('11 and 15 numbers have ten digits, every other prefix nine', () {
    for (var third = 0; third <= 9; third++) {
      final ten = third == 1 || third == 5;
      expect(MyPhone.isMobile('1${third}2345678'), !ten, reason: '01$third');
      expect(MyPhone.isMobile('1${third}23456789'), ten, reason: '01$third');
    }
  });

  test('only a mobile prefix is taken: a landline is not', () {
    expect(MyPhone.isMobile('123456789'), isTrue);
    expect(MyPhone.isMobile('1123456789'), isTrue);
    expect(MyPhone.isMobile('323456789'), isFalse);
    expect(MyPhone.isMobile('601234567'), isFalse);
    expect(MyPhone.isMobile('12345678'), isFalse);
  });

  test('it is sent as E.164', () {
    expect(MyPhone.e164(typed('0123456789')), '+60123456789');
  });
}
