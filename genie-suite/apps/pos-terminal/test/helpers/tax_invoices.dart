import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_form.dart';

/// A buyer of made-up values, each one found nowhere else in the app, so a
/// search of the store, a log or a toast for any of them finds this buyer
/// alone (the privacy guard, T17).
const madeUpName = 'Zarqwyn Trading Sdn Bhd';
const madeUpIdValue = '202301099871';
const madeUpTin = 'C27718830411';
const madeUpSst = 'W10-9911-77000042';
const madeUpPhone = '03-7781 9902';
const madeUpPhoneSent = '+60377819902';
const madeUpEmail = 'zarqwyn.ap@example.test';
const madeUpLine1 = '17 Jalan Qwertyuiop';
const madeUpLine2 = 'Aras 9, Menara Zarqwyn';
const madeUpPostcode = '47301';
const madeUpCity = 'Petaling Qwyn';

/// Every made-up value as it would be stored or sent.
const List<String> madeUpValues = [
  madeUpName,
  madeUpIdValue,
  madeUpTin,
  madeUpSst,
  madeUpPhoneSent,
  madeUpEmail,
  madeUpLine1,
  madeUpLine2,
  madeUpPostcode,
  madeUpCity,
];

/// The tax invoice form filled with the made-up buyer, a business in
/// Selangor: nothing wrong.
TaxInvoiceForm madeUpForm() => const TaxInvoiceForm()
    .withText(BuyerField.name, madeUpName)
    .withText(BuyerField.idValue, madeUpIdValue)
    .withText(BuyerField.tin, madeUpTin)
    .withText(BuyerField.sst, madeUpSst)
    .withText(BuyerField.phone, madeUpPhone)
    .withText(BuyerField.email, madeUpEmail)
    .withText(BuyerField.line1, madeUpLine1)
    .withText(BuyerField.line2, madeUpLine2)
    .withText(BuyerField.postcode, madeUpPostcode)
    .withText(BuyerField.city, madeUpCity)
    .withState(MalaysianState.selangor);

/// The made-up buyer as the command carries it.
TaxInvoiceBuyer madeUpBuyer() => madeUpForm().toBuyer()!;
