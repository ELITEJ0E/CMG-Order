// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'ticket_controller.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The Order screen's ticket, one per [TicketSource]: the takeaway order
/// this till is building, or the open order at a table (slice T9 call 5);
/// either way a draft before its first item. A table's ticket is the open
/// order whose `table_id` is the table's (the earliest seated, if another
/// device put a second there); it never holds or moves on to a next order:
/// once the order closes (paid, voided, cancelled, merged away, moved off)
/// the table's ticket is a draft again.
///
/// The ticket is the record as stored (T4's local apply), never a copy:
/// each action builds its commands from the order as it is stored now and
/// submits them to its [OrderBook], which applies them here at once; the
/// open orders' stream then redraws the screen. What has no record yet is
/// kept here: which order is on the ticket, and a draft's note and member.
///
/// The book is the outlet's, or in training the session's practice orders.
/// When it changes the ticket starts afresh, with nothing of the other
/// mode's, and an action begun before is refused or leaves the new ticket
/// alone ([_followBook], [_isCurrent]).
///
/// Actions run one at a time, in the order called, so quick taps build on
/// each other (three steps up from 1 give 2, 3 and 4). A refused command
/// throws its [CommandRejected] to the caller and changes nothing.
///
/// It reads its inputs with `ref.listen`, never `ref.watch`: a Notifier is
/// made again when its provider rebuilds (Riverpod 3), and this one keeps
/// state of its own.

@ProviderFor(TicketController)
final ticketControllerProvider = TicketControllerFamily._();

/// The Order screen's ticket, one per [TicketSource]: the takeaway order
/// this till is building, or the open order at a table (slice T9 call 5);
/// either way a draft before its first item. A table's ticket is the open
/// order whose `table_id` is the table's (the earliest seated, if another
/// device put a second there); it never holds or moves on to a next order:
/// once the order closes (paid, voided, cancelled, merged away, moved off)
/// the table's ticket is a draft again.
///
/// The ticket is the record as stored (T4's local apply), never a copy:
/// each action builds its commands from the order as it is stored now and
/// submits them to its [OrderBook], which applies them here at once; the
/// open orders' stream then redraws the screen. What has no record yet is
/// kept here: which order is on the ticket, and a draft's note and member.
///
/// The book is the outlet's, or in training the session's practice orders.
/// When it changes the ticket starts afresh, with nothing of the other
/// mode's, and an action begun before is refused or leaves the new ticket
/// alone ([_followBook], [_isCurrent]).
///
/// Actions run one at a time, in the order called, so quick taps build on
/// each other (three steps up from 1 give 2, 3 and 4). A refused command
/// throws its [CommandRejected] to the caller and changes nothing.
///
/// It reads its inputs with `ref.listen`, never `ref.watch`: a Notifier is
/// made again when its provider rebuilds (Riverpod 3), and this one keeps
/// state of its own.
final class TicketControllerProvider
    extends $NotifierProvider<TicketController, Ticket> {
  /// The Order screen's ticket, one per [TicketSource]: the takeaway order
  /// this till is building, or the open order at a table (slice T9 call 5);
  /// either way a draft before its first item. A table's ticket is the open
  /// order whose `table_id` is the table's (the earliest seated, if another
  /// device put a second there); it never holds or moves on to a next order:
  /// once the order closes (paid, voided, cancelled, merged away, moved off)
  /// the table's ticket is a draft again.
  ///
  /// The ticket is the record as stored (T4's local apply), never a copy:
  /// each action builds its commands from the order as it is stored now and
  /// submits them to its [OrderBook], which applies them here at once; the
  /// open orders' stream then redraws the screen. What has no record yet is
  /// kept here: which order is on the ticket, and a draft's note and member.
  ///
  /// The book is the outlet's, or in training the session's practice orders.
  /// When it changes the ticket starts afresh, with nothing of the other
  /// mode's, and an action begun before is refused or leaves the new ticket
  /// alone ([_followBook], [_isCurrent]).
  ///
  /// Actions run one at a time, in the order called, so quick taps build on
  /// each other (three steps up from 1 give 2, 3 and 4). A refused command
  /// throws its [CommandRejected] to the caller and changes nothing.
  ///
  /// It reads its inputs with `ref.listen`, never `ref.watch`: a Notifier is
  /// made again when its provider rebuilds (Riverpod 3), and this one keeps
  /// state of its own.
  TicketControllerProvider._({
    required TicketControllerFamily super.from,
    required TicketSource super.argument,
  }) : super(
         retry: null,
         name: r'ticketControllerProvider',
         isAutoDispose: false,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$ticketControllerHash();

  @override
  String toString() {
    return r'ticketControllerProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  TicketController create() => TicketController();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(Ticket value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<Ticket>(value),
    );
  }

  @override
  bool operator ==(Object other) {
    return other is TicketControllerProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$ticketControllerHash() => r'ccbc9a61582c20f4e4d7bf0e2c09013737c33818';

/// The Order screen's ticket, one per [TicketSource]: the takeaway order
/// this till is building, or the open order at a table (slice T9 call 5);
/// either way a draft before its first item. A table's ticket is the open
/// order whose `table_id` is the table's (the earliest seated, if another
/// device put a second there); it never holds or moves on to a next order:
/// once the order closes (paid, voided, cancelled, merged away, moved off)
/// the table's ticket is a draft again.
///
/// The ticket is the record as stored (T4's local apply), never a copy:
/// each action builds its commands from the order as it is stored now and
/// submits them to its [OrderBook], which applies them here at once; the
/// open orders' stream then redraws the screen. What has no record yet is
/// kept here: which order is on the ticket, and a draft's note and member.
///
/// The book is the outlet's, or in training the session's practice orders.
/// When it changes the ticket starts afresh, with nothing of the other
/// mode's, and an action begun before is refused or leaves the new ticket
/// alone ([_followBook], [_isCurrent]).
///
/// Actions run one at a time, in the order called, so quick taps build on
/// each other (three steps up from 1 give 2, 3 and 4). A refused command
/// throws its [CommandRejected] to the caller and changes nothing.
///
/// It reads its inputs with `ref.listen`, never `ref.watch`: a Notifier is
/// made again when its provider rebuilds (Riverpod 3), and this one keeps
/// state of its own.

final class TicketControllerFamily extends $Family
    with
        $ClassFamilyOverride<
          TicketController,
          Ticket,
          Ticket,
          Ticket,
          TicketSource
        > {
  TicketControllerFamily._()
    : super(
        retry: null,
        name: r'ticketControllerProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: false,
      );

  /// The Order screen's ticket, one per [TicketSource]: the takeaway order
  /// this till is building, or the open order at a table (slice T9 call 5);
  /// either way a draft before its first item. A table's ticket is the open
  /// order whose `table_id` is the table's (the earliest seated, if another
  /// device put a second there); it never holds or moves on to a next order:
  /// once the order closes (paid, voided, cancelled, merged away, moved off)
  /// the table's ticket is a draft again.
  ///
  /// The ticket is the record as stored (T4's local apply), never a copy:
  /// each action builds its commands from the order as it is stored now and
  /// submits them to its [OrderBook], which applies them here at once; the
  /// open orders' stream then redraws the screen. What has no record yet is
  /// kept here: which order is on the ticket, and a draft's note and member.
  ///
  /// The book is the outlet's, or in training the session's practice orders.
  /// When it changes the ticket starts afresh, with nothing of the other
  /// mode's, and an action begun before is refused or leaves the new ticket
  /// alone ([_followBook], [_isCurrent]).
  ///
  /// Actions run one at a time, in the order called, so quick taps build on
  /// each other (three steps up from 1 give 2, 3 and 4). A refused command
  /// throws its [CommandRejected] to the caller and changes nothing.
  ///
  /// It reads its inputs with `ref.listen`, never `ref.watch`: a Notifier is
  /// made again when its provider rebuilds (Riverpod 3), and this one keeps
  /// state of its own.

  TicketControllerProvider call(TicketSource source) =>
      TicketControllerProvider._(argument: source, from: this);

  @override
  String toString() => r'ticketControllerProvider';
}

/// The Order screen's ticket, one per [TicketSource]: the takeaway order
/// this till is building, or the open order at a table (slice T9 call 5);
/// either way a draft before its first item. A table's ticket is the open
/// order whose `table_id` is the table's (the earliest seated, if another
/// device put a second there); it never holds or moves on to a next order:
/// once the order closes (paid, voided, cancelled, merged away, moved off)
/// the table's ticket is a draft again.
///
/// The ticket is the record as stored (T4's local apply), never a copy:
/// each action builds its commands from the order as it is stored now and
/// submits them to its [OrderBook], which applies them here at once; the
/// open orders' stream then redraws the screen. What has no record yet is
/// kept here: which order is on the ticket, and a draft's note and member.
///
/// The book is the outlet's, or in training the session's practice orders.
/// When it changes the ticket starts afresh, with nothing of the other
/// mode's, and an action begun before is refused or leaves the new ticket
/// alone ([_followBook], [_isCurrent]).
///
/// Actions run one at a time, in the order called, so quick taps build on
/// each other (three steps up from 1 give 2, 3 and 4). A refused command
/// throws its [CommandRejected] to the caller and changes nothing.
///
/// It reads its inputs with `ref.listen`, never `ref.watch`: a Notifier is
/// made again when its provider rebuilds (Riverpod 3), and this one keeps
/// state of its own.

abstract class _$TicketController extends $Notifier<Ticket> {
  late final _$args = ref.$arg as TicketSource;
  TicketSource get source => _$args;

  Ticket build(TicketSource source);
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<Ticket, Ticket>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<Ticket, Ticket>,
              Ticket,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, () => build(_$args));
  }
}

/// The ticket's latest one-off news, for the screen to show as a toast
/// (`ref.listen`): the order on the ticket left it another way (cancelled
/// on another till, or refused by the server). Each piece of news is a new
/// object, so the same news twice is heard twice.

@ProviderFor(TicketEvents)
final ticketEventsProvider = TicketEventsProvider._();

/// The ticket's latest one-off news, for the screen to show as a toast
/// (`ref.listen`): the order on the ticket left it another way (cancelled
/// on another till, or refused by the server). Each piece of news is a new
/// object, so the same news twice is heard twice.
final class TicketEventsProvider
    extends $NotifierProvider<TicketEvents, TicketEvent?> {
  /// The ticket's latest one-off news, for the screen to show as a toast
  /// (`ref.listen`): the order on the ticket left it another way (cancelled
  /// on another till, or refused by the server). Each piece of news is a new
  /// object, so the same news twice is heard twice.
  TicketEventsProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'ticketEventsProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$ticketEventsHash();

  @$internal
  @override
  TicketEvents create() => TicketEvents();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(TicketEvent? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<TicketEvent?>(value),
    );
  }
}

String _$ticketEventsHash() => r'566ee92f17c9a83c27a97064dbf5db9fa4bed3bf';

/// The ticket's latest one-off news, for the screen to show as a toast
/// (`ref.listen`): the order on the ticket left it another way (cancelled
/// on another till, or refused by the server). Each piece of news is a new
/// object, so the same news twice is heard twice.

abstract class _$TicketEvents extends $Notifier<TicketEvent?> {
  TicketEvent? build();
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<TicketEvent?, TicketEvent?>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<TicketEvent?, TicketEvent?>,
              TicketEvent?,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, build);
  }
}
