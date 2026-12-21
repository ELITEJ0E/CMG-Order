part of 'documents.dart';

/// A full tax invoice, or a refund note or credit note against one (B14a,
/// B14c), as the change feed carries it to every device of the outlet
/// (record type `tax_invoice`,
/// `resources/contracts/sync/tax-invoice.schema.json`): the server's state of
/// what an order's `TaxInvoiceRequested` asked for and what follows from it,
/// sent when it is requested, issued, declined, and at each change of its
/// LHDN status. An order may have several (a re-issued invoice is a new
/// record under the same `order_id`): [current] picks the one to show.
///
/// The server's record alone: no reducer answers it and the device never
/// makes one, so it is no [RecordDocument] (it has no revision or flags). It
/// never holds the buyer. Read leniently as the other documents: a member
/// this app does not know is ignored; a [FormatException] for one missing or
/// of another JSON type, or a kind or status it cannot read.
@immutable
final class TaxInvoiceDocument {
  const new({
    required this.id,
    required this.orderId,
    required this.kind,
    required this.refundId,
    required this.number,
    required this.status,
    required this.total,
    required this.issuedAt,
    required this.validatedAt,
    required this.validationUrl,
    required this.viewUrl,
    required this.problem,
  });

  /// A tax invoice from its document; a [FormatException] when it is not
  /// one.
  factory fromJson(Object? json) {
    final invoice = _JsonReader.of(json, feedType);
    return TaxInvoiceDocument(
      id: invoice.string('id'),
      orderId: invoice.string('order_id'),
      kind: invoice.value('kind', TaxInvoiceKind.values),
      refundId: invoice.stringOrNull('refund_id'),
      number: invoice.stringOrNull('number'),
      status: invoice.value('status', TaxInvoiceStatus.values),
      total: invoice.money('total'),
      issuedAt: invoice.timeOrNull('issued_at'),
      validatedAt: invoice.timeOrNull('validated_at'),
      validationUrl: invoice.stringOrNull('validation_url'),
      viewUrl: invoice.stringOrNull('view_url'),
      problem: switch (invoice.objectOrNull('problem')) {
        final problem? => TaxInvoiceProblem._read(problem),
        null => null,
      },
    );
  }

  /// The change feed's `type` for it.
  static const String feedType = 'tax_invoice';

  /// Of one order's [documents] (oldest received first), the invoice to
  /// show: the newest that is neither cancelled nor credited, or null when
  /// none is. One that stands (issued, submitted, valid or invalid) comes
  /// before one that does not (requested, declined or withdrawn: a till's
  /// request declined because a re-issued invoice exists, `invoice_exists`,
  /// shows the re-issued one); then the later issued; then the later
  /// received.
  static TaxInvoiceDocument? current(Iterable<TaxInvoiceDocument> documents) {
    final all = documents.toList();
    final creditNotes = [
      for (final document in all)
        if (document.kind == TaxInvoiceKind.creditNote &&
            document.status.stands)
          ?document.issuedAt,
    ];

    // A credit note is raised against the invoice standing at the time, and
    // an order is re-issued only once none stands: an invoice issued before
    // a standing credit note of its order is the one it credits.
    bool credited(TaxInvoiceDocument invoice) => switch (invoice.issuedAt) {
      final issued? => creditNotes.any((note) => !note.isBefore(issued)),
      null => false,
    };

    TaxInvoiceDocument? best;
    for (final document in all) {
      if (document.kind != TaxInvoiceKind.invoice ||
          document.status == TaxInvoiceStatus.cancelled ||
          credited(document)) {
        continue;
      }
      if (best == null || !_newer(best, document)) best = document;
    }
    return best;
  }

  /// Whether [a] comes before [b] for [current], [b] received later.
  static bool _newer(TaxInvoiceDocument a, TaxInvoiceDocument b) {
    if (a.status.stands != b.status.stands) return a.status.stands;
    return switch ((a.issuedAt, b.issuedAt)) {
      (final x?, final y?) => x.isAfter(y),
      (_?, null) => true,
      _ => false,
    };
  }

  /// A till's invoice's is the device's (its order's [OrderTaxInvoice.id]);
  /// a re-issued invoice's and a note's are the server's.
  final String id;
  final String orderId;
  final TaxInvoiceKind kind;

  /// A refund note's refund; null for an invoice.
  final String? refundId;

  /// `INV-2026-00418`, `RN-…`, `CN-…`: the supplier's series, made by the
  /// server at issue; null while requested on an unsold order, withdrawn
  /// before, or declined.
  final String? number;
  final TaxInvoiceStatus status;

  /// What it is for, tax included: the order's bill total or the refund's;
  /// zero while requested.
  final Money total;
  final DateTime? issuedAt;
  final DateTime? validatedAt;

  /// LHDN's validation link (the QR's content) once valid.
  final String? validationUrl;

  /// The buyer's copy (`GET /i/{token}`) once issued.
  final String? viewUrl;

  /// Why it is invalid, stuck or declined (LHDN's error codes and property
  /// paths, or the POS's code); null otherwise.
  final TaxInvoiceProblem? problem;

  Map<String, Object?> toJson() => {
    'id': id,
    'order_id': orderId,
    'kind': kind.value,
    'refund_id': refundId,
    'number': number,
    'status': status.value,
    'total': total.sen,
    'issued_at': Time.formatNullable(issuedAt),
    'validated_at': Time.formatNullable(validatedAt),
    'validation_url': validationUrl,
    'view_url': viewUrl,
    'problem': problem?.toJson(),
  };
}

/// What a [TaxInvoiceDocument] is for.
enum TaxInvoiceKind implements ValueEnum {
  /// The order as sold.
  invoice('invoice'),

  /// One refund of an invoiced order (money paid back).
  refundNote('refund_note'),

  /// What an invoice still stood for when the Back Office corrected it after
  /// 72 hours (B14c): the invoice is credited.
  creditNote('credit_note');

  new(this.value);

  @override
  final String value;
}

/// Where a [TaxInvoiceDocument] stands: requested (its order not sold yet),
/// issued (numbered, queued for LHDN), submitted (LHDN took it), then valid
/// or invalid (a manager corrects it in the Back Office, and it goes back to
/// issued under the same number); withdrawn when its order was cancelled or
/// voided before issue; cancelled at LHDN by the Back Office (B14c);
/// declined, never numbered, when the sale is already in the outlet's
/// consolidated e-invoice or a general-public invoice, or has a re-issued
/// invoice (B14c: [TaxInvoiceDocument.problem]'s code says which).
enum TaxInvoiceStatus implements ValueEnum {
  requested('requested'),
  issued('issued'),
  submitted('submitted'),
  valid('valid'),
  invalid('invalid'),
  cancelled('cancelled'),
  withdrawn('withdrawn'),
  declined('declined');

  new(this.value);

  @override
  final String value;

  /// Whether a document in it stands for the order: issued, submitted, valid,
  /// or invalid (being corrected, still the order's). The backend's
  /// `TaxInvoice::scopeLive()` statuses.
  bool get stands => switch (this) {
    issued || submitted || valid || invalid => true,
    requested || cancelled || withdrawn || declined => false,
  };
}

/// Why a tax invoice is invalid, stuck or declined: LHDN's error code, or the
/// POS's (`not_submitted`, `not_validated`, `not_authorised`; `cancel_refused`,
/// `cancel_window_passed`; declined: `already_consolidated`,
/// `general_public_invoice_issued`, `invoice_exists`, with no errors), and the
/// properties it names. Never a value.
@immutable
final class TaxInvoiceProblem {
  new({required this.code, required List<TaxInvoiceError> errors})
    : errors = List.unmodifiable(errors);

  factory _read(_JsonReader problem) => TaxInvoiceProblem(
    code: problem.string('code'),
    errors: [
      for (final error in problem.objects('errors'))
        TaxInvoiceError(
          code: error.stringOrNull('code'),
          target: error.stringOrNull('target'),
        ),
    ],
  );

  final String code;
  final List<TaxInvoiceError> errors;

  Map<String, Object?> toJson() => {
    'code': code,
    'errors': [for (final error in errors) error.toJson()],
  };
}

/// One of LHDN's errors on a tax invoice: its code and the property it names.
@immutable
final class TaxInvoiceError {
  const new({required this.code, required this.target});

  final String? code;
  final String? target;

  Map<String, Object?> toJson() => {'code': code, 'target': target};
}
