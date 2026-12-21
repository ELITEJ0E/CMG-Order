import '../support/sync_cases.dart';

/// `apps/pos/resources/contracts/sync/cases/payments.json`, through the envelope
/// and `SyncReducers.apply`.
void main() => testCases('payments');
