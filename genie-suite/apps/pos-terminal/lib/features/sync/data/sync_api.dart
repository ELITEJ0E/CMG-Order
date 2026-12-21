import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/network/device_token.dart';
import 'package:pos_terminal/core/network/update_required.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart';

part 'sync_api.g.dart';

/// What a push of a batch got back.
@immutable
sealed class PushAnswer {
  const new();
}

/// Every command answered (up to a `sequence_gap`, which stops the batch).
final class PushAnswered extends PushAnswer {
  const new(this.batch);

  final BatchResultResource batch;
}

/// The batch as a whole refused (422): nothing in it was taken.
final class PushRefused extends PushAnswer {
  const new(this.problem);

  final ApiProblem problem;
}

/// No answer, or one that says nothing of the commands (a timeout, a 5xx, a
/// 429): any of them may have been taken, so the same batch goes again.
final class PushUnanswered extends PushAnswer {
  const new(this.failure);

  final ApiFailure failure;
}

/// The device token is revoked (the interceptor unpairs the device).
final class PushRevoked extends PushAnswer {
  const new();
}

/// What a read of the change feed got back.
@immutable
sealed class PullAnswer {
  const new();
}

final class PullPage extends PullAnswer {
  const new(this.page);

  final FeedPageResource page;
}

/// 410 `cursor_expired`: the changes after the cursor were pruned. Send the
/// outbox, then take a snapshot.
final class PullCursorExpired extends PullAnswer {
  const new();
}

/// 422 `invalid_cursor`: not a cursor of this outlet's feed. Take a snapshot.
final class PullInvalidCursor extends PullAnswer {
  const new();
}

final class PullUnanswered extends PullAnswer {
  const new(this.failure);

  final ApiFailure failure;
}

final class PullRevoked extends PullAnswer {
  const new();
}

/// 426 `app_update_required`: this build is below the backend's minimum, so
/// it gets no feed. Not a failure to retry, and not the push's concern.
final class PullUpdateRequired extends PullAnswer {
  const new();
}

/// The sync endpoints, with their answers as the engine acts on them.
class SyncApi {
  new(this._api);

  final TerminalApi _api;

  /// The largest batch the server takes.
  static const maxBatch = 100;

  /// The most changes asked for per page.
  static const pageSize = 500;

  /// Sends [envelopes], in sequence order.
  Future<PushAnswer> push(List<CommandEnvelope> envelopes) async {
    try {
      final response = await apiCall(
        () => _api.sync2.terminalSyncCommands(
          body: TerminalSyncCommandsRequest(
            commands: [
              for (final envelope in envelopes)
                TerminalSyncCommandsRequestCommandsItem(
                  commandId: envelope.commandId,
                  sequence: envelope.sequence,
                  additionalProperties: {
                    for (final MapEntry(:key, :value)
                        in envelope.toJson().entries)
                      if (key != 'command_id' && key != 'sequence') key: value,
                  },
                ),
            ],
          ),
        ),
      );
      return PushAnswered(response.data!);
    } on ApiProblem catch (problem) {
      if (_revoked(problem)) return const PushRevoked();
      if (problem.status == 422) return PushRefused(problem);
      return PushUnanswered(problem);
    } on ApiFailure catch (failure) {
      return PushUnanswered(failure);
    }
  }

  /// Reads the feed after [cursor], or a snapshot without one.
  Future<PullAnswer> changes(String? cursor) async {
    try {
      final response = await apiCall(
        () => _api.sync2.terminalSyncChanges(cursor: cursor, limit: pageSize),
      );
      return PullPage(response.data!);
    } on ApiProblem catch (problem) {
      if (_revoked(problem)) return const PullRevoked();
      if (isAppUpdateRequired(problem)) return const PullUpdateRequired();
      if (problem.status == 410) return const PullCursorExpired();
      if (problem.status == 422) return const PullInvalidCursor();
      return PullUnanswered(problem);
    } on ApiFailure catch (failure) {
      return PullUnanswered(failure);
    }
  }

  static bool _revoked(ApiProblem problem) =>
      problem.status == 401 && problem.code == invalidDeviceTokenCode;
}

@Riverpod(keepAlive: true)
SyncApi syncApi(Ref ref) => SyncApi(ref.watch(terminalApiProvider));
