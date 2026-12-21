import '../support/sync_cases.dart';

/// `apps/pos/resources/contracts/sync/cases/merge.json` (record
/// `order_merge`), through the envelope and `SyncReducers.applyMerge`.
void main() => testCases('merge');
