/// The POS terminal API's client, generated from the pinned `openapi.json`.
///
/// `TerminalApi(dio)` gives one client per tag (`pairDevice`, `device`,
/// `staff`, `time`, `catalog`, `sync2`); each method answers the 2xx
/// `Response<T>`, and any other status is Dio's error. How to update it:
/// this package's README.
library;

export 'src/generated/terminal_api.dart';
