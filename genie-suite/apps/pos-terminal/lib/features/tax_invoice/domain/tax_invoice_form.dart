import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';

/// A field of the tax invoice form (slice T17 call 9), in the form's order:
/// the first with a problem is the one scrolled to. The registration type
/// is chosen, never wrong, so it is not one.
enum BuyerField {
  name,
  idValue,
  tin,
  sst,
  phone,
  email,
  line1,
  line2,
  postcode,
  city,
  state,
}

/// What is wrong with a [BuyerField]: the form's words say it (T17b).
enum BuyerProblem {
  /// Empty where something is needed.
  missing,

  /// Over the field's limit (marked, never cut).
  tooLong,

  /// A MyKad number that is not 12 digits.
  myKadDigits,

  /// A TIN not of LHDN's shape: one or two letters, then 8 to 12 digits.
  tin,

  /// A phone that can't be made a full international number.
  phone,

  /// An email the command would refuse.
  email,

  /// A postcode that is not 5 digits.
  postcode,

  /// No state chosen.
  state,
}

/// Malaysia's states and federal territories with LHDN's state codes
/// (MyInvois SDK, "State Codes", checked 17 December 2026; 17, "Not
/// Applicable", is not offered). Names are place names: never translated.
enum MalaysianState {
  johor('01', 'Johor'),
  kedah('02', 'Kedah'),
  kelantan('03', 'Kelantan'),
  melaka('04', 'Melaka'),
  negeriSembilan('05', 'Negeri Sembilan'),
  pahang('06', 'Pahang'),
  pulauPinang('07', 'Pulau Pinang'),
  perak('08', 'Perak'),
  perlis('09', 'Perlis'),
  selangor('10', 'Selangor'),
  terengganu('11', 'Terengganu'),
  sabah('12', 'Sabah'),
  sarawak('13', 'Sarawak'),
  kualaLumpur('14', 'Kuala Lumpur'),
  labuan('15', 'Labuan'),
  putrajaya('16', 'Putrajaya');

  new(this.code, this.placeName);

  /// LHDN's two-digit code (`state_code`).
  final String code;

  /// As shown in the State list.
  final String placeName;
}

/// The tax invoice form as the cashier has typed it (T17 call 9): the text
/// of each field, the registration type and the state, and which fields have
/// been judged (left by the cashier, or all of them at Issue). Immutable: it
/// outlives its dialog while the manager approves, so Cancel there brings
/// back everything typed (call 7).
///
/// Personal data: [toString] names no value, and nothing here is logged.
@immutable
final class TaxInvoiceForm {
  const new({
    this.idType = BuyerIdType.brn,
    this.texts = const {},
    this.state,
    this.judged = const {},
  });

  /// What each text field holds as typed (none for [BuyerField.state]).
  final Map<BuyerField, String> texts;

  /// Business, MyKad, Passport or MyTentera; Business at the start.
  final BuyerIdType idType;

  final MalaysianState? state;

  /// The fields whose [problems] are shown.
  final Set<BuyerField> judged;

  /// The most each field takes, in code points as `TaxInvoiceBuyer.read`
  /// counts them.
  static const nameMax = 300;
  static const idValueMax = 30;
  static const sstMax = 35;
  static const lineMax = 150;
  static const cityMax = 50;

  static final RegExp _myKad = RegExp(r'^[0-9]{12}$');
  static final RegExp _postcode = RegExp(r'^[0-9]{5}$');
  static final RegExp _spacesAndDashes = RegExp(r'[\s-]');
  static final RegExp _phoneMarks = RegExp(r'[\s\-()]');

  /// The text of [field] as typed; empty for none.
  String text(BuyerField field) => texts[field] ?? '';

  TaxInvoiceForm withText(BuyerField field, String text) =>
      _copy(texts: {...texts, field: text});

  /// The form with [type] chosen; the number is judged again under it.
  TaxInvoiceForm withIdType(BuyerIdType type) => _copy(idType: type);

  TaxInvoiceForm withState(MalaysianState state) =>
      _copy(state: state, judged: {...judged, BuyerField.state});

  /// The form with [field] judged: the cashier has left it.
  TaxInvoiceForm judge(BuyerField field) =>
      judged.contains(field) ? this : _copy(judged: {...judged, field});

  /// The form with every field judged: Issue was pressed.
  TaxInvoiceForm judgeAll() => _copy(judged: BuyerField.values.toSet());

  TaxInvoiceForm _copy({
    Map<BuyerField, String>? texts,
    BuyerIdType? idType,
    MalaysianState? state,
    Set<BuyerField>? judged,
  }) => TaxInvoiceForm(
    texts: texts ?? this.texts,
    idType: idType ?? this.idType,
    state: state ?? this.state,
    judged: judged ?? this.judged,
  );

  /// Every field's problem, judged or not, in the form's order.
  Map<BuyerField, BuyerProblem> get problems => {
    for (final field in BuyerField.values) field: ?_problemOf(field),
  };

  /// The problems of the [judged] fields: what the form marks.
  Map<BuyerField, BuyerProblem> get shown => {
    for (final MapEntry(key: field, value: problem) in problems.entries)
      if (judged.contains(field)) field: problem,
  };

  /// The first field with a problem, in the form's order; null when none.
  BuyerField? get firstProblem => problems.keys.firstOrNull;

  /// Whether the email is empty: then the customer gets the invoice only by
  /// scanning its code (call 10).
  bool get withoutEmail => _trimmed(BuyerField.email).isEmpty;

  /// The buyer this form gives, every value as the command takes it; null
  /// while any field has a problem.
  TaxInvoiceBuyer? toBuyer() {
    if (problems.isNotEmpty) return null;
    final sst = _trimmed(BuyerField.sst);
    final email = _trimmed(BuyerField.email);
    final line2 = _trimmed(BuyerField.line2);
    return TaxInvoiceBuyer(
      name: _trimmed(BuyerField.name),
      tin: tinOf(text(BuyerField.tin)),
      idType: idType,
      idValue: _idValue,
      sstNo: sst.isEmpty ? null : sst,
      email: email.isEmpty ? null : email,
      phone: phoneOf(text(BuyerField.phone))!,
      address: TaxInvoiceAddress(
        line1: _trimmed(BuyerField.line1),
        line2: line2.isEmpty ? null : line2,
        line3: null,
        postcode: _trimmed(BuyerField.postcode),
        city: _trimmed(BuyerField.city),
        stateCode: state!.code,
      ),
    );
  }

  /// [typed] as a TIN: capitals, without spaces and dashes.
  static String tinOf(String typed) =>
      typed.toUpperCase().replaceAll(_spacesAndDashes, '');

  /// [typed] as a full international number (`+60…`), or null when it
  /// can't be one. Spaces, dashes and brackets go; `0…` and `60…` are
  /// Malaysia's, `+…` stays; anything else (a `1300` line) is refused.
  static String? phoneOf(String typed) {
    final digits = typed.replaceAll(_phoneMarks, '');
    final full = switch (digits) {
      final number when number.startsWith('+') => number,
      final number when number.startsWith('60') => '+$number',
      final number when number.startsWith('0') => '+6$number',
      _ => null,
    };
    return full != null && TaxInvoiceBuyer.phonePattern.hasMatch(full)
        ? full
        : null;
  }

  String _trimmed(BuyerField field) => text(field).trim();

  /// The registration number as sent: a MyKad's without spaces and dashes.
  String get _idValue {
    final typed = _trimmed(BuyerField.idValue);
    return idType == BuyerIdType.nric
        ? typed.replaceAll(_spacesAndDashes, '')
        : typed;
  }

  BuyerProblem? _problemOf(BuyerField field) => switch (field) {
    BuyerField.name => _required(field, nameMax),
    BuyerField.idValue => switch (_required(field, idValueMax)) {
      final problem? => problem,
      null when idType == BuyerIdType.nric && !_myKad.hasMatch(_idValue) =>
        BuyerProblem.myKadDigits,
      null => null,
    },
    BuyerField.tin =>
      TaxInvoiceBuyer.tinPattern.hasMatch(tinOf(text(field)))
          ? null
          : BuyerProblem.tin,
    BuyerField.sst => _optional(field, sstMax),
    BuyerField.phone =>
      phoneOf(text(field)) == null ? BuyerProblem.phone : null,
    BuyerField.email => switch (_trimmed(field)) {
      '' => null,
      final email =>
        ReceiptRequested.isEmail(email) ? null : BuyerProblem.email,
    },
    BuyerField.line1 => _required(field, lineMax),
    BuyerField.line2 => _optional(field, lineMax),
    BuyerField.postcode =>
      _postcode.hasMatch(_trimmed(field)) ? null : BuyerProblem.postcode,
    BuyerField.city => _required(field, cityMax),
    BuyerField.state => state == null ? BuyerProblem.state : null,
  };

  BuyerProblem? _required(BuyerField field, int max) {
    final value = _trimmed(field);
    if (value.isEmpty) return BuyerProblem.missing;
    return _fits(value, max) ? null : BuyerProblem.tooLong;
  }

  BuyerProblem? _optional(BuyerField field, int max) =>
      _fits(_trimmed(field), max) ? null : BuyerProblem.tooLong;

  /// Whether [value] is at most [max] code points of well-formed text (a
  /// lone surrogate the server would refuse counts as too long).
  static bool _fits(String value, int max) =>
      _wellFormed(value) && value.runes.length <= max;

  static bool _wellFormed(String value) {
    for (var i = 0; i < value.length; i++) {
      final unit = value.codeUnitAt(i);
      if (unit >= 0xD800 && unit <= 0xDBFF) {
        if (i + 1 >= value.length) return false;
        final next = value.codeUnitAt(i + 1);
        if (next < 0xDC00 || next > 0xDFFF) return false;
        i++;
      } else if (unit >= 0xDC00 && unit <= 0xDFFF) {
        return false;
      }
    }
    return true;
  }

  @override
  String toString() {
    final wrong = [for (final field in problems.keys) field.name];
    return 'TaxInvoiceForm(${idType.value}, problems: ${wrong.join(', ')})';
  }
}
