import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_form.dart';

import '../../helpers/tax_invoices.dart';

void main() {
  /// [form] with [field] holding [text].
  TaxInvoiceForm typed(BuyerField field, String text, [TaxInvoiceForm? form]) =>
      (form ?? madeUpForm()).withText(field, text);

  BuyerProblem? problemOf(TaxInvoiceForm form, BuyerField field) =>
      form.problems[field];

  /// The command [buyer] makes, read back as the server reads it: throws a
  /// [CommandRejected] for any problem.
  TaxInvoiceBuyer readBack(TaxInvoiceBuyer buyer) =>
      TaxInvoiceRequested.fromPayload({
        'order_id': '019b0a1e-0000-7000-8000-000000000001',
        'tax_invoice_id': '019b0a1e-0000-7000-8000-000000000002',
        'buyer': buyer.toJson(),
      }).buyer!;

  test('a whole form gives a buyer, trimmed, empty optionals as null', () {
    final form = madeUpForm()
        .withText(BuyerField.name, '  Kedai Zarith Sdn Bhd ')
        .withText(BuyerField.sst, '  ')
        .withText(BuyerField.email, '')
        .withText(BuyerField.line2, ' ');
    expect(form.problems, isEmpty);
    final buyer = form.toBuyer()!;
    expect(buyer.name, 'Kedai Zarith Sdn Bhd');
    expect(buyer.sstNo, isNull);
    expect(buyer.email, isNull);
    expect(buyer.address.line2, isNull);
    expect(buyer.address.line3, isNull);
    expect(buyer.address.countryCode, 'MYS');
    expect(buyer.address.stateCode, '10');
    expect(form.withoutEmail, isTrue);
  });

  test('an empty form: every field but the optional ones is wrong', () {
    const form = TaxInvoiceForm();
    expect(form.problems, {
      BuyerField.name: BuyerProblem.missing,
      BuyerField.idValue: BuyerProblem.missing,
      BuyerField.tin: BuyerProblem.tin,
      BuyerField.phone: BuyerProblem.phone,
      BuyerField.line1: BuyerProblem.missing,
      BuyerField.postcode: BuyerProblem.postcode,
      BuyerField.city: BuyerProblem.missing,
      BuyerField.state: BuyerProblem.state,
    });
    expect(form.firstProblem, BuyerField.name);
    expect(form.toBuyer(), isNull);
    expect(form.idType, BuyerIdType.brn);
  });

  test('only judged fields are shown; Issue judges them all', () {
    final form = const TaxInvoiceForm().judge(BuyerField.tin);
    expect(form.shown, {BuyerField.tin: BuyerProblem.tin});
    expect(form.judgeAll().shown, form.problems);
    final chosen = form.withState(MalaysianState.sabah);
    expect(chosen.judged, contains(BuyerField.state));
    expect(chosen.shown, isNot(contains(BuyerField.state)));
  });

  group('limits, counted in code points', () {
    for (final (field, max) in [
      (BuyerField.name, TaxInvoiceForm.nameMax),
      (BuyerField.idValue, TaxInvoiceForm.idValueMax),
      (BuyerField.line1, TaxInvoiceForm.lineMax),
      (BuyerField.city, TaxInvoiceForm.cityMax),
      (BuyerField.sst, TaxInvoiceForm.sstMax),
      (BuyerField.line2, TaxInvoiceForm.lineMax),
    ]) {
      test('${field.name}: $max fits, ${max + 1} is too long, not cut', () {
        // An emoji is two UTF-16 units and one code point, as the server
        // counts it.
        final atLimit = typed(field, '😀' * max);
        expect(problemOf(atLimit, field), isNull);
        expect(atLimit.toBuyer(), isNotNull);
        final over = typed(field, 'a' * (max + 1));
        expect(problemOf(over, field), BuyerProblem.tooLong);
        expect(over.text(field), hasLength(max + 1));
      });
    }

    test('a lone surrogate is refused as too long', () {
      expect(
        problemOf(typed(BuyerField.name, 'Kedai \uD800'), BuyerField.name),
        BuyerProblem.tooLong,
      );
    });

    test('blank text is missing', () {
      for (final field in [
        BuyerField.name,
        BuyerField.idValue,
        BuyerField.line1,
        BuyerField.city,
      ]) {
        expect(problemOf(typed(field, '   '), field), BuyerProblem.missing);
      }
    });
  });

  group('registration number', () {
    TaxInvoiceForm myKad(String number) => madeUpForm()
        .withIdType(BuyerIdType.nric)
        .withText(BuyerField.idValue, number);

    test('a MyKad loses spaces and dashes, then has 12 digits', () {
      expect(myKad('900101-14-5678').toBuyer()!.idValue, '900101145678');
      expect(myKad(' 900101 14 5678 ').toBuyer()!.idValue, '900101145678');
      for (final wrong in ['90010114567', '9001011456789', '900101-14-567A']) {
        expect(
          problemOf(myKad(wrong), BuyerField.idValue),
          BuyerProblem.myKadDigits,
          reason: wrong,
        );
      }
      expect(problemOf(myKad(''), BuyerField.idValue), BuyerProblem.missing);
    });

    test('a passport, a MyTentera and a business number are sent as typed, '
        'trimmed', () {
      for (final type in [
        BuyerIdType.passport,
        BuyerIdType.army,
        BuyerIdType.brn,
      ]) {
        final form = madeUpForm()
            .withIdType(type)
            .withText(BuyerField.idValue, ' A-1234 567 ');
        expect(form.toBuyer()!.idValue, 'A-1234 567', reason: type.name);
        expect(form.toBuyer()!.idType, type);
      }
    });
  });

  group('TIN', () {
    test('capitals, spaces and dashes out, then LHDN shape', () {
      expect(
        typed(BuyerField.tin, 'c2088-001 2345').toBuyer()!.tin,
        'C20880012345',
      );
      expect(typed(BuyerField.tin, 'ig 12345678').toBuyer()!.tin, 'IG12345678');
      for (final wrong in [
        '12345678',
        'ABC12345678',
        'C1234567',
        'C1234567890123',
        'C12345678X',
      ]) {
        expect(
          problemOf(typed(BuyerField.tin, wrong), BuyerField.tin),
          BuyerProblem.tin,
          reason: wrong,
        );
      }
    });
  });

  group('phone', () {
    for (final (typedPhone, sent) in [
      ('03-2282 3456', '+60322823456'),
      ('012-345 6789', '+60123456789'),
      ('(03) 2282-3456', '+60322823456'),
      ('+65 6123 4567', '+6561234567'),
      ('60123456789', '+60123456789'),
    ]) {
      test('$typedPhone is sent as $sent', () {
        expect(TaxInvoiceForm.phoneOf(typedPhone), sent);
        expect(typed(BuyerField.phone, typedPhone).toBuyer()!.phone, sent);
      });
    }

    for (final wrong in ['1300 88 1234', '123456789', '+0123456789', '0123']) {
      test('$wrong is refused', () {
        expect(TaxInvoiceForm.phoneOf(wrong), isNull);
        expect(
          problemOf(typed(BuyerField.phone, wrong), BuyerField.phone),
          BuyerProblem.phone,
        );
      });
    }
  });

  test('email: empty is none, a wrong one is marked', () {
    expect(typed(BuyerField.email, ' ').toBuyer()!.email, isNull);
    expect(typed(BuyerField.email, ' a@b.my ').toBuyer()!.email, 'a@b.my');
    for (final wrong in ['notanemail', 'a@b', '@b.my', 'a b@c.my']) {
      expect(
        problemOf(typed(BuyerField.email, wrong), BuyerField.email),
        BuyerProblem.email,
        reason: wrong,
      );
    }
    expect(
      problemOf(typed(BuyerField.email, '${'a' * 250}@b.my'), BuyerField.email),
      BuyerProblem.email,
    );
  });

  test('postcode: 5 digits', () {
    expect(
      typed(BuyerField.postcode, ' 50450 ').toBuyer()!.address.postcode,
      '50450',
    );
    for (final wrong in ['5045', '504501', '5O450', '']) {
      expect(
        problemOf(typed(BuyerField.postcode, wrong), BuyerField.postcode),
        BuyerProblem.postcode,
        reason: wrong,
      );
    }
  });

  test("the 16 states with LHDN's codes, in code order; 17 isn't one", () {
    expect(
      [for (final state in MalaysianState.values) state.code],
      [for (var code = 1; code <= 16; code++) code.toString().padLeft(2, '0')],
    );
    expect(MalaysianState.pulauPinang.placeName, 'Pulau Pinang');
    expect(MalaysianState.putrajaya.code, '16');
  });

  test('toString names no value', () {
    final form = madeUpForm();
    final said = form.toString();
    for (final value in madeUpValues) {
      expect(said, isNot(contains(value)));
    }
    expect(form.toBuyer().toString(), isNot(contains(madeUpValues.first)));
  });

  group('guard: every form that gives a buyer passes the command', () {
    final forms = <String, TaxInvoiceForm>{
      'the made-up buyer': madeUpForm(),
      'every limit': madeUpForm()
          .withText(BuyerField.name, '名' * TaxInvoiceForm.nameMax)
          .withText(BuyerField.idValue, 'X' * TaxInvoiceForm.idValueMax)
          .withText(BuyerField.sst, 'S' * TaxInvoiceForm.sstMax)
          .withText(BuyerField.line1, 'l' * TaxInvoiceForm.lineMax)
          .withText(BuyerField.line2, 'm' * TaxInvoiceForm.lineMax)
          .withText(BuyerField.city, 'c' * TaxInvoiceForm.cityMax)
          .withText(BuyerField.tin, 'AB123456789012')
          .withText(BuyerField.phone, '+601234567890123'),
      'the least': madeUpForm()
          .withText(BuyerField.name, 'K')
          .withText(BuyerField.idValue, '1')
          .withText(BuyerField.tin, 'C12345678')
          .withText(BuyerField.sst, '')
          .withText(BuyerField.email, '')
          .withText(BuyerField.line2, '')
          .withText(BuyerField.city, 'Ipoh'),
      'a MyKad': madeUpForm()
          .withIdType(BuyerIdType.nric)
          .withText(BuyerField.idValue, '900101-14-5678'),
      'a foreign phone': madeUpForm().withText(
        BuyerField.phone,
        '+65 6123 4567',
      ),
      for (final state in MalaysianState.values)
        state.placeName: madeUpForm().withState(state),
      for (final type in BuyerIdType.values)
        type.value: madeUpForm()
            .withIdType(type)
            .withText(BuyerField.idValue, '900101145678'),
    };
    for (final MapEntry(key: name, value: form) in forms.entries) {
      test(name, () {
        final buyer = form.toBuyer();
        expect(buyer, isNotNull);
        expect(readBack(buyer!).toJson(), buyer.toJson());
      });
    }
  });
}
