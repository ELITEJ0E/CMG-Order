/// The sections of the Cash & Setup hub, in the sub-rail's order: each a
/// child route of `/cash-setup` (Current drawer is the branch's root).
enum CashSetupSection {
  /// Current drawer (f06 / g11): the counter's drawer and its actions.
  drawer(''),

  /// Drawer history (g13): the day's movements.
  history('history'),

  /// End of day (g01, g07, g08), and the Day closed card (g02, g10).
  endOfDay('end-of-day'),

  /// Devices (g06).
  devices('devices'),

  /// Counter & modes (g04 / g14).
  counter('counter');

  new(this.segment);

  /// The branch root's path, as `ShellTab.cashSetup.path`.
  static const root = '/cash-setup';

  /// The child route's path under [root]; empty for Current drawer.
  final String segment;

  /// The full location: `/cash-setup`, `/cash-setup/history`, ….
  String get path => segment.isEmpty ? root : '$root/$segment';

  /// Whether the sub-rail draws this under "Cash management" (else
  /// "Manager settings").
  bool get isCashManagement => index <= endOfDay.index;

  /// The section a [location] (a router path, query and all) shows; null
  /// for one outside Cash & Setup. A path under a section (none yet) is
  /// that section's.
  static CashSetupSection? of(String location) {
    final path = Uri.parse(location).path;
    if (path != root && !path.startsWith('$root/')) return null;
    final rest = path.length > root.length
        ? path.substring(root.length + 1).split('/').first
        : '';
    for (final section in values) {
      if (section.segment == rest) return section;
    }
    return null;
  }
}
