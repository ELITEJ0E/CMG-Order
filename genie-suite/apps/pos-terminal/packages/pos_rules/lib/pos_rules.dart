/// The POS's money and order rules: a pure Dart copy of the backend's
/// `apps/pos/app/Domain` that passes the same shared cases
/// (`apps/pos/resources/contracts/rules`), so the app prices, discounts,
/// rounds, splits and checks PINs offline exactly as the server will.
///
/// Every amount is `Money` (whole sen) and every rate a `Rate` (basis
/// points): no floating-point number anywhere. A broken rule throws a
/// `RuleViolation` whose `code` is the backend's.
///
/// The sync domain (`apps/pos/resources/contracts/sync`): the command
/// envelope and its payloads, the record documents (and the server's tax
/// invoice record, which no reducer answers), and the reducers
/// that apply a command to its record, on the device as on the server
/// (`SyncReducers.apply`). A refused command throws a `CommandRejected` with
/// the server's code.
library;

export 'src/bill/bill.dart'
    show AppliedDiscount, Bill, BillCalculator, BillLine, Charges;
export 'src/menu/modifiers.dart'
    show
        ModifierGroup,
        ModifierOption,
        ModifierSelection,
        ModifierViolation,
        ModifierViolationCode,
        SelectedOption;
export 'src/money/money.dart' show CashRounding, Money, Rate, RoundedCash;
export 'src/order/discount.dart' show Discount, DiscountLevel;
export 'src/order/line.dart' show Line, LineMergeKey, OrderType;
export 'src/refund/refund_calculator.dart' show RefundCalculator;
export 'src/report/day_summary.dart'
    show
        CashTotals,
        DaySummary,
        DrawerSummary,
        FlaggedOrder,
        OrderCounts,
        PaymentTotals,
        RefundTotals,
        SalesFigures,
        SummaryCounter,
        TenderRefund,
        TenderTotal;
export 'src/report/z_report.dart'
    show EndOfDayCheck, EndOfDayCheckCode, ZReport;
export 'src/rule_violation.dart';
export 'src/split/split.dart' show Check, CheckLine, LineShare, SplitCalculator;
export 'src/split/split_error.dart';
export 'src/staff/pin_error.dart';
export 'src/staff/staff.dart' show Permission, Pin, PinHash, Role;
export 'src/status.dart';
export 'src/sync/business_day_reducer.dart' show BusinessDayReducer;
export 'src/sync/clock_reducer.dart' show ClockReducer;
export 'src/sync/commands.dart'
    show
        BillPrinted,
        BusinessDayOpened,
        BuyerIdType,
        CashPickedUp,
        ClockCommand,
        CommandTypes,
        DiscountApplied,
        DiscountRemoved,
        DrawerCommand,
        DrawerCounted,
        DrawerLimits,
        DrawerOpened,
        DrawerOpenedWithoutSale,
        FloatAdded,
        LineChanged,
        LineVoided,
        LinesAdded,
        LinesRemoved,
        LinesTakeawaySet,
        MemberCaptured,
        MemberCommand,
        MemberLinked,
        MemberUnlinked,
        NewLine,
        OrderCancelled,
        OrderCommand,
        OrderCompleted,
        OrderHeld,
        OrderLimits,
        OrderMoved,
        OrderNoteSet,
        OrderOpened,
        OrderRefunded,
        OrderResumed,
        OrderSeated,
        OrderVoided,
        OrdersMerged,
        PaymentRefunded,
        PaymentTaken,
        ReceiptRequested,
        RefundCommand,
        RoundSent,
        RoundStatusSet,
        RoundUncollected,
        SplitCleared,
        SplitSet,
        StaffClockedIn,
        StaffClockedOut,
        SyncCommand,
        TaxInvoiceAddress,
        TaxInvoiceBuyer,
        TaxInvoiceRequested,
        TrainingCommand,
        TrainingEnded,
        TrainingStarted;
export 'src/sync/context.dart'
    show
        CatalogDiscount,
        CatalogItem,
        CatalogTenderOption,
        FloorTable,
        OutletBusinessDay,
        OutletClockEntry,
        OutletDrawer,
        OutletOrder,
        OutletSettings,
        ReducerContext,
        SyncStaffMember,
        Terminal;
export 'src/sync/documents/documents.dart'
    show
        BillTotals,
        BusinessDayDocument,
        ClockEntryDocument,
        DiscountTerms,
        DrawerSessionDocument,
        DrawerStatus,
        Movement,
        MovementKind,
        OrderDiscount,
        OrderDocument,
        OrderLine,
        OrderMember,
        OrderSplit,
        OrderTaxInvoice,
        Payment,
        ReceiptKind,
        ReceiptRequest,
        RecordDocument,
        Refund,
        RefundKind,
        RefundPart,
        RefundedLine,
        Round,
        RoundStatus,
        SoldOption,
        SplitMode,
        SplitPart,
        SplitPartLine,
        TaxInvoiceDocument,
        TaxInvoiceError,
        TaxInvoiceKind,
        TaxInvoiceProblem,
        TaxInvoiceStatus,
        Tender,
        TrainingSessionDocument;
export 'src/sync/drawer_reducer.dart' show DrawerReducer;
export 'src/sync/envelope.dart' show CommandApproval, CommandEnvelope;
export 'src/sync/flags.dart' show Flag, FlagCode;
export 'src/sync/order_reducer.dart' show OrderReducer;
export 'src/sync/outlet_time.dart' show OutletTime;
export 'src/sync/payload_reader.dart' show PayloadReader;
export 'src/sync/records.dart'
    show RecordRef, RecordType, businessDayId, recordsAlsoChanged, recordsOf;
export 'src/sync/rejection.dart'
    show CommandRejected, RejectionCode, UnsupportedCommand;
export 'src/sync/staff_checks.dart' show StaffChecks;
export 'src/sync/sync_reducers.dart' show SyncReducers;
export 'src/sync/time.dart' show Time;
export 'src/sync/training_reducer.dart' show TrainingReducer;
export 'src/value_enum.dart';
