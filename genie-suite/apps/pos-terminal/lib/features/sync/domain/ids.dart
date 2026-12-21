import 'package:uuid/uuid.dart';

/// A new ID for something this device makes (a command, an order, a line):
/// a UUIDv7 in lowercase, as the sync contract asks. Time-ordered, so the
/// server's indexes stay tidy.
String newId() => const Uuid().v7().toLowerCase();
