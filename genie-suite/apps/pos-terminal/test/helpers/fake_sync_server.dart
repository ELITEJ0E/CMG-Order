import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import 'cash_fixtures.dart';
import 'catalog_fixtures.dart';
import 'fake_http.dart';

/// The sync tests' outlet and devices: UUIDs, as the reducers want.
const syncOutletId = '0193a5c0-0000-7000-8000-0000000000b1';
const syncDeviceId = '0193a5c0-0000-7000-8000-0000000000b2';
const otherDeviceId = '0193a5c0-0000-7000-8000-0000000000b3';

/// A command the server has seen, as it answered it.
typedef SeenCommand = ({
  String deviceId,
  int sequence,
  String status,
  String? code,
  String? message,
});

/// One entry of the server's change feed.
typedef FeedEntry = ({int position, String type, String id});

/// The terminal API's sync side as a protocol fake (ADR-050), over a
/// [FakeAdapter]: `POST /sync/commands` runs the Dart reducers as the
/// server, keeping its own records, command log, device count and change
/// feed; `GET /sync/changes` reads that feed; `GET /catalog`, `GET /staff`,
/// `GET /device` and `POST /devices/pair` answer for the dev outlet.
///
/// The knobs make it misbehave as a real network and backend can: lose an
/// answer after applying, refuse a batch, expire or refuse a cursor, revoke
/// the token, fail with a 5xx, or be unreachable.
class FakeSyncServer {
  new({this.deviceId = syncDeviceId, this.businessDate = '2026-12-10'}) {
    openDay(businessDate);
  }

  final String deviceId;
  final String businessDate;
  static const String outletId = syncOutletId;
  static const counterId = '0193a5c0-0000-7000-8000-0000000000f1';
  static const counterNumber = 1;

  /// The device's last accepted sequence, as the server counts it.
  int lastSequence = 0;

  /// What `GET /device` says `last_sequence` is, when not [lastSequence]
  /// (a stale answer, for the second-conflict case).
  int? deviceLastSequence;

  final commands = <String, SeenCommand>{};
  final records = <(RecordType, String), Map<String, Object?>>{};
  final feed = <FeedEntry>[];

  /// Feed entries of a type this app does not know, by position.
  final foreign = <int, Map<String, Object?>>{};

  /// The server's tax invoices (B14a), by ID, as the feed's `tax_invoice`
  /// records: no reducer makes them; an accepted `TaxInvoiceRequested`
  /// puts a `requested` one on the feed, and [putTaxInvoice] any other.
  final taxInvoices = <String, Map<String, Object?>>{};

  /// Whether the outlet issues tax invoices (`GET /device`'s
  /// `tax_invoices`): without, `TaxInvoiceRequested` is refused.
  bool taxInvoicesOffered = true;

  /// Whether the Tenant has the CDP (`GET /device`'s `members`): without,
  /// the member commands are refused.
  bool membersOffered = true;

  /// The catalogue's JSON; its `version` is also its `ETag`.
  Map<String, Object?> catalog = catalogJson();
  List<Map<String, Object?>> staff = syncStaffJson();

  /// The feed's page size, unless the request asks for fewer.
  int pageSize = 500;

  // Misbehaviour. [loseNextAnswer] applies the batch, then answers nothing.
  /// No answer to anything.
  bool down = false;
  bool revoked = false;

  /// A minimum build: every call but `sync/commands`, `time` and pairing
  /// answers 426 `app_update_required`.
  String? minimumVersion;

  /// The `Genie-App-Version` of every request.
  final appVersions = <String?>[];
  bool loseNextAnswer = false;

  /// Applies the next batch, then answers with no results.
  bool emptyNextAnswer = false;
  int failNext = 0;
  String? refuseNextBatch;
  bool expireNextCursor = false;
  bool refuseNextCursor = false;

  // End of day, the Z-reports and the summary report (T7).
  /// `GET business-days/{date}/end-of-day`'s answer, by date; a date with
  /// none answers 404 `day_not_open`.
  final endOfDay = <String, Map<String, Object?>>{};

  /// What the next close answers instead of closing: a problem.
  ({int status, String code})? closeProblem;

  /// Closes the day on the next close, then answers nothing.
  bool loseNextClose = false;

  /// The Z-reports by date, oldest first: a close adds one.
  final zReports = <String, List<Map<String, Object?>>>{};

  /// `GET reports/summary`'s answer, by `date` (all counters) or
  /// `date/counter`; none answers 404 `not_found`.
  final summaries = <String, Map<String, Object?>>{};

  /// The order history's failure (`GET orders` and `GET orders/{id}`): a
  /// problem's status and code, or with [historyUnreachable] no answer.
  ({int status, String code})? historyProblem;
  bool historyUnreachable = false;

  /// The table names the history lists, by table ID (the fake keeps no
  /// floor plan).
  final tableNames = <String, String>{};

  /// `PUT floor`'s answer instead of a save: a problem's status, code and
  /// extra members (`errors` for a 422), or with [floorUnreachable] none.
  ({int status, String code, Map<String, Object?> extra})? floorProblem;
  bool floorUnreachable = false;

  /// `PUT availability/{item}`'s answer instead of a change: a problem, or
  /// with [availabilityUnreachable] none. [loseAvailabilityAnswer] makes the
  /// next change, then answers nothing.
  ({int status, String code})? availabilityProblem;
  bool availabilityUnreachable = false;
  bool loseAvailabilityAnswer = false;

  /// The connection goes with the lost answer: the server is [down] after.
  bool downWithLostAnswer = false;

  /// The availability changes asked for: the item and the body.
  final availabilityAsked = <({String item, Map<String, Object?> body})>[];

  /// The bodies of the floor saves taken.
  final floorSaves = <Map<String, Object?>>[];

  /// The Z-report each close's `Idempotency-Key` answered.
  final _closes = <String, Map<String, Object?>>{};

  // What was asked.
  final batches = <List<Map<String, Object?>>>[];

  /// Each end-of-day read: its date, and how many command batches had
  /// arrived by then.
  final endOfDayReads = <({String date, int batches})>[];

  /// Each close request: its date, body and `Idempotency-Key`.
  final closeRequests =
      <({String date, Map<String, Object?> body, String? key})>[];
  final summaryReads = <({String date, String? counter})>[];

  /// Each `GET orders`: its query parameters (the cursor among them).
  final historyReads = <Map<String, String>>[];

  /// Each `GET orders/{id}`: the ID.
  final detailReads = <String>[];
  final cursors = <String?>[];
  int catalogFetches = 0;
  int catalogNotModified = 0;
  int staffFetches = 0;
  int deviceReads = 0;

  String get catalogVersion => catalog['version']! as String;

  /// Answers [options], as the adapter's `respond`.
  ResponseBody respond(RequestOptions options) {
    if (down) unreachable(options);
    final path = options.uri.path.replaceFirst('/api/terminal/v1', '');
    appVersions.add(options.headers['Genie-App-Version'] as String?);
    if (path == '/devices/pair') return jsonBody(201, pairedJson());
    if (revoked) return problemBody(401, 'invalid_device_token');
    if (minimumVersion != null && path != '/sync/commands' && path != '/time') {
      return problemBody(
        426,
        'app_update_required',
        extra: {'minimum_version': minimumVersion},
      );
    }
    if (failNext > 0) {
      failNext--;
      return problemBody(503, 'service_unavailable');
    }
    return switch ((options.method, path)) {
      ('POST', '/sync/commands') => _commands(options),
      ('GET', '/sync/changes') => _changes(options),
      ('GET', '/catalog') => _catalog(options),
      ('GET', '/staff') => _staff(),
      ('GET', '/device') => _device(),
      ('GET', '/reports/summary') => _summary(options),
      ('PUT', '/floor') => _floor(options),
      ('PUT', final path) when path.startsWith('/availability/') =>
        _availability(options, path.substring('/availability/'.length)),
      ('GET', '/orders') => _history(options),
      ('GET', final path) when path.startsWith('/orders/') => _order(
        options,
        path.substring('/orders/'.length),
      ),
      (final method, final path) => _businessDay(options, method, path),
    };
  }

  /// `PUT availability/{item}` (B12a, `AvailabilityController`): sets the
  /// channels sent on the catalogue's item, which gets a new `version`.
  /// Answers all four. An item the catalogue lacks is a 404.
  ResponseBody _availability(RequestOptions options, String itemId) {
    final body = options.data is String
        ? jsonDecode(options.data as String) as Map<String, Object?>
        : options.data as Map<String, Object?>;
    availabilityAsked.add((item: itemId, body: body));
    if (availabilityUnreachable) unreachable(options);
    if (availabilityProblem case (:final status, :final code)) {
      return problemBody(status, code);
    }
    final set = setAvailability(itemId, {
      for (final MapEntry(:key, :value) in body.entries)
        if (key != 'staff_id') key: value! as bool,
    });
    if (set == null) return problemBody(404, 'not_found');
    if (loseAvailabilityAnswer) {
      loseAvailabilityAnswer = false;
      if (downWithLostAnswer) down = true;
      unreachable(options);
    }
    return jsonBody(200, {
      'item_id': itemId,
      ...set,
      'catalog_version': catalogVersion,
    });
  }

  /// Sets [channels] (`mini_program`) on the item, as any till or the Back
  /// Office does. Gives all four, or null when the catalogue lacks it.
  Map<String, Object?>? setAvailability(
    String itemId,
    Map<String, bool> channels,
  ) {
    Map<String, Object?>? set;
    final items = [
      for (final item
          in (catalog['items']! as List).cast<Map<String, Object?>>())
        if (item['id'] == itemId)
          {
            ...item,
            'availability': set = {
              ...item['availability']! as Map<String, Object?>,
              ...channels,
            },
          }
        else
          item,
    ];
    if (set != null) catalog = {...catalog, 'items': items, 'version': newId()};
    return set;
  }

  /// `PUT floor` (B9, `FloorController`): checks the `floor_version` against
  /// the catalogue's (409 `floor_changed`) and that no table left out has an
  /// open order at it (409 `table_in_use`, its `tables` by name); then the
  /// catalogue's areas are the body's (a new ID for each `id: null`), with
  /// a new `floor_version` and catalogue `version`. Answers the floor.
  ResponseBody _floor(RequestOptions options) {
    if (floorUnreachable) unreachable(options);
    if (floorProblem case (:final status, :final code, :final extra)) {
      return problemBody(status, code, extra: extra);
    }
    final body = options.data is String
        ? jsonDecode(options.data as String) as Map<String, Object?>
        : options.data as Map<String, Object?>;
    if (body['floor_version'] != catalog['floor_version']) {
      return problemBody(409, 'floor_changed');
    }
    final areas = [
      for (final area in (body['areas']! as List).cast<Map<String, Object?>>())
        {
          'id': area['id'] ?? newId(),
          'name': area['name'],
          'tables': [
            for (final table
                in (area['tables']! as List).cast<Map<String, Object?>>())
              {...table, 'id': table['id'] ?? newId()},
          ],
        },
    ];
    final kept = {
      for (final area in areas)
        for (final table in area['tables']! as List) (table as Map)['id'],
    };
    final inUse = [
      for (final area
          in (catalog['areas']! as List).cast<Map<String, Object?>>())
        for (final table
            in (area['tables']! as List).cast<Map<String, Object?>>())
          if (!kept.contains(table['id']) &&
              records.entries.any(
                (record) =>
                    record.key.$1 == RecordType.order &&
                    record.value['status'] == 'open' &&
                    record.value['table_id'] == table['id'],
              ))
            table['name'],
    ];
    if (inUse.isNotEmpty) {
      return problemBody(409, 'table_in_use', extra: {'tables': inUse});
    }
    floorSaves.add(body);
    final floorVersion = newId();
    catalog = {
      ...catalog,
      'areas': areas,
      'floor_version': floorVersion,
      'version': newId(),
    };
    return jsonBody(200, {
      'floor_version': floorVersion,
      'catalog_version': catalogVersion,
      'areas': areas,
    });
  }

  /// `GET orders` (B8): the stored orders, newest opened first, filtered
  /// by `business_date`, `status` (a comma list) and `q` (the display number
  /// or an item's name contains it, case ignored), a page of `limit` (50 by
  /// default) from `cursor` (the offset, base64).
  ResponseBody _history(RequestOptions options) {
    final query = options.uri.queryParameters;
    historyReads.add({...query});
    if (_historyFailure(options) case final failure?) return failure;

    final date = query['business_date'];
    final statuses = query['status']?.split(',');
    final search = query['q']?.toLowerCase();
    final matching = [
      for (final json in orders.values)
        if (RecordDocument.fromJson(RecordType.order, json)
            case final OrderDocument order)
          if ((date == null || order.businessDate == date) &&
              (statuses == null || statuses.contains(order.status.value)) &&
              (search == null ||
                  order.displayNumber.toLowerCase().contains(search) ||
                  order.lines.any(
                    (line) => line.name.toLowerCase().contains(search),
                  )))
            (order: order, json: json),
    ]..sort((a, b) => b.order.openedAt.compareTo(a.order.openedAt));

    final cursor = query['cursor'];
    final offset = cursor == null
        ? 0
        : int.parse(utf8.decode(base64.decode(cursor)));
    final limit = int.parse(query['limit'] ?? '50');
    final page = matching.skip(offset).take(limit).toList();
    final next = offset + page.length;
    return jsonBody(200, {
      'orders': [
        for (final entry in page) _historyItem(entry.order, entry.json),
      ],
      'next_cursor': next < matching.length
          ? base64.encode(utf8.encode('$next'))
          : null,
    });
  }

  Map<String, Object?> _historyItem(
    OrderDocument order,
    Map<String, Object?> json,
  ) => {
    'id': order.id,
    'number': order.number,
    'display_number': order.displayNumber,
    'type': order.type.value,
    'status': order.status.value,
    'business_date': order.businessDate,
    'counter_id': order.counterId,
    'table_name': order.tableId == null ? null : tableNames[order.tableId],
    'opened_at': json['opened_at'],
    'closed_at': json['closed_at'],
    'total': order.bill.total.sen,
    'paid': order.settled.sen,
    'refunded': order.refunded.sen,
    'tenders': <String>{
      for (final payment in order.payments) payment.tender.value,
    }.toList(),
    'items': [
      for (final line in order.lines)
        if (line.status != LineStatus.voided)
          {'name': line.name, 'quantity': line.quantity},
    ],
    'flags': order.flags.length,
  };

  /// `GET orders/{id}`: the order and its tax invoices and notes (T17), no
  /// ledger; 404 for one the server does not hold.
  ResponseBody _order(RequestOptions options, String id) {
    detailReads.add(id);
    if (_historyFailure(options) case final failure?) return failure;
    final json = orders[id];
    if (json == null) return problemBody(404, 'not_found');
    return jsonBody(200, {
      'order': json,
      'ledger': const <Object?>[],
      'tax_invoices': [
        for (final invoice in taxInvoices.values)
          if (invoice['order_id'] == id) invoice,
      ],
    });
  }

  ResponseBody? _historyFailure(RequestOptions options) {
    if (historyUnreachable) unreachable(options);
    return switch (historyProblem) {
      (:final status, :final code) => problemBody(status, code),
      null => null,
    };
  }

  static final _businessDayPath = RegExp(
    r'^/business-days/([^/]+)/(end-of-day|close|z-reports)$',
  );

  ResponseBody _businessDay(
    RequestOptions options,
    String method,
    String path,
  ) {
    final match = _businessDayPath.firstMatch(path);
    if (match == null) return problemBody(404, 'not_found');
    final date = match.group(1)!;
    return switch ((method, match.group(2))) {
      ('GET', 'end-of-day') => _endOfDay(date),
      ('POST', 'close') => _close(options, date),
      ('GET', 'z-reports') => jsonBody(200, {
        'data': zReports[date] ?? const <Object?>[],
      }),
      _ => problemBody(404, 'not_found'),
    };
  }

  ResponseBody _endOfDay(String date) {
    endOfDayReads.add((date: date, batches: batches.length));
    final answer = endOfDay[date];
    return answer == null
        ? problemBody(404, 'day_not_open')
        : jsonBody(200, answer);
  }

  /// Closes [date] as the server does: the `business_day` record closed
  /// and on the feed, a Z-report made. A repeated `Idempotency-Key` answers
  /// its first close again.
  ResponseBody _close(RequestOptions options, String date) {
    final body = jsonDecode(options.data as String) as Map<String, Object?>;
    final key = options.headers['Idempotency-Key'] as String?;
    closeRequests.add((date: date, body: body, key: key));
    if (key != null && _closes[key] != null) return jsonBody(201, _closes[key]);
    if (closeProblem case final problem?) {
      closeProblem = null;
      return problemBody(problem.status, problem.code);
    }
    final dayId = businessDayId(outletId, date);
    final day = records[(RecordType.businessDay, dayId)];
    if (day == null) return problemBody(404, 'day_not_open');
    if (day['status'] == 'closed') {
      return problemBody(409, 'day_already_closed');
    }
    final staffId = body['staff_id']! as String;
    final approval = body['approval'] as Map<String, Object?>?;
    edit(
      RecordType.businessDay,
      dayId,
      (day) => {
        ...day,
        'status': 'closed',
        'closed_at': '${date}T14:42:00Z',
        'closed_by': staffId,
        'changed_at': '${date}T14:42:00Z',
        'revision': (day['revision']! as int) + 1,
      },
    );
    final reports = zReports.putIfAbsent(date, () => []);
    final report = zReportJson(
      businessDate: date,
      sequence: reports.length + 1,
      closedBy: staffId,
      approverId: approval?['staff_id'] as String?,
      reason: body['reason'] as String?,
    );
    reports.add(report);
    if (key != null) _closes[key] = report;
    if (loseNextClose) {
      loseNextClose = false;
      unreachable(options);
    }
    return jsonBody(201, report);
  }

  ResponseBody _summary(RequestOptions options) {
    final date = options.uri.queryParameters['date'] ?? '';
    final counter = options.uri.queryParameters['counter'];
    summaryReads.add((date: date, counter: counter));
    final answer = summaries[counter == null ? date : '$date/$counter'];
    return answer == null
        ? problemBody(404, 'not_found')
        : jsonBody(200, answer);
  }

  /// `POST /devices/pair`'s answer for this device, with [lastSequence].
  Map<String, Object?> pairedJson({String token = 'tok-1'}) => {
    'device_token': token,
    ..._identity(lastSequence),
  };

  /// The outlet a pairing says, when not this one (pairing elsewhere).
  String? pairedOutletId;

  Map<String, Object?> _identity(int last) => {
    'device': {
      'id': deviceId,
      'name': 'Samsung SM-X200',
      'last_sequence': last,
    },
    'outlet': {
      'id': pairedOutletId ?? outletId,
      'name': 'Mid Valley Megamall',
      'timezone': 'Asia/Kuala_Lumpur',
    },
    'business_day': {
      'id': businessDayId(outletId, businessDate),
      'business_date': businessDate,
      'status': 'open',
    },
    'counter': {
      'id': counterId,
      'name': 'Counter 1',
      'number': counterNumber,
      'last_order_number': 0,
    },
    'tenant_id': 3,
    'receipt_base_url': 'https://receipts.example.test',
    'members': membersOffered,
    'tax_invoices': taxInvoicesOffered,
  };

  ResponseBody _device() {
    deviceReads++;
    return jsonBody(200, _identity(deviceLastSequence ?? lastSequence));
  }

  ResponseBody _staff() {
    staffFetches++;
    return jsonBody(200, {'data': staff});
  }

  ResponseBody _catalog(RequestOptions options) {
    final etag = '"$catalogVersion"';
    if (options.headers['If-None-Match'] == etag) {
      catalogNotModified++;
      return ResponseBody.fromString('', 304);
    }
    catalogFetches++;
    return jsonBody(200, {...catalog, 'staff': staff}, headers: {'etag': etag});
  }

  ResponseBody _commands(RequestOptions options) {
    final body = jsonDecode(options.data as String) as Map<String, Object?>;
    final sent = [
      for (final command in body['commands']! as List<Object?>)
        command! as Map<String, Object?>,
    ];
    batches.add(sent);
    if (refuseNextBatch case final code?) {
      refuseNextBatch = null;
      return problemBody(422, code);
    }

    final results = <Map<String, Object?>>[];
    for (final json in sent) {
      final commandId = json['command_id']! as String;
      final sequence = json['sequence']! as int;
      final seen = commands[commandId];
      if (seen != null) {
        if (seen.deviceId == deviceId && seen.sequence == sequence) {
          results.add(
            _result(
              commandId,
              sequence,
              'duplicate',
              code: seen.code,
              original: seen.status,
            ),
          );
        } else {
          results.add(
            _result(
              commandId,
              sequence,
              'rejected',
              code: 'command_id_conflict',
            ),
          );
        }
        continue;
      }
      if (sequence <= lastSequence) {
        results.add(_result(commandId, sequence, 'sequence_conflict'));
        continue;
      }
      if (sequence > lastSequence + 1) {
        results.add(_result(commandId, sequence, 'sequence_gap'));
        break;
      }
      lastSequence = sequence;
      final answer = _apply(CommandEnvelope.fromJson(json), deviceId);
      commands[commandId] = (
        deviceId: deviceId,
        sequence: sequence,
        status: answer.status,
        code: answer.code,
        message: answer.message,
      );
      results.add(
        _result(
          commandId,
          sequence,
          answer.status,
          code: answer.code,
          message: answer.message,
        ),
      );
    }

    if (emptyNextAnswer) {
      emptyNextAnswer = false;
      results.clear();
    }
    if (loseNextAnswer) {
      loseNextAnswer = false;
      unreachable(options);
    }
    return jsonBody(200, {
      'results': results,
      'next_sequence': lastSequence + 1,
    });
  }

  Map<String, Object?> _result(
    String commandId,
    int sequence,
    String status, {
    String? code,
    String? message,
    String? original,
  }) => {
    'command_id': commandId,
    'sequence': sequence,
    'status': status,
    'code': code,
    'message': message,
    'original_status': original,
  };

  ({String status, String? code, String? message}) _apply(
    CommandEnvelope envelope,
    String device, {
    String counter = counterId,
    int number = counterNumber,
  }) {
    final ref = recordsOf(envelope, outletId: outletId).first;
    RecordDocument? stored(RecordRef ref) =>
        switch (records[(ref.type, ref.id)]) {
          final json? => RecordDocument.fromJson(ref.type, json),
          null => null,
        };
    try {
      final context = _context(device, counter, number);
      // A merge changes both its orders, the target's entry first
      // (`CommandProcessor::merged`).
      if (SyncCommand.parse(envelope) is OrdersMerged) {
        final [target, source] = recordsOf(envelope, outletId: outletId);
        final (into, from) = SyncReducers.applyMerge(
          stored(target) as OrderDocument?,
          stored(source) as OrderDocument?,
          envelope,
          context,
        );
        _store(RecordType.order, into.id, into.toJson());
        _store(RecordType.order, from.id, from.toJson());
        return (status: 'accepted', code: null, message: null);
      }
      final document = SyncReducers.apply(stored(ref), envelope, context);
      // A cash payment's drawer too, in the same "transaction".
      final also = [
        for (final more in recordsAlsoChanged(envelope, document))
          SyncReducers.apply(stored(more), envelope, context),
      ];
      _store(ref.type, ref.id, document.toJson());
      for (final more in also) {
        _store(more.recordType, more.id, more.toJson());
      }
      if (SyncCommand.parse(envelope) case final TaxInvoiceRequested request) {
        putTaxInvoice(
          taxInvoiceJson(id: request.taxInvoiceId, orderId: request.orderId),
        );
      }
      return (status: 'accepted', code: null, message: null);
    } on CommandRejected catch (refused) {
      return (status: 'rejected', code: refused.code, message: refused.message);
    }
  }

  void _store(RecordType type, String id, Map<String, Object?> document) {
    records[(type, id)] = document;
    feed.add((position: feed.length + 1, type: type.value, id: id));
  }

  ReducerContext _context(String device, String counter, int number) {
    final resource = Catalog(
      resource: api.CatalogResource.fromJson(catalog),
      fetchedAt: DateTime(2026),
      checkedAt: DateTime(2026),
    );
    List<T> of<T extends RecordDocument>(RecordType type) => [
      for (final MapEntry(:key, :value) in records.entries)
        if (key.$1 == type) RecordDocument.fromJson(type, value) as T,
    ];
    // The server keeps the device's open training session on the device.
    final training = [
      for (final session in of<TrainingSessionDocument>(
        RecordType.trainingSession,
      ))
        if (session.deviceId == device && session.isOpen) session.id,
    ];
    return ReducerContext(
      terminal: Terminal(
        deviceId: device,
        outletId: outletId,
        counterId: counter,
        counterNumber: number,
        trainingSessionId: training.firstOrNull,
      ),
      taxInvoicesOffered: taxInvoicesOffered,
      membersOffered: membersOffered,
      settings: resource.outletSettings('Asia/Kuala_Lumpur'),
      items: resource.reducerItems(),
      discounts: resource.reducerDiscounts(),
      tenderOptions: resource.reducerTenderOptions(),
      tables: resource.reducerTables(),
      staff: [
        for (final member in staff)
          SyncStaffMember(
            id: member['id']! as String,
            role: Role.values.byValue(member['role']! as String),
          ),
      ],
      orders: [
        for (final order in of<OrderDocument>(RecordType.order))
          OutletOrder(
            id: order.id,
            counterId: order.counterId,
            businessDate: order.businessDate,
            number: order.number,
            receiptToken: order.receiptToken,
            tableId: order.tableId,
            status: order.status,
          ),
      ],
      businessDays: [
        for (final day in of<BusinessDayDocument>(RecordType.businessDay))
          OutletBusinessDay(day.businessDate, day.status),
      ],
      drawers: [
        for (final drawer in of<DrawerSessionDocument>(
          RecordType.drawerSession,
        ))
          OutletDrawer(
            id: drawer.id,
            counterId: drawer.counterId,
            status: drawer.status,
          ),
      ],
      clockEntries: [
        for (final entry in of<ClockEntryDocument>(RecordType.clockEntry))
          OutletClockEntry(
            id: entry.id,
            staffId: entry.staffId,
            clockedOut: !entry.isOpen,
          ),
      ],
    );
  }

  /// Applies [commands] as another device at the outlet (counter 2) would
  /// send them: they change records and the feed, not this device's count.
  void applyFromOtherDevice(
    List<SyncCommand> commands, {
    String staffId = cashierId,
    CommandApproval? approval,
  }) {
    for (final (i, command) in commands.indexed) {
      final envelope = CommandEnvelope.of(
        command,
        commandId: newId(),
        sequence: i + 1,
        occurredAt: DateTime.utc(2026, 12, 10, 6, 30),
        staffId: staffId,
        approval: approval,
      );
      final answer = _apply(
        envelope,
        otherDeviceId,
        counter: '0193a5c0-0000-7000-8000-0000000000f2',
        number: 2,
      );
      if (answer.status != 'accepted') {
        throw StateError('${command.runtimeType}: ${answer.code}');
      }
    }
  }

  /// Opens [date] as a manager on another device.
  void openDay(String date) => applyFromOtherDevice(
    [BusinessDayOpened(businessDate: date)],
    staffId: managerId,
    approval: const CommandApproval(managerId, Permission.openBusinessDay),
  );

  /// Changes a record as the server would (a step this slice's commands
  /// cannot take, such as completing an order), and puts it on the feed.
  void edit(
    RecordType type,
    String id,
    Map<String, Object?> Function(Map<String, Object?> document) change,
  ) => _store(type, id, change({...records[(type, id)]!}));

  /// Stores the server's tax invoice [document] and puts it on the feed, as
  /// the server does at each change of one.
  void putTaxInvoice(Map<String, Object?> document) {
    final id = document['id']! as String;
    taxInvoices[id] = document;
    feed.add((position: feed.length + 1, type: 'tax_invoice', id: id));
  }

  /// Puts an entry of a type this app does not know on the feed.
  void addForeignChange(String type, String id) {
    final position = feed.length + 1;
    feed.add((position: position, type: type, id: id));
    foreign[position] = {'id': id, 'kind': 'future'};
  }

  /// The order records, by ID.
  Map<String, Map<String, Object?>> get orders => {
    for (final MapEntry(:key, :value) in records.entries)
      if (key.$1 == RecordType.order) key.$2: value,
  };

  ResponseBody _changes(RequestOptions options) {
    final cursor = options.uri.queryParameters['cursor'];
    final limit = int.tryParse(options.uri.queryParameters['limit'] ?? '');
    cursors.add(cursor);
    if (cursor != null) {
      if (expireNextCursor) {
        expireNextCursor = false;
        return problemBody(410, 'cursor_expired');
      }
      final after = cursor.startsWith('c')
          ? int.tryParse(cursor.substring(1))
          : null;
      if (refuseNextCursor || after == null || after > feed.length) {
        refuseNextCursor = false;
        return problemBody(422, 'invalid_cursor');
      }
      final size = limit == null || limit > pageSize ? pageSize : limit;
      final page = feed.skip(after).take(size).toList();
      final end = page.isEmpty ? after : page.last.position;
      return jsonBody(200, {
        'changes': [
          for (final entry in page)
            {
              'type': entry.type,
              'id': entry.id,
              'document': _documentAt(entry),
            },
        ],
        'next_cursor': 'c$end',
        'has_more': end < feed.length,
        'snapshot': false,
        'catalog_version': catalogVersion,
      });
    }
    // The snapshot: what a device starting fresh needs, one page.
    final days =
        [
          for (final MapEntry(:key, :value) in records.entries)
            if (key.$1 == RecordType.businessDay) (key.$2, value),
        ]..sort(
          (a, b) => (a.$2['business_date']! as String).compareTo(
            b.$2['business_date']! as String,
          ),
        );
    return jsonBody(200, {
      'changes': [
        for (final (index, (id, day)) in days.indexed)
          if (day['status'] == 'open' || index == days.length - 1)
            {'type': 'business_day', 'id': id, 'document': day},
        for (final MapEntry(:key, :value) in records.entries)
          if (key.$1 == RecordType.drawerSession && value['status'] == 'open')
            {'type': 'drawer_session', 'id': key.$2, 'document': value},
        for (final MapEntry(:key, :value) in records.entries)
          if (key.$1 == RecordType.clockEntry &&
              value['clocked_out_at'] == null)
            {'type': 'clock_entry', 'id': key.$2, 'document': value},
        for (final MapEntry(:key, :value) in records.entries)
          if (key.$1 == RecordType.trainingSession && value['ended_at'] == null)
            {'type': 'training_session', 'id': key.$2, 'document': value},
        for (final MapEntry(:key, :value) in records.entries)
          if (key.$1 == RecordType.order &&
              (value['status'] == 'open' || value['status'] == 'held'))
            {'type': 'order', 'id': key.$2, 'document': value},
        // The server's: those of the orders it carries and those changed in
        // the last day; here, all of them.
        for (final MapEntry(key: id, value: invoice) in taxInvoices.entries)
          {'type': 'tax_invoice', 'id': id, 'document': invoice},
      ],
      'next_cursor': 'c${feed.length}',
      'has_more': false,
      'snapshot': true,
      'catalog_version': catalogVersion,
    });
  }

  Map<String, Object?> _documentAt(FeedEntry entry) =>
      foreign[entry.position] ??
      (entry.type == 'tax_invoice'
          ? taxInvoices[entry.id]!
          : records[(RecordType.values.byValue(entry.type), entry.id)]!);
}

/// A `tax_invoice` feed record (`tax-invoice.schema.json`): an invoice,
/// requested unless said otherwise. [problem] is its `problem.code`, with
/// [errors] as LHDN's `{code, target}` pairs.
Map<String, Object?> taxInvoiceJson({
  required String id,
  required String orderId,
  String status = 'requested',
  String kind = 'invoice',
  String? refundId,
  String? number,
  int total = 0,
  String? issuedAt,
  String? validatedAt,
  String? validationUrl,
  String? viewUrl,
  String? problem,
  List<({String code, String target})> errors = const [],
}) => {
  'id': id,
  'order_id': orderId,
  'kind': kind,
  'refund_id': refundId,
  'number': number,
  'status': status,
  'total': total,
  'issued_at': issuedAt,
  'validated_at': validatedAt,
  'validation_url': validationUrl,
  'view_url': viewUrl,
  'problem': problem == null
      ? null
      : {
          'code': problem,
          'errors': [
            for (final error in errors)
              {'code': error.code, 'target': error.target},
          ],
        },
};
