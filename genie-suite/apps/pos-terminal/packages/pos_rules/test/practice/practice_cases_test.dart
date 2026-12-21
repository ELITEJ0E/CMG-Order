import '../sync/support/sync_cases.dart';

/// The tablet's own cases of practice orders (T16), through the envelope and
/// `SyncReducers`, as its practice store applies them.
void main() {
  for (final file in practiceFiles) {
    testCases(file, folder: practiceDirectory, practice: true);
  }
}
