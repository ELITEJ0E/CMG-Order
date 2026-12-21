import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/features/shell/ui/training_flows.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_form.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_view.dart';

/// The tax invoice's display text (slice T17 §5); the domain has none.
extension TaxInvoiceWords on AppLocalizations {
  /// The registration type's name on its segment.
  String taxInvoiceIdTypeName(BuyerIdType type) => switch (type) {
    BuyerIdType.brn => taxInvoiceTypeBusiness,
    BuyerIdType.nric => taxInvoiceTypeMyKad,
    BuyerIdType.passport => taxInvoiceTypePassport,
    BuyerIdType.army => taxInvoiceTypeMyTentera,
  };

  /// [field]'s label; the number's follows the registration [type].
  String taxInvoiceLabel(BuyerField field, BuyerIdType type) => switch (field) {
    BuyerField.name => taxInvoiceName,
    BuyerField.idValue => switch (type) {
      BuyerIdType.brn => taxInvoiceNumberBusiness,
      BuyerIdType.nric => taxInvoiceNumberMyKad,
      BuyerIdType.passport => taxInvoiceNumberPassport,
      BuyerIdType.army => taxInvoiceNumberMyTentera,
    },
    BuyerField.tin => taxInvoiceTin,
    BuyerField.sst => taxInvoiceSst,
    BuyerField.phone => taxInvoicePhone,
    BuyerField.email => taxInvoiceEmail,
    BuyerField.line1 => taxInvoiceAddress,
    BuyerField.line2 => taxInvoiceAddress2,
    BuyerField.postcode => taxInvoicePostcode,
    BuyerField.city => taxInvoiceCity,
    BuyerField.state => taxInvoiceState,
  };

  /// [field]'s placeholder.
  String taxInvoiceHint(BuyerField field, BuyerIdType type) => switch (field) {
    BuyerField.name => taxInvoiceNameHint,
    BuyerField.idValue => switch (type) {
      BuyerIdType.brn => taxInvoiceNumberBusinessHint,
      BuyerIdType.nric => taxInvoiceNumberMyKadHint,
      BuyerIdType.passport => taxInvoiceNumberPassportHint,
      BuyerIdType.army => taxInvoiceNumberMyTenteraHint,
    },
    BuyerField.tin => taxInvoiceTinHint,
    BuyerField.sst => taxInvoiceSstHint,
    BuyerField.phone => taxInvoicePhoneHint,
    BuyerField.email => taxInvoiceEmailHint,
    BuyerField.line1 => taxInvoiceAddressHint,
    BuyerField.line2 => taxInvoiceAddress2Hint,
    BuyerField.postcode => taxInvoicePostcodeHint,
    BuyerField.city => taxInvoiceCityHint,
    BuyerField.state => taxInvoiceStateChoose,
  };

  /// The words under [field] while [problem] stands (call 9).
  String taxInvoiceProblem(BuyerField field, BuyerProblem problem) =>
      switch (problem) {
        BuyerProblem.missing => switch (field) {
          BuyerField.name => taxInvoiceNameMissing,
          BuyerField.idValue => taxInvoiceNumberMissing,
          BuyerField.line1 => taxInvoiceAddressMissing,
          BuyerField.city => taxInvoiceCityMissing,
          // Only those four are required text.
          _ => taxInvoiceNameMissing,
        },
        BuyerProblem.tooLong => taxInvoiceTooLong,
        BuyerProblem.myKadDigits => taxInvoiceMyKadDigits,
        BuyerProblem.tin => taxInvoiceTinWrong,
        BuyerProblem.phone => taxInvoicePhoneWrong,
        BuyerProblem.email => taxInvoiceEmailWrong,
        BuyerProblem.postcode => taxInvoicePostcodeWrong,
        BuyerProblem.state => taxInvoiceStateChoose,
      };

  /// Why an invoice was not issued or not sent; a refusal in training says
  /// whether the till is still in it ([training]).
  String taxInvoiceReasonWords(
    TaxInvoiceReason reason, {
    required bool training,
  }) => switch (reason) {
    TaxInvoiceReason.consolidated => taxInvoiceReasonConsolidated,
    TaxInvoiceReason.generalPublic => taxInvoiceReasonGeneralPublic,
    TaxInvoiceReason.exists => taxInvoiceReasonExists,
    TaxInvoiceReason.cancelled => taxInvoiceReasonCancelled,
    TaxInvoiceReason.notOffered => taxInvoiceReasonNotOffered,
    TaxInvoiceReason.nothingLeft => taxInvoiceReasonNothingLeft,
    TaxInvoiceReason.training => trainingRefused(this, training: training),
    TaxInvoiceReason.general => taxInvoiceReasonGeneral,
  };
}

/// How a status line reads.
enum TaxInvoiceTone { muted, success, danger }

/// What the status sheet says of a [TaxInvoiceView] (slice T17 call 12).
extension TaxInvoiceStatusWords on AppLocalizations {
  /// The big line: the invoice's number once there is one, else the stage.
  String taxInvoiceHeadline(TaxInvoiceView view) => switch (view.stage) {
    TaxInvoiceStage.waiting ||
    TaxInvoiceStage.unpaid => taxInvoiceStageRequested,
    TaxInvoiceStage.declined ||
    TaxInvoiceStage.withdrawn => taxInvoiceNotIssued,
    TaxInvoiceStage.refused => taxInvoiceNotSent,
    _ => view.invoice?.number ?? taxInvoiceStageRequested,
  };

  /// The line under it, with its tone; null where the headline says it all.
  (String, TaxInvoiceTone)? taxInvoiceStageLine(
    TaxInvoiceView view, {
    required bool training,
  }) {
    String reason() => taxInvoiceReasonWords(
      view.reason ?? TaxInvoiceReason.general,
      training: training,
    );
    return switch (view.stage) {
      TaxInvoiceStage.waiting => (
        view.offline ? taxInvoiceWaitingConnection : taxInvoiceWaitingNumber,
        TaxInvoiceTone.muted,
      ),
      TaxInvoiceStage.unpaid => (taxInvoiceUnpaid, TaxInvoiceTone.muted),
      TaxInvoiceStage.issued => (taxInvoiceIssued, TaxInvoiceTone.muted),
      TaxInvoiceStage.stuck => (taxInvoiceIssued, TaxInvoiceTone.muted),
      TaxInvoiceStage.valid => (taxInvoiceValid, TaxInvoiceTone.success),
      TaxInvoiceStage.invalid => (taxInvoiceInvalid, TaxInvoiceTone.danger),
      TaxInvoiceStage.declined ||
      TaxInvoiceStage.withdrawn ||
      TaxInvoiceStage.refused => (reason(), TaxInvoiceTone.danger),
      TaxInvoiceStage.cancelled => (taxInvoiceCancelled, TaxInvoiceTone.danger),
      TaxInvoiceStage.credited => (taxInvoiceCredited, TaxInvoiceTone.muted),
    };
  }

  /// The kind of an older row.
  String taxInvoiceKindName(TaxInvoiceKind kind) => switch (kind) {
    TaxInvoiceKind.invoice => taxInvoiceSheetTitle,
    TaxInvoiceKind.refundNote => taxInvoiceRefundNote,
    TaxInvoiceKind.creditNote => taxInvoiceCreditNote,
  };
}
