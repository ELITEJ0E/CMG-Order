/// The four pages of the navigation, in the order the bar and the rail show
/// them. Each is a branch of the router's shell, so a page keeps its state
/// while another is open.
enum ShellTab {
  tables('/tables'),
  takeaway('/takeaway'),
  orders('/orders'),
  cashSetup('/cash-setup');

  new(this.path);

  /// The page's route.
  final String path;
}
