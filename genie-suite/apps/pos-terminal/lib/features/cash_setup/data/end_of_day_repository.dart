import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart' as api;

part 'end_of_day_repository.g.dart';

/// What `GET business-days/{date}/end-of-day` answers: the day, its status
/// (`open` or `closed`), the checks in the server's order and the day's
/// summary, read through `pos_rules`' documents.
@immutable
final class EndOfDayAnswer {
  new({
    required this.businessDate,
    required this.status,
    required List<EndOfDayCheck> checks,
    required this.summary,
  }) : checks = List.unmodifiable(checks);

  final String businessDate;
  final String status;
  final List<EndOfDayCheck> checks;
  final DaySummary summary;
}

/// Why closing the day failed (`POST business-days/{date}/close`, call 12).
sealed class CloseFailure implements Exception {
  const new();
}

/// 409 `end_of_day_blocked`: a blocking check fails now that did not when
/// the day was last checked, and no reason was given.
final class CloseBlocked extends CloseFailure {
  const new();
}

/// 409 `day_already_closed`: another device (or a lost answer) closed it.
final class CloseAlreadyClosed extends CloseFailure {
  const new();
}

/// 404 `day_not_open`.
final class CloseNotOpen extends CloseFailure {
  const new();
}

/// 403 `manager_approval_required`: the approver may not close the day.
final class CloseNotAllowed extends CloseFailure {
  const new();
}

/// No answer: closing the day needs a connection.
final class CloseOffline extends CloseFailure {
  const new();
}

/// 409 `training_mode`: the counter is in training (call 24's backstop).
final class CloseInTraining extends CloseFailure {
  const new();
}

/// Any other failure: [failure] says what.
final class CloseFailed extends CloseFailure {
  const new(this.failure);

  final ApiFailure failure;
}

/// End of day, the Z-reports and the summary report on the server (B7):
/// they are read and closed there only, never computed here. Every call
/// throws an [ApiFailure] (a body the documents cannot read is an
/// [ApiBadResponse]), except [close], which throws a [CloseFailure].
class EndOfDayRepository {
  new(this._api);

  final api.TerminalApi _api;

  /// The day's checks and summary.
  Future<EndOfDayAnswer> endOfDay(String date) async {
    final response = await apiCall(
      () => _api.businessDay.terminalBusinessDaysEndOfDay(date: date),
    );
    final body = response.data!;
    return _read<EndOfDayAnswer>(
      () => EndOfDayAnswer(
        businessDate: body.businessDate,
        status: body.status.toJson(),
        checks: [
          for (final check in body.checks)
            EndOfDayCheck.fromJson(check.toJson()),
        ],
        summary: DaySummary.fromJson(body.summary),
      ),
    );
  }

  /// Closes the day as [staffId], approved by [approverId], with the
  /// [reason] shown when a blocking check fails. [idempotencyKey] is the
  /// attempt's: the same key retries the same close.
  Future<ZReport> close(
    String date, {
    required String staffId,
    required String approverId,
    required String? reason,
    required String idempotencyKey,
  }) async {
    try {
      final response = await apiCall(
        () => _api.businessDay.terminalBusinessDaysClose(
          date: date,
          idempotencyKey: idempotencyKey,
          body: api.TerminalBusinessDaysCloseRequest(
            staffId: staffId,
            approval: api.TerminalBusinessDaysCloseRequestApproval(
              staffId: approverId,
              permission: api
                  .TerminalBusinessDaysCloseRequestApprovalPermission
                  .closeBusinessDay,
            ),
            reason: reason,
          ),
        ),
      );
      return _read<ZReport>(() => ZReport.fromJson(response.data!.toJson()));
    } on ApiUnreachable {
      throw const CloseOffline();
    } on ApiProblem catch (problem) {
      throw switch (problem.code) {
        'end_of_day_blocked' => const CloseBlocked(),
        'day_already_closed' => const CloseAlreadyClosed(),
        'day_not_open' => const CloseNotOpen(),
        'manager_approval_required' => const CloseNotAllowed(),
        'training_mode' => const CloseInTraining(),
        _ => CloseFailed(problem),
      };
    } on ApiFailure catch (failure) {
      throw CloseFailed(failure);
    }
  }

  /// The day's Z-reports, oldest first (a supplementary one after the
  /// first); empty while it has none.
  Future<List<ZReport>> zReports(String date) async {
    final response = await apiCall(
      () => _api.businessDay.terminalBusinessDaysZReports(date: date),
    );
    return _read<List<ZReport>>(
      () => [
        for (final report in response.data!.data)
          ZReport.fromJson(report.toJson()),
      ],
    );
  }

  /// The day's summary report, of all counters or of [counterId]'s.
  Future<DaySummary> summary({required String date, String? counterId}) async {
    final response = await apiCall(
      () => _api.report.terminalReportsSummary(date: date, counter: counterId),
    );
    return _read<DaySummary>(
      () => DaySummary.fromJson(response.data!.toJson()),
    );
  }

  /// [read], a body the documents cannot read being an [ApiBadResponse].
  static T _read<T>(T Function() read) {
    try {
      return read();
    } on FormatException {
      throw const ApiBadResponse(status: null);
    }
  }
}

@Riverpod(keepAlive: true)
EndOfDayRepository endOfDayRepository(Ref ref) =>
    EndOfDayRepository(ref.watch(terminalApiProvider));
