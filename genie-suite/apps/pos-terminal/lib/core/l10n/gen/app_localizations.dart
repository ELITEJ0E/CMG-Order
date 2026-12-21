import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:material_ui/material_ui.dart' show GlobalMaterialLocalizations;
import 'package:intl/intl.dart' as intl;

import 'app_localizations_en.dart';
import 'app_localizations_ms.dart';
import 'app_localizations_zh.dart';

// ignore_for_file: type=lint

/// Callers can lookup localized strings with an instance of AppLocalizations
/// returned by `AppLocalizations.of(context)`.
///
/// Applications need to include `AppLocalizations.delegate()` in their app's
/// `localizationDelegates` list, and the locales they support in the app's
/// `supportedLocales` list. For example:
///
/// ```dart
/// import 'gen/app_localizations.dart';
///
/// return MaterialApp(
///   localizationsDelegates: AppLocalizations.localizationsDelegates,
///   supportedLocales: AppLocalizations.supportedLocales,
///   home: MyApplicationHome(),
/// );
/// ```
///
/// ## Update pubspec.yaml
///
/// Please make sure to update your pubspec.yaml to include the following
/// packages:
///
/// ```yaml
/// dependencies:
///   # Internationalization support.
///   flutter_localizations:
///     sdk: flutter
///   intl: any # Use the pinned version from flutter_localizations
///
///   # Rest of dependencies
/// ```
///
/// ## iOS Applications
///
/// iOS applications define key application metadata, including supported
/// locales, in an Info.plist file that is built into the application bundle.
/// To configure the locales supported by your app, you’ll need to edit this
/// file.
///
/// First, open your project’s ios/Runner.xcworkspace Xcode workspace file.
/// Then, in the Project Navigator, open the Info.plist file under the Runner
/// project’s Runner folder.
///
/// Next, select the Information Property List item, select Add Item from the
/// Editor menu, then select Localizations from the pop-up menu.
///
/// Select and expand the newly-created Localizations item then, for each
/// locale your application supports, add a new item and select the locale
/// you wish to add from the pop-up menu in the Value field. This list should
/// be consistent with the languages listed in the AppLocalizations.supportedLocales
/// property.
abstract class AppLocalizations {
  AppLocalizations(String locale)
    : localeName = intl.Intl.canonicalizedLocale(locale.toString());

  final String localeName;

  static AppLocalizations of(BuildContext context) {
    return Localizations.of<AppLocalizations>(context, AppLocalizations)!;
  }

  static const LocalizationsDelegate<AppLocalizations> delegate =
      _AppLocalizationsDelegate();

  /// A list of this localizations delegate along with the default localizations
  /// delegates.
  ///
  /// Returns a list of localizations delegates containing this delegate along with
  /// GlobalMaterialLocalizations.delegates.
  ///
  /// Additional delegates can be added by appending to this list in
  /// MaterialApp. This list does not have to be used at all if a custom list
  /// of delegates is preferred or required.
  static const List<LocalizationsDelegate<dynamic>> localizationsDelegates =
      <LocalizationsDelegate<dynamic>>[
        delegate,
        ...GlobalMaterialLocalizations.delegates,
      ];

  /// A list of this localizations delegate's supported locales.
  static const List<Locale> supportedLocales = <Locale>[
    Locale('en'),
    Locale('ms'),
    Locale('zh'),
  ];

  /// The app's name in the task switcher.
  ///
  /// In en, this message translates to:
  /// **'Genie POS'**
  String get appTitle;

  /// Top bar and side rail tab: the floor plan of tables.
  ///
  /// In en, this message translates to:
  /// **'Tables'**
  String get navTables;

  /// Top bar and side rail tab: a counter order, paid first.
  ///
  /// In en, this message translates to:
  /// **'Takeaway'**
  String get navTakeaway;

  /// Top bar and side rail tab: incoming online orders, the queue and the order history.
  ///
  /// In en, this message translates to:
  /// **'Orders'**
  String get navOrders;

  /// Top bar tab: the cash drawer, end of day, devices and the counter's settings.
  ///
  /// In en, this message translates to:
  /// **'Cash & Setup'**
  String get navCashSetup;

  /// The same tab as navCashSetup, in the side rail, which has no room for the long name.
  ///
  /// In en, this message translates to:
  /// **'Setup'**
  String get navCashSetupShort;

  /// Button: lock the POS, back to the staff sign-in.
  ///
  /// In en, this message translates to:
  /// **'Lock'**
  String get navLock;

  /// Screen reader label of the navigation (top bar or side rail).
  ///
  /// In en, this message translates to:
  /// **'Pages'**
  String get navPages;

  /// Screen reader label of the count badge on the Orders tab.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 new order} other{{count} new orders}}'**
  String navOrdersBadge(int count);

  /// Connection status in the top bar: the backend answered recently.
  ///
  /// In en, this message translates to:
  /// **'Online'**
  String get statusOnline;

  /// Connection status in the top bar: the backend has not answered for a while.
  ///
  /// In en, this message translates to:
  /// **'Offline'**
  String get statusOffline;

  /// Connection status in the top bar while offline with orders waiting to sync; count is how many.
  ///
  /// In en, this message translates to:
  /// **'Offline ({count})'**
  String statusOfflinePending(int count);

  /// Connection status while the first check since the app started is still running.
  ///
  /// In en, this message translates to:
  /// **'Connecting'**
  String get statusConnecting;

  /// Banner under the top bar while training mode is on.
  ///
  /// In en, this message translates to:
  /// **'Training mode: practice orders won\'t count as sales or open the cash drawer'**
  String get bannerTraining;

  /// Banner under the top bar while the POS is offline. time is a clock time such as 2:28 pm; pending counts the orders not yet sent to the server.
  ///
  /// In en, this message translates to:
  /// **'{pending, plural, =0{Offline since {time}. Cash and kitchen printing still work.} =1{Offline since {time}. Cash and kitchen printing still work, and 1 order is waiting to sync.} other{Offline since {time}. Cash and kitchen printing still work, and {pending} orders are waiting to sync.}}'**
  String bannerOffline(int pending, String time);

  /// The one banner shown when training mode is on and the POS is offline.
  ///
  /// In en, this message translates to:
  /// **'{pending, plural, =0{Training mode, offline since {time}.} =1{Training mode, offline since {time}. 1 order waiting to sync.} other{Training mode, offline since {time}. {pending} orders waiting to sync.}}'**
  String bannerTrainingOffline(int pending, String time);

  /// Button on the training banner: turn training mode off.
  ///
  /// In en, this message translates to:
  /// **'End training'**
  String get bannerEndTraining;

  /// Button on a toast: take back what was just done.
  ///
  /// In en, this message translates to:
  /// **'Undo'**
  String get toastUndo;

  /// Screen reader label of a dialog's close (×) button.
  ///
  /// In en, this message translates to:
  /// **'Close'**
  String get dialogClose;

  /// Heading of the counter's settings in Cash & Setup.
  ///
  /// In en, this message translates to:
  /// **'Counter & modes'**
  String get settingsCounterModes;

  /// Setting: the language of the POS on this device.
  ///
  /// In en, this message translates to:
  /// **'Language'**
  String get settingsLanguage;

  /// Setting: where the navigation sits, a bar on top or a rail on the left.
  ///
  /// In en, this message translates to:
  /// **'Layout'**
  String get settingsLayout;

  /// Layout option: the navigation is a bar across the top.
  ///
  /// In en, this message translates to:
  /// **'Top bar'**
  String get settingsLayoutTopBar;

  /// Layout option: the navigation is a dark rail on the left.
  ///
  /// In en, this message translates to:
  /// **'Side rail'**
  String get settingsLayoutSideRail;

  /// Button: close a dialog or a list without doing anything.
  ///
  /// In en, this message translates to:
  /// **'Cancel'**
  String get actionCancel;

  /// PIN keypad key: empty the PIN typed so far.
  ///
  /// In en, this message translates to:
  /// **'Clear'**
  String get pinClear;

  /// Screen reader label of the PIN keypad's delete key (⌫).
  ///
  /// In en, this message translates to:
  /// **'Delete'**
  String get pinDelete;

  /// Screen reader label of a PIN's dots.
  ///
  /// In en, this message translates to:
  /// **'{filled} of {length} digits entered'**
  String pinDotsLabel(int filled, int length);

  /// Under the PIN dots after a wrong PIN.
  ///
  /// In en, this message translates to:
  /// **'{triesLeft, plural, =1{Wrong PIN, 1 try left} other{Wrong PIN, {triesLeft} tries left}}'**
  String pinWrong(int triesLeft);

  /// Lock screen, after three wrong PINs: the keypad is locked until someone else is picked.
  ///
  /// In en, this message translates to:
  /// **'Too many tries. Ask a manager to sign you in.'**
  String get pinLocked;

  /// A staff role.
  ///
  /// In en, this message translates to:
  /// **'Cashier'**
  String get roleCashier;

  /// A staff role.
  ///
  /// In en, this message translates to:
  /// **'Kitchen Crew'**
  String get roleKitchenCrew;

  /// A staff role.
  ///
  /// In en, this message translates to:
  /// **'Assistant Manager'**
  String get roleAssistantManager;

  /// A staff role.
  ///
  /// In en, this message translates to:
  /// **'Outlet Manager'**
  String get roleOutletManager;

  /// Lock screen pill: a business day is open.
  ///
  /// In en, this message translates to:
  /// **'Business day open'**
  String get lockDayOpen;

  /// Lock screen pill: an earlier business day was never closed. weekday is a day's name.
  ///
  /// In en, this message translates to:
  /// **'{weekday} still open'**
  String lockDayStillOpen(String weekday);

  /// Lock screen pill and the closed card's title: no business day is open.
  ///
  /// In en, this message translates to:
  /// **'Business day closed'**
  String get lockDayClosed;

  /// Lock screen, under the clock while no day is open. day is a short date.
  ///
  /// In en, this message translates to:
  /// **'Next business day: {day}'**
  String lockNextDay(String day);

  /// Lock screen figure.
  ///
  /// In en, this message translates to:
  /// **'Occupied tables'**
  String get lockKpiTables;

  /// Lock screen figure: online orders waiting to be accepted.
  ///
  /// In en, this message translates to:
  /// **'Pending online'**
  String get lockKpiOnline;

  /// Lock screen figure: orders the kitchen is making.
  ///
  /// In en, this message translates to:
  /// **'In kitchen queue'**
  String get lockKpiKitchen;

  /// Lock screen figure: staff clocked in.
  ///
  /// In en, this message translates to:
  /// **'Staff on shift'**
  String get lockKpiStaff;

  /// A lock screen figure not known yet.
  ///
  /// In en, this message translates to:
  /// **'–'**
  String get lockKpiNone;

  /// Lock screen, on the picked person's pill: pick someone else.
  ///
  /// In en, this message translates to:
  /// **'Switch'**
  String get lockSwitch;

  /// Screen reader label of the picked person's pill on the lock screen.
  ///
  /// In en, this message translates to:
  /// **'Signing in as {name}. Tap to pick someone else.'**
  String lockSwitchLabel(String name);

  /// Lock screen with an empty staff list.
  ///
  /// In en, this message translates to:
  /// **'No staff on this tablet yet. The staff list loads once the tablet is online.'**
  String get lockNoStaff;

  /// Lock screen, an earlier business day never closed: title.
  ///
  /// In en, this message translates to:
  /// **'{weekday} is still open'**
  String lockPreviousDayTitle(String weekday);

  /// Lock screen, an earlier business day never closed: what to do.
  ///
  /// In en, this message translates to:
  /// **'Ask a manager to close {day} before signing in.'**
  String lockPreviousDayBody(String day);

  /// Button: a manager closes the earlier business day.
  ///
  /// In en, this message translates to:
  /// **'Close {weekday}'**
  String lockPreviousDayClose(String weekday);

  /// Lock screen footer button: the day's summary report.
  ///
  /// In en, this message translates to:
  /// **'Summary report'**
  String get lockSummaryReport;

  /// Lock screen footer button: close the business day.
  ///
  /// In en, this message translates to:
  /// **'End of day'**
  String get lockEndOfDay;

  /// Manager approval, what is approved: closing an earlier day.
  ///
  /// In en, this message translates to:
  /// **'Close the business day of {day}, so staff can sign in.'**
  String closeDayWhat(String day);

  /// Manager approval's commit button, closing a day.
  ///
  /// In en, this message translates to:
  /// **'Approve end of day'**
  String get approveEndOfDay;

  /// Manager approval, what is approved: opening a day.
  ///
  /// In en, this message translates to:
  /// **'Open business day ({day})'**
  String openDayWhat(String day);

  /// Manager approval's commit button, opening a day.
  ///
  /// In en, this message translates to:
  /// **'Approve and open'**
  String get approveAndOpen;

  /// Toast after a manager opens a business day.
  ///
  /// In en, this message translates to:
  /// **'Business day open: {day}'**
  String dayOpenedToast(String day);

  /// The closed card (in place of Tables and Takeaway).
  ///
  /// In en, this message translates to:
  /// **'{day} is closed. Open the next business day to take orders.'**
  String dayClosedBody(String day);

  /// The closed card before the outlet's first business day.
  ///
  /// In en, this message translates to:
  /// **'No business day is open yet. Open one to take orders.'**
  String get dayClosedFirst;

  /// Button on the closed card.
  ///
  /// In en, this message translates to:
  /// **'Open business day ({day})'**
  String dayClosedOpen(String day);

  /// Title of the manager approval dialog.
  ///
  /// In en, this message translates to:
  /// **'Manager approval'**
  String get approvalTitle;

  /// Manager approval, step 1: pick a reason.
  ///
  /// In en, this message translates to:
  /// **'Reason'**
  String get approvalReason;

  /// Pill on the reason step until one is picked.
  ///
  /// In en, this message translates to:
  /// **'Required'**
  String get approvalRequired;

  /// Pill on the reason step once one is picked.
  ///
  /// In en, this message translates to:
  /// **'Selected'**
  String get approvalSelected;

  /// Manager approval, the PIN step.
  ///
  /// In en, this message translates to:
  /// **'Manager PIN'**
  String get approvalManagerPin;

  /// Manager approval's commit button.
  ///
  /// In en, this message translates to:
  /// **'Approve'**
  String get approvalApprove;

  /// Manager approval, after three wrong PINs for one manager.
  ///
  /// In en, this message translates to:
  /// **'Too many tries. Pick another manager.'**
  String get approvalLocked;

  /// Manager approval with no staff holding the permission.
  ///
  /// In en, this message translates to:
  /// **'No one on this tablet\'s staff list can approve this.'**
  String get approvalNoManagers;

  /// Manager approval's commit button, starting training mode.
  ///
  /// In en, this message translates to:
  /// **'Approve training mode'**
  String get approveTraining;

  /// Manager approval, what is approved: training mode.
  ///
  /// In en, this message translates to:
  /// **'Start training mode on {counter}.'**
  String trainingWhat(String counter);

  /// Staff menu row, and the change-PIN dialog's title.
  ///
  /// In en, this message translates to:
  /// **'Change my PIN'**
  String get staffMenuChangePin;

  /// Staff menu row and lock screen footer button.
  ///
  /// In en, this message translates to:
  /// **'Clock in / out'**
  String get staffMenuClock;

  /// Change PIN, step 1.
  ///
  /// In en, this message translates to:
  /// **'Current PIN'**
  String get changePinCurrent;

  /// Change PIN, step 2.
  ///
  /// In en, this message translates to:
  /// **'New PIN'**
  String get changePinNew;

  /// Change PIN, step 3.
  ///
  /// In en, this message translates to:
  /// **'Confirm new PIN'**
  String get changePinConfirm;

  /// Change PIN, note under the steps.
  ///
  /// In en, this message translates to:
  /// **'6 digits. Forgotten PINs can be reset in Back Office.'**
  String get changePinNote;

  /// Change PIN, while offline.
  ///
  /// In en, this message translates to:
  /// **'Changing a PIN needs a connection.'**
  String get changePinOffline;

  /// Change PIN: the confirmation differs.
  ///
  /// In en, this message translates to:
  /// **'Doesn\'t match the new PIN.'**
  String get changePinMismatch;

  /// Change PIN's commit button.
  ///
  /// In en, this message translates to:
  /// **'Save new PIN'**
  String get changePinSave;

  /// Toast after changing a PIN.
  ///
  /// In en, this message translates to:
  /// **'PIN changed'**
  String get changePinDone;

  /// Change PIN: the server says the current PIN is wrong.
  ///
  /// In en, this message translates to:
  /// **'{triesLeft, plural, =0{Wrong current PIN. Changing your PIN is now locked for a few minutes.} =1{Wrong current PIN, 1 try left} other{Wrong current PIN, {triesLeft} tries left}}'**
  String changePinWrongCurrent(int triesLeft);

  /// Change PIN: locked after too many wrong current PINs.
  ///
  /// In en, this message translates to:
  /// **'{minutes, plural, =1{Too many wrong PINs. Try again in 1 minute.} other{Too many wrong PINs. Try again in {minutes} minutes.}}'**
  String changePinLocked(int minutes);

  /// Change PIN: no answer, and the fresh staff list shows the old PIN.
  ///
  /// In en, this message translates to:
  /// **'Your PIN was not changed. Try again.'**
  String get changePinNotChanged;

  /// Change PIN: no answer, and the staff list could not be checked.
  ///
  /// In en, this message translates to:
  /// **'No answer from the server. Your PIN may have changed: try it once you are online.'**
  String get changePinNoAnswer;

  /// Change PIN: an error the app has no words for. code is the server's error code.
  ///
  /// In en, this message translates to:
  /// **'Couldn\'t change the PIN ({code}).'**
  String changePinFailed(String code);

  /// Change PIN: the new PIN is not 6 digits.
  ///
  /// In en, this message translates to:
  /// **'A PIN is 6 digits.'**
  String get pinRuleSixDigits;

  /// Change PIN: the new PIN is one digit six times.
  ///
  /// In en, this message translates to:
  /// **'Use different digits, not one repeated.'**
  String get pinRuleSameDigit;

  /// Change PIN: the new PIN is a run of digits.
  ///
  /// In en, this message translates to:
  /// **'Not a run like 123456 or 654321.'**
  String get pinRuleSequential;

  /// Pairing, the left panel's title.
  ///
  /// In en, this message translates to:
  /// **'Set up this tablet'**
  String get pairingBrandTitle;

  /// Pairing, step 1.
  ///
  /// In en, this message translates to:
  /// **'In the Back Office, open Devices.'**
  String get pairingStep1;

  /// Pairing, step 2.
  ///
  /// In en, this message translates to:
  /// **'Pick this tablet\'s counter and make a pairing code.'**
  String get pairingStep2;

  /// Pairing, step 3.
  ///
  /// In en, this message translates to:
  /// **'Type the code here. It works once, for 10 minutes.'**
  String get pairingStep3;

  /// Pairing, the left panel's footnote.
  ///
  /// In en, this message translates to:
  /// **'A tablet is paired once. To move it to another counter, revoke it in the Back Office and pair it again.'**
  String get pairingBrandFoot;

  /// Pairing, the card's title.
  ///
  /// In en, this message translates to:
  /// **'Pair this tablet'**
  String get pairingTitle;

  /// Pairing, under the title.
  ///
  /// In en, this message translates to:
  /// **'Enter the 8-character code the Back Office shows.'**
  String get pairingBody;

  /// Pairing code field's hint.
  ///
  /// In en, this message translates to:
  /// **'8 characters'**
  String get pairingHint;

  /// Pairing's commit button.
  ///
  /// In en, this message translates to:
  /// **'Pair tablet'**
  String get pairingPair;

  /// Pairing's commit button while the request runs.
  ///
  /// In en, this message translates to:
  /// **'Pairing…'**
  String get pairingBusy;

  /// Pairing done: title.
  ///
  /// In en, this message translates to:
  /// **'Tablet paired'**
  String get pairingDoneTitle;

  /// Pairing done: what the tablet was paired as.
  ///
  /// In en, this message translates to:
  /// **'This tablet is {counter} at {outlet}.'**
  String pairingDoneBody(String counter, String outlet);

  /// Pairing done: on to the lock screen.
  ///
  /// In en, this message translates to:
  /// **'Continue'**
  String get pairingContinue;

  /// Pairing failed: the code is wrong, used or expired.
  ///
  /// In en, this message translates to:
  /// **'That code doesn\'t work. A code works once, for 10 minutes: make a new one in the Back Office.'**
  String get pairingErrorInvalid;

  /// Pairing failed: one tablet per counter.
  ///
  /// In en, this message translates to:
  /// **'That counter already has a tablet. Revoke the old tablet in the Back Office (Devices) first, then make a new code.'**
  String get pairingErrorCounterHasDevice;

  /// Pairing failed: the tenant has no POS entitlement.
  ///
  /// In en, this message translates to:
  /// **'This business doesn\'t have Genie POS. Ask your administrator.'**
  String get pairingErrorNotEntitled;

  /// Pairing failed: rate limited.
  ///
  /// In en, this message translates to:
  /// **'Too many tries. Wait a minute, then try again.'**
  String get pairingErrorTooMany;

  /// Pairing failed: no answer.
  ///
  /// In en, this message translates to:
  /// **'Can\'t reach Genie. Check the tablet\'s Wi-Fi, then try again.'**
  String get pairingErrorOffline;

  /// Pairing failed for another reason. code is the server's error code or status.
  ///
  /// In en, this message translates to:
  /// **'Pairing didn\'t work ({code}). Try again.'**
  String pairingErrorOther(String code);

  /// Toast when the connection comes back and the orders made offline have been sent; count is how many orders.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{Back online, 1 order synced} other{Back online, {count} orders synced}}'**
  String syncBackOnline(int count);

  /// Banner while the server refused this tablet's outbox and sending has stopped: a manager must look at the device in the Back Office.
  ///
  /// In en, this message translates to:
  /// **'Orders aren\'t syncing. A manager can check Devices.'**
  String get bannerSyncBlocked;

  /// Banner and lock-screen line while the server says this build is older than its minimum: the till keeps selling and sending, but no longer receives changes.
  ///
  /// In en, this message translates to:
  /// **'Update the app. Sales still sync.'**
  String get bannerUpdateRequired;

  /// Toast when opening the business day is refused on the tablet; code is the refusal's code, for support.
  ///
  /// In en, this message translates to:
  /// **'Couldn\'t open the business day ({code}).'**
  String dayOpenFailed(String code);

  /// Cash & Setup row: the menu (catalogue) kept on this tablet, and when it was last checked.
  ///
  /// In en, this message translates to:
  /// **'Menu sync'**
  String get settingsMenuSync;

  /// Under Menu sync: when the menu was last checked against the server.
  ///
  /// In en, this message translates to:
  /// **'Synced {time}'**
  String settingsMenuSynced(String time);

  /// Under Menu sync, before the tablet has fetched the menu.
  ///
  /// In en, this message translates to:
  /// **'Not synced yet'**
  String get settingsMenuNotSynced;

  /// Button: send the orders waiting and fetch the latest menu now.
  ///
  /// In en, this message translates to:
  /// **'Sync now'**
  String get settingsSyncNow;

  /// Toast when Sync now is pressed while offline.
  ///
  /// In en, this message translates to:
  /// **'Sync needs a connection. Try again once online.'**
  String get syncNeedsConnection;

  /// Toast when Sync now got no answer from the server.
  ///
  /// In en, this message translates to:
  /// **'Couldn\'t sync. Try again.'**
  String get syncFailed;

  /// Toast after Sync now fetched a changed menu; count is the menu's items.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{Menu updated (1 item)} other{Menu updated ({count} items)}}'**
  String menuUpdated(int count);

  /// Toast after Sync now found the menu unchanged.
  ///
  /// In en, this message translates to:
  /// **'Menu is up to date'**
  String get menuUpToDate;

  /// Pairing: the dialog before pairing when orders made before this tablet was revoked never reached the server.
  ///
  /// In en, this message translates to:
  /// **'Orders not synced'**
  String get pairingUnsentTitle;

  /// Pairing: the unsent-orders dialog's text; count is how many orders.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 order made before this tablet was revoked hasn\'t synced. Pairing at the same outlet sends it; a code from another outlet discards it.} other{{count} orders made before this tablet was revoked haven\'t synced. Pairing at the same outlet sends them; a code from another outlet discards them.}}'**
  String pairingUnsentBody(int count);

  /// Pairing: the unsent-orders dialog's button that goes on with the pairing.
  ///
  /// In en, this message translates to:
  /// **'Pair tablet'**
  String get pairingUnsentContinue;

  /// Screen reader label of a stepper's minus; item is what is counted, such as an item's name.
  ///
  /// In en, this message translates to:
  /// **'One fewer {item}'**
  String stepperLess(String item);

  /// Screen reader label of a stepper's plus; item is what is counted.
  ///
  /// In en, this message translates to:
  /// **'One more {item}'**
  String stepperMore(String item);

  /// The ticket's heading; number is the order's, such as T1-0421.
  ///
  /// In en, this message translates to:
  /// **'Order {number}'**
  String orderTitle(String number);

  /// The ticket's dining option pill, and its row in the Dining option menu.
  ///
  /// In en, this message translates to:
  /// **'Takeaway'**
  String get orderTakeaway;

  /// The Dining option menu's row that seats the order at a table.
  ///
  /// In en, this message translates to:
  /// **'Dine-in'**
  String get orderDineIn;

  /// Screen reader label of the ticket's ⋯ button.
  ///
  /// In en, this message translates to:
  /// **'More actions'**
  String get orderMoreActions;

  /// The ticket's member row: attach a loyalty member to the order.
  ///
  /// In en, this message translates to:
  /// **'Add member'**
  String get orderAddMember;

  /// Beside Add member: what a member brings.
  ///
  /// In en, this message translates to:
  /// **'Points and vouchers'**
  String get orderMemberHint;

  /// The member row's action on the right.
  ///
  /// In en, this message translates to:
  /// **'Find'**
  String get orderMemberFind;

  /// The ticket's note row while the order has no note.
  ///
  /// In en, this message translates to:
  /// **'Add order note'**
  String get orderAddNote;

  /// The band over the ticket's lines not yet sent to the kitchen.
  ///
  /// In en, this message translates to:
  /// **'New, not sent'**
  String get orderNewNotSent;

  /// How many items are on the ticket (or in its band), counting quantities.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 item} other{{count} items}}'**
  String orderItems(int count);

  /// The empty ticket's heading.
  ///
  /// In en, this message translates to:
  /// **'Ticket is empty'**
  String get orderEmptyTitle;

  /// The empty ticket's hint.
  ///
  /// In en, this message translates to:
  /// **'Tap an item to add it.'**
  String get orderEmptyBody;

  /// The ticket footer's chip that opens the bill's breakdown; rate is the tax rate, such as 6%.
  ///
  /// In en, this message translates to:
  /// **'+SST {rate}'**
  String orderTaxChip(String rate);

  /// The bill breakdown's first row: the lines before charges.
  ///
  /// In en, this message translates to:
  /// **'Subtotal'**
  String get orderSubtotal;

  /// The bill breakdown's tax row; rate such as 6%.
  ///
  /// In en, this message translates to:
  /// **'SST {rate}'**
  String orderTax(String rate);

  /// The bill breakdown's service charge row; rate such as 10%.
  ///
  /// In en, this message translates to:
  /// **'Service charge {rate}'**
  String orderServiceCharge(String rate);

  /// The ticket's button that puts the order on hold.
  ///
  /// In en, this message translates to:
  /// **'Hold'**
  String get orderHold;

  /// The ticket's pay button while the ticket is empty.
  ///
  /// In en, this message translates to:
  /// **'Pay'**
  String get orderPay;

  /// The ticket's pay button; total such as RM 107.27.
  ///
  /// In en, this message translates to:
  /// **'Pay {total}'**
  String orderPayTotal(String total);

  /// The ticket's pay button once part of the order is paid, takeaway or a table's; amount is what is left to pay, such as RM 95.67.
  ///
  /// In en, this message translates to:
  /// **'Pay {amount} left'**
  String orderPayLeft(String amount);

  /// Toast for a tap on a menu item, or on a line to change it, while the order holds a payment.
  ///
  /// In en, this message translates to:
  /// **'Part of this order is paid, so its items can\'t change'**
  String get orderItemsFixed;

  /// The search field's clear button, and the no-results button.
  ///
  /// In en, this message translates to:
  /// **'Clear search'**
  String get orderSearchClear;

  /// The menu's heading while searching.
  ///
  /// In en, this message translates to:
  /// **'Search results'**
  String get orderSearchResults;

  /// The chip after Search results; count is how many items match.
  ///
  /// In en, this message translates to:
  /// **'{count} found'**
  String orderFound(int count);

  /// The menu when the search finds nothing; query is what was typed.
  ///
  /// In en, this message translates to:
  /// **'No items match “{query}”'**
  String orderNoMatchTitle(String query);

  /// Under the no-results heading.
  ///
  /// In en, this message translates to:
  /// **'Try another name, or clear the search.'**
  String get orderNoMatchBody;

  /// A menu tile's line for an item the POS does not sell now.
  ///
  /// In en, this message translates to:
  /// **'Sold out'**
  String get orderSoldOut;

  /// A menu tile's line for an item outside its daypart; name such as Breakfast, hours such as 7–11 am.
  ///
  /// In en, this message translates to:
  /// **'{name}, {hours}'**
  String orderDaypart(String name, String hours);

  /// Toast when a sold-out tile is tapped; other is an item of the same category the POS sells now.
  ///
  /// In en, this message translates to:
  /// **'{item} is sold out. Try {other} instead.'**
  String orderSoldOutTry(String item, String other);

  /// Toast when a sold-out tile is tapped and nothing else in its category sells.
  ///
  /// In en, this message translates to:
  /// **'{item} is sold out.'**
  String orderSoldOutAlone(String item);

  /// Toast when a tile outside its daypart is tapped.
  ///
  /// In en, this message translates to:
  /// **'{item} is served during {name} ({hours})'**
  String orderServedDuring(String item, String name, String hours);

  /// Toast after an item goes on the ticket; price is what it added, such as RM 26.80.
  ///
  /// In en, this message translates to:
  /// **'{item} added ({price})'**
  String orderItemAdded(String item, String price);

  /// Toast after a line is changed in the item options sheet.
  ///
  /// In en, this message translates to:
  /// **'Item updated'**
  String get orderItemUpdated;

  /// Toast when the tablet refuses a change to the order; code says why, for support.
  ///
  /// In en, this message translates to:
  /// **'That change wasn\'t made ({code})'**
  String orderRefused(String code);

  /// Toast when the order on the ticket was closed elsewhere (another till, or the server refused it).
  ///
  /// In en, this message translates to:
  /// **'Order {number} is no longer on this ticket'**
  String orderGone(String number);

  /// The Order screen before the tablet has fetched the menu.
  ///
  /// In en, this message translates to:
  /// **'The menu hasn\'t loaded yet. It loads once the tablet is online.'**
  String get orderNoMenu;

  /// Toast after Hold.
  ///
  /// In en, this message translates to:
  /// **'Order {number} held. Find it under Held orders on the ⋯ menu'**
  String orderHeld(String number);

  /// Toast after a held order is resumed.
  ///
  /// In en, this message translates to:
  /// **'Order {number} back on the ticket'**
  String orderResumed(String number);

  /// Toast after an order is cancelled.
  ///
  /// In en, this message translates to:
  /// **'Order cancelled and saved to history'**
  String get orderCancelled;

  /// The ⋯ menu's row that lists the held orders; count is how many.
  ///
  /// In en, this message translates to:
  /// **'Held orders ({count})'**
  String orderMenuHeld(int count);

  /// The ⋯ menu's row that takes every unsent line off the ticket.
  ///
  /// In en, this message translates to:
  /// **'Clear new items'**
  String get orderMenuClearNew;

  /// The ⋯ menu's row, and the cancel dialog's button.
  ///
  /// In en, this message translates to:
  /// **'Cancel order'**
  String get orderMenuCancel;

  /// The held orders dialog's title.
  ///
  /// In en, this message translates to:
  /// **'Held orders'**
  String get heldTitle;

  /// Under the held orders dialog's title.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 order on hold} other{{count} orders on hold}}'**
  String heldSubtitle(int count);

  /// A held order's row; count is its items, total such as RM 39.86.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{Order {number}, 1 item, {total}} other{Order {number}, {count} items, {total}}}'**
  String heldRow(int count, String number, String total);

  /// A held order's row, on the right: when it was held, such as 2:31 pm.
  ///
  /// In en, this message translates to:
  /// **'Held {time}'**
  String heldAt(String time);

  /// The cancel order dialog's title.
  ///
  /// In en, this message translates to:
  /// **'Cancel this order?'**
  String get cancelTitle;

  /// The cancel order dialog's text.
  ///
  /// In en, this message translates to:
  /// **'Order {number} hasn\'t been paid and will be recorded as cancelled.'**
  String cancelBody(String number);

  /// The cancel order dialog's reason heading.
  ///
  /// In en, this message translates to:
  /// **'Reason'**
  String get cancelReason;

  /// The pill beside Reason until one is picked.
  ///
  /// In en, this message translates to:
  /// **'Required'**
  String get cancelRequired;

  /// The pill beside Reason once one is picked.
  ///
  /// In en, this message translates to:
  /// **'Selected'**
  String get cancelSelected;

  /// The cancel order dialog's button that leaves the order as it is.
  ///
  /// In en, this message translates to:
  /// **'Keep order'**
  String get cancelKeep;

  /// The clear new items dialog's title; count is the unsent items.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{Clear 1 new item?} other{Clear {count} new items?}}'**
  String clearTitle(int count);

  /// The clear new items dialog's button that keeps them.
  ///
  /// In en, this message translates to:
  /// **'Keep'**
  String get clearKeep;

  /// The clear new items dialog's button that takes them off.
  ///
  /// In en, this message translates to:
  /// **'Clear'**
  String get clearConfirm;

  /// The order note dialog's title.
  ///
  /// In en, this message translates to:
  /// **'Order note'**
  String get noteTitle;

  /// Under the order note dialog's title.
  ///
  /// In en, this message translates to:
  /// **'Printed on the kitchen ticket for the whole order'**
  String get noteSubtitle;

  /// The order note field's placeholder.
  ///
  /// In en, this message translates to:
  /// **'e.g. pack sauces separately, allergy note'**
  String get notePlaceholder;

  /// The order note dialog's button that removes the note.
  ///
  /// In en, this message translates to:
  /// **'Remove note'**
  String get noteRemove;

  /// The order note dialog's button that closes it unchanged.
  ///
  /// In en, this message translates to:
  /// **'Cancel'**
  String get noteCancel;

  /// The order note dialog's save button.
  ///
  /// In en, this message translates to:
  /// **'Save note'**
  String get noteSave;

  /// Toast after the order note is saved.
  ///
  /// In en, this message translates to:
  /// **'Order note saved'**
  String get noteSaved;

  /// Toast after the order note is removed.
  ///
  /// In en, this message translates to:
  /// **'Order note removed'**
  String get noteRemoved;

  /// The dining option menu's title.
  ///
  /// In en, this message translates to:
  /// **'Dining option'**
  String get diningTitle;

  /// Under the dining option menu's title.
  ///
  /// In en, this message translates to:
  /// **'Dine-in seats this order at a table.'**
  String get diningSubtitle;

  /// The item options sheet's note heading.
  ///
  /// In en, this message translates to:
  /// **'Item note'**
  String get itemNote;

  /// The item note field's placeholder.
  ///
  /// In en, this message translates to:
  /// **'e.g. sauce on the side'**
  String get itemNotePlaceholder;

  /// The item options sheet's list of the options picked.
  ///
  /// In en, this message translates to:
  /// **'Selected options'**
  String get itemSelected;

  /// Beside a picked option that costs nothing extra.
  ///
  /// In en, this message translates to:
  /// **'Included'**
  String get itemIncluded;

  /// The item options sheet's quantity heading.
  ///
  /// In en, this message translates to:
  /// **'Quantity'**
  String get itemQuantity;

  /// The item options sheet's commit button; price is the line's total, such as RM 25.80.
  ///
  /// In en, this message translates to:
  /// **'Add to order, {price}'**
  String itemAdd(String price);

  /// The item options sheet's commit button when editing a line.
  ///
  /// In en, this message translates to:
  /// **'Update item, {price}'**
  String itemUpdate(String price);

  /// Screen reader label of the trash that takes a line off the ticket.
  ///
  /// In en, this message translates to:
  /// **'Remove {item}'**
  String itemRemove(String item);

  /// A modifier group's pill once it has its picks.
  ///
  /// In en, this message translates to:
  /// **'{count} of {count} complete'**
  String itemComplete(int count);

  /// A required modifier group's pill while short.
  ///
  /// In en, this message translates to:
  /// **'Required, {have} of {count}'**
  String itemRequiredCount(int have, int count);

  /// An optional modifier group's pill.
  ///
  /// In en, this message translates to:
  /// **'Optional, {have} of {count}'**
  String itemOptionalCount(int have, int count);

  /// A short group's warning in the item options sheet (English uses the prototype's own wording; this is the other languages' pattern).
  ///
  /// In en, this message translates to:
  /// **'{group}: choose {count} more'**
  String itemChooseMore(String group, int count);

  /// The item options sheet's left pane for an item with no modifier groups.
  ///
  /// In en, this message translates to:
  /// **'This item has no options'**
  String get itemNoOptions;

  /// Screen reader label of a ticket line: opens it in the item options sheet.
  ///
  /// In en, this message translates to:
  /// **'Edit {item}'**
  String itemEdit(String item);

  /// Toast after a line is taken off the ticket, with Undo.
  ///
  /// In en, this message translates to:
  /// **'{item} removed'**
  String orderItemRemoved(String item);

  /// The menu's search field placeholder, and its screen reader label.
  ///
  /// In en, this message translates to:
  /// **'Search menu'**
  String get orderSearchMenu;

  /// The side-rail layout's chevron after the category strip, and the list it opens.
  ///
  /// In en, this message translates to:
  /// **'All categories'**
  String get orderAllCategories;

  /// Checkout's bill header.
  ///
  /// In en, this message translates to:
  /// **'Order {number}'**
  String checkoutOrderTitle(String number);

  /// The bill header's second line: the order type.
  ///
  /// In en, this message translates to:
  /// **'Takeaway'**
  String get checkoutTakeaway;

  /// Screen reader label of Checkout's back button.
  ///
  /// In en, this message translates to:
  /// **'Back to the order'**
  String get checkoutBack;

  /// Checkout's Split bill button (not available yet).
  ///
  /// In en, this message translates to:
  /// **'Split bill'**
  String get checkoutSplitBill;

  /// The bill footer's button that opens the discounts sheet.
  ///
  /// In en, this message translates to:
  /// **'Discounts & vouchers'**
  String get checkoutDiscounts;

  /// The bill footer's Tax invoice button: the form, or the tax invoice's status once asked for.
  ///
  /// In en, this message translates to:
  /// **'Tax invoice'**
  String get checkoutTaxInvoice;

  /// The bill's total row.
  ///
  /// In en, this message translates to:
  /// **'Total'**
  String get checkoutTotal;

  /// The bill's row of what the order's payments have settled.
  ///
  /// In en, this message translates to:
  /// **'Paid so far'**
  String get checkoutPaidSoFar;

  /// The bill's row of what is left to pay.
  ///
  /// In en, this message translates to:
  /// **'Left to pay'**
  String get checkoutLeftToPay;

  /// Payment tab.
  ///
  /// In en, this message translates to:
  /// **'Cash'**
  String get checkoutTabCash;

  /// Payment tab.
  ///
  /// In en, this message translates to:
  /// **'Card'**
  String get checkoutTabCard;

  /// Payment tab (a Malaysian QR payment; a brand, not translated).
  ///
  /// In en, this message translates to:
  /// **'DuitNow QR'**
  String get checkoutTabDuitNow;

  /// Payment tab.
  ///
  /// In en, this message translates to:
  /// **'E-wallet'**
  String get checkoutTabEWallet;

  /// Payment tab for card or e-wallet payments taken while the POS is offline.
  ///
  /// In en, this message translates to:
  /// **'Offline'**
  String get checkoutTabOffline;

  /// Toast on the Card tab while offline.
  ///
  /// In en, this message translates to:
  /// **'The card terminal is offline. Use Offline to record the slip.'**
  String get checkoutCardNeedsNetwork;

  /// Toast on the DuitNow QR tab while offline.
  ///
  /// In en, this message translates to:
  /// **'DuitNow QR needs an internet connection'**
  String get checkoutDuitNowNeedsNetwork;

  /// Toast on the E-wallet tab while offline.
  ///
  /// In en, this message translates to:
  /// **'E-wallet needs an internet connection'**
  String get checkoutEWalletNeedsNetwork;

  /// The cash display's label, when the outlet rounds cash to 5 sen.
  ///
  /// In en, this message translates to:
  /// **'Cash due (rounded)'**
  String get checkoutCashDueRounded;

  /// The cash display's label, when the outlet does not round cash.
  ///
  /// In en, this message translates to:
  /// **'Cash due'**
  String get checkoutCashDue;

  /// The cash display's label behind the Paid card, once the order is paid.
  ///
  /// In en, this message translates to:
  /// **'Balance'**
  String get checkoutBalance;

  /// The cash display's change.
  ///
  /// In en, this message translates to:
  /// **'Change'**
  String get checkoutChange;

  /// The cash display's right label when the cash received is short.
  ///
  /// In en, this message translates to:
  /// **'Short by'**
  String get checkoutShortBy;

  /// The cash display's cash received.
  ///
  /// In en, this message translates to:
  /// **'Received'**
  String get checkoutReceived;

  /// The cash display's rounding, signed.
  ///
  /// In en, this message translates to:
  /// **'Rounding {amount}'**
  String checkoutRounding(String amount);

  /// The cash display when the due needs no rounding.
  ///
  /// In en, this message translates to:
  /// **'No rounding'**
  String get checkoutNoRounding;

  /// The quick cash chip for the exact amount due.
  ///
  /// In en, this message translates to:
  /// **'Exact'**
  String get checkoutExact;

  /// Screen reader label of the cash keypad's delete key.
  ///
  /// In en, this message translates to:
  /// **'Delete'**
  String get checkoutDeleteDigit;

  /// The cash tab's commit button.
  ///
  /// In en, this message translates to:
  /// **'Confirm cash payment'**
  String get checkoutConfirmCash;

  /// Toast on Confirm cash payment with nothing entered.
  ///
  /// In en, this message translates to:
  /// **'Enter the cash received first'**
  String get checkoutEnterCash;

  /// Toast on Confirm cash payment when the cash is short.
  ///
  /// In en, this message translates to:
  /// **'Cash received must be at least {due}'**
  String checkoutCashShort(String due);

  /// The Card tab's instruction.
  ///
  /// In en, this message translates to:
  /// **'Take the payment on the card terminal, then record it here.'**
  String get checkoutCardHint;

  /// The DuitNow QR tab's instruction.
  ///
  /// In en, this message translates to:
  /// **'Check the payment on the DuitNow QR stand or app, then record it here.'**
  String get checkoutDuitNowHint;

  /// The E-wallet tab's instruction.
  ///
  /// In en, this message translates to:
  /// **'Check the payment on the e-wallet app, then record it here.'**
  String get checkoutEWalletHint;

  /// The heading of the slip's fields.
  ///
  /// In en, this message translates to:
  /// **'Slip details'**
  String get checkoutSlipDetails;

  /// Pill beside a heading whose fields may be left empty.
  ///
  /// In en, this message translates to:
  /// **'Optional'**
  String get checkoutOptional;

  /// Label of the card type tiles.
  ///
  /// In en, this message translates to:
  /// **'Card type'**
  String get checkoutCardType;

  /// Label of the e-wallet provider tiles.
  ///
  /// In en, this message translates to:
  /// **'E-wallet provider'**
  String get checkoutEWalletProvider;

  /// Slip field.
  ///
  /// In en, this message translates to:
  /// **'Approval code'**
  String get checkoutApprovalCode;

  /// Placeholder of the approval code.
  ///
  /// In en, this message translates to:
  /// **'e.g. A10422'**
  String get checkoutApprovalCodeHint;

  /// Slip field.
  ///
  /// In en, this message translates to:
  /// **'Trace number'**
  String get checkoutTraceNumber;

  /// Placeholder of the trace number.
  ///
  /// In en, this message translates to:
  /// **'e.g. 000318'**
  String get checkoutTraceNumberHint;

  /// Slip field.
  ///
  /// In en, this message translates to:
  /// **'Reference number'**
  String get checkoutReference;

  /// Placeholder of the reference number.
  ///
  /// In en, this message translates to:
  /// **'e.g. 2026113000418'**
  String get checkoutReferenceHint;

  /// The Card tab's commit.
  ///
  /// In en, this message translates to:
  /// **'Record card payment ({amount})'**
  String checkoutRecordCard(String amount);

  /// The DuitNow QR tab's commit.
  ///
  /// In en, this message translates to:
  /// **'Record DuitNow QR payment ({amount})'**
  String checkoutRecordDuitNow(String amount);

  /// The E-wallet tab's commit.
  ///
  /// In en, this message translates to:
  /// **'Record e-wallet payment ({amount})'**
  String checkoutRecordEWallet(String amount);

  /// The Offline tab's commit.
  ///
  /// In en, this message translates to:
  /// **'Record offline payment ({amount})'**
  String checkoutRecordOffline(String amount);

  /// The Offline tab's choice: a card taken on the bank's own terminal.
  ///
  /// In en, this message translates to:
  /// **'Offline card'**
  String get checkoutOfflineCard;

  /// The Offline tab's choice: an e-wallet payment.
  ///
  /// In en, this message translates to:
  /// **'Offline e-wallet'**
  String get checkoutOfflineEWallet;

  /// Heading of the offline reasons.
  ///
  /// In en, this message translates to:
  /// **'Reason for offline payment'**
  String get checkoutOfflineReason;

  /// Pill beside the offline reasons until one is picked.
  ///
  /// In en, this message translates to:
  /// **'Required'**
  String get checkoutRequired;

  /// Pill beside the offline reasons once one is picked.
  ///
  /// In en, this message translates to:
  /// **'Selected'**
  String get checkoutSelected;

  /// Toast on the offline commit before a reason is picked.
  ///
  /// In en, this message translates to:
  /// **'Pick a reason'**
  String get checkoutPickReason;

  /// Toast on the card commit before the approval code is typed.
  ///
  /// In en, this message translates to:
  /// **'Enter the approval code'**
  String get checkoutEnterApprovalCode;

  /// Toast on the DuitNow QR or e-wallet commit before the reference is typed.
  ///
  /// In en, this message translates to:
  /// **'Enter the reference number'**
  String get checkoutEnterReference;

  /// The discounts sheet's header when the order has no member.
  ///
  /// In en, this message translates to:
  /// **'No member'**
  String get discountNoMember;

  /// The discounts sheet's header line when the order has no member.
  ///
  /// In en, this message translates to:
  /// **'Find a member to use points and vouchers'**
  String get discountFindMemberHint;

  /// The discounts sheet's button to find a member (not available yet).
  ///
  /// In en, this message translates to:
  /// **'Find member'**
  String get discountFindMember;

  /// The discounts sheet's tab.
  ///
  /// In en, this message translates to:
  /// **'Discounts'**
  String get discountTab;

  /// The discounts sheet's partner voucher tab.
  ///
  /// In en, this message translates to:
  /// **'Partner'**
  String get discountPartnerTab;

  /// The Partner tab's body until partner vouchers are set up.
  ///
  /// In en, this message translates to:
  /// **'Partner vouchers are not available on this till yet'**
  String get discountPartnerNotYet;

  /// Section heading.
  ///
  /// In en, this message translates to:
  /// **'Bill discounts'**
  String get discountBillHeading;

  /// Note beside the bill discounts heading.
  ///
  /// In en, this message translates to:
  /// **'One per order, check ID at counter'**
  String get discountBillNote;

  /// Section heading.
  ///
  /// In en, this message translates to:
  /// **'Item discounts'**
  String get discountItemHeading;

  /// A bill discount's terms.
  ///
  /// In en, this message translates to:
  /// **'{percent} off the bill'**
  String discountPercentOff(String percent);

  /// A capped bill discount's terms.
  ///
  /// In en, this message translates to:
  /// **'{percent} off the bill, max {cap}'**
  String discountPercentOffMax(String percent, String cap);

  /// A bill discount's terms.
  ///
  /// In en, this message translates to:
  /// **'{amount} off the bill'**
  String discountAmountOff(String amount);

  /// A discount's terms when a manager must approve it.
  ///
  /// In en, this message translates to:
  /// **'{terms}, needs manager approval'**
  String discountNeedsApproval(String terms);

  /// A discount not offered today: the days it is.
  ///
  /// In en, this message translates to:
  /// **'Only on {days}'**
  String discountOnlyOn(String days);

  /// Joins the last day to the others: 'Tuesdays and Thursdays'.
  ///
  /// In en, this message translates to:
  /// **'{list} and {last}'**
  String discountDaysAnd(String list, String last);

  /// Day name, plural.
  ///
  /// In en, this message translates to:
  /// **'Mondays'**
  String get discountMondays;

  /// Day name, plural.
  ///
  /// In en, this message translates to:
  /// **'Tuesdays'**
  String get discountTuesdays;

  /// Day name, plural.
  ///
  /// In en, this message translates to:
  /// **'Wednesdays'**
  String get discountWednesdays;

  /// Day name, plural.
  ///
  /// In en, this message translates to:
  /// **'Thursdays'**
  String get discountThursdays;

  /// Day name, plural.
  ///
  /// In en, this message translates to:
  /// **'Fridays'**
  String get discountFridays;

  /// Day name, plural.
  ///
  /// In en, this message translates to:
  /// **'Saturdays'**
  String get discountSaturdays;

  /// Day name, plural.
  ///
  /// In en, this message translates to:
  /// **'Sundays'**
  String get discountSundays;

  /// An item discount with no line of its category on the order.
  ///
  /// In en, this message translates to:
  /// **'Needs an item from {category} on the order'**
  String discountNeedsItem(String category);

  /// A discount row's button.
  ///
  /// In en, this message translates to:
  /// **'Apply'**
  String get discountApply;

  /// A discount row's button.
  ///
  /// In en, this message translates to:
  /// **'Remove'**
  String get discountRemove;

  /// Tag on a discount that cannot be applied now.
  ///
  /// In en, this message translates to:
  /// **'Locked'**
  String get discountLocked;

  /// Screen reader label of an applied discount chip's ×.
  ///
  /// In en, this message translates to:
  /// **'Remove {name}'**
  String discountRemoveNamed(String name);

  /// The discounts sheet's footer label.
  ///
  /// In en, this message translates to:
  /// **'Total savings'**
  String get discountTotalSavings;

  /// The discounts sheet's footer with nothing applied.
  ///
  /// In en, this message translates to:
  /// **'Member vouchers and points need a member on the order'**
  String get discountMemberHelp;

  /// Closes the discounts sheet.
  ///
  /// In en, this message translates to:
  /// **'Done'**
  String get discountDone;

  /// Shown on the discounts sheet when the order holds a payment.
  ///
  /// In en, this message translates to:
  /// **'The bill is fixed once a payment is taken'**
  String get discountFixed;

  /// What the manager approves.
  ///
  /// In en, this message translates to:
  /// **'{name} for Order {number}'**
  String discountApprovalWhat(String name, String number);

  /// The approval's commit button for a discount.
  ///
  /// In en, this message translates to:
  /// **'Approve discount'**
  String get discountApprove;

  /// The Paid card's title.
  ///
  /// In en, this message translates to:
  /// **'Payment completed'**
  String get paidTitle;

  /// The Paid card's line.
  ///
  /// In en, this message translates to:
  /// **'Order {number}, Takeaway'**
  String paidSubtitle(String number);

  /// The Paid card's tile.
  ///
  /// In en, this message translates to:
  /// **'Amount paid'**
  String get paidAmount;

  /// The Paid card's tile for cash.
  ///
  /// In en, this message translates to:
  /// **'Change due'**
  String get paidChangeDue;

  /// The Paid card's row.
  ///
  /// In en, this message translates to:
  /// **'Payment method'**
  String get paidMethod;

  /// The Paid card's row: the cash received.
  ///
  /// In en, this message translates to:
  /// **'Received'**
  String get paidReceived;

  /// The Paid card's row of one payment of several.
  ///
  /// In en, this message translates to:
  /// **'Payment {n}'**
  String paidPaymentNumber(int n);

  /// Payment method.
  ///
  /// In en, this message translates to:
  /// **'Cash'**
  String get paidMethodCash;

  /// Payment method.
  ///
  /// In en, this message translates to:
  /// **'Card'**
  String get paidMethodCard;

  /// Payment method with the card type.
  ///
  /// In en, this message translates to:
  /// **'Card · {provider}'**
  String paidMethodCardOf(String provider);

  /// Payment method.
  ///
  /// In en, this message translates to:
  /// **'DuitNow QR'**
  String get paidMethodDuitNow;

  /// Payment method.
  ///
  /// In en, this message translates to:
  /// **'E-wallet'**
  String get paidMethodEWallet;

  /// Payment method with the provider.
  ///
  /// In en, this message translates to:
  /// **'E-wallet · {provider}'**
  String paidMethodEWalletOf(String provider);

  /// Payment method.
  ///
  /// In en, this message translates to:
  /// **'Offline card'**
  String get paidMethodOfflineCard;

  /// Payment method.
  ///
  /// In en, this message translates to:
  /// **'Offline e-wallet'**
  String get paidMethodOfflineEWallet;

  /// One payment of several on the Paid card.
  ///
  /// In en, this message translates to:
  /// **'{method} {amount}'**
  String paidPaymentLine(String method, String amount);

  /// One cash payment of several, with its change.
  ///
  /// In en, this message translates to:
  /// **'{method} {amount}, change {change}'**
  String paidPaymentLineChange(String method, String amount, String change);

  /// The Paid card's receipt choices.
  ///
  /// In en, this message translates to:
  /// **'Receipt'**
  String get paidReceipt;

  /// Receipt choice.
  ///
  /// In en, this message translates to:
  /// **'Print'**
  String get paidPrint;

  /// Receipt choice.
  ///
  /// In en, this message translates to:
  /// **'Email'**
  String get paidEmail;

  /// Receipt choice.
  ///
  /// In en, this message translates to:
  /// **'QR e-receipt'**
  String get paidQr;

  /// The Paid card's Tax invoice.
  ///
  /// In en, this message translates to:
  /// **'Tax invoice'**
  String get paidTaxInvoice;

  /// The Paid card's finish without a receipt.
  ///
  /// In en, this message translates to:
  /// **'No receipt'**
  String get paidNoReceipt;

  /// Toast after the Paid card: what was done, and the next order's number.
  ///
  /// In en, this message translates to:
  /// **'{said}. Order {number} is ready'**
  String paidFinished(String said, String number);

  /// What the finish toast says after Print.
  ///
  /// In en, this message translates to:
  /// **'Receipt printed'**
  String get paidSaidPrinted;

  /// What the finish toast says after Email.
  ///
  /// In en, this message translates to:
  /// **'Receipt emailed'**
  String get paidSaidEmailed;

  /// What the finish toast says after the QR e-receipt.
  ///
  /// In en, this message translates to:
  /// **'E-receipt code scanned'**
  String get paidSaidQr;

  /// What the finish toast says after No receipt.
  ///
  /// In en, this message translates to:
  /// **'No receipt'**
  String get paidSaidNone;

  /// The email receipt dialog's title.
  ///
  /// In en, this message translates to:
  /// **'Email receipt'**
  String get receiptEmailTitle;

  /// The email receipt dialog's line.
  ///
  /// In en, this message translates to:
  /// **'Official PDF e-receipt'**
  String get receiptEmailSubtitle;

  /// The email field's label.
  ///
  /// In en, this message translates to:
  /// **'Customer email'**
  String get receiptEmailLabel;

  /// The email field's placeholder.
  ///
  /// In en, this message translates to:
  /// **'e.g. you@yourcompany.com'**
  String get receiptEmailHint;

  /// The email receipt dialog's privacy note.
  ///
  /// In en, this message translates to:
  /// **'Used only to send this receipt. We won\'t send marketing emails.'**
  String get receiptEmailNote;

  /// The email receipt dialog's footer while the address is not valid.
  ///
  /// In en, this message translates to:
  /// **'Enter an email to send'**
  String get receiptEmailHelp;

  /// The email receipt dialog's commit.
  ///
  /// In en, this message translates to:
  /// **'Send receipt'**
  String get receiptEmailSend;

  /// The QR e-receipt dialog's title.
  ///
  /// In en, this message translates to:
  /// **'QR e-receipt'**
  String get receiptQrTitle;

  /// The QR e-receipt dialog's line.
  ///
  /// In en, this message translates to:
  /// **'Customer scans to download their PDF e-receipt'**
  String get receiptQrSubtitle;

  /// Closes the QR e-receipt dialog.
  ///
  /// In en, this message translates to:
  /// **'Done'**
  String get receiptQrDone;

  /// Cash & Setup's sub-rail: the group label over Current drawer, Drawer history and End of day.
  ///
  /// In en, this message translates to:
  /// **'Cash management'**
  String get cashSetupGroupCash;

  /// Cash & Setup's sub-rail: the group label over Devices and Counter & modes.
  ///
  /// In en, this message translates to:
  /// **'Manager settings'**
  String get cashSetupGroupManager;

  /// Cash & Setup's sub-rail row and section title: the counter's cash drawer now.
  ///
  /// In en, this message translates to:
  /// **'Current drawer'**
  String get cashSetupDrawer;

  /// Cash & Setup's sub-rail row and section title: the day's drawer movements.
  ///
  /// In en, this message translates to:
  /// **'Drawer history'**
  String get cashSetupHistory;

  /// Cash & Setup's sub-rail row and section title: closing the business day.
  ///
  /// In en, this message translates to:
  /// **'End of day'**
  String get cashSetupEndOfDay;

  /// Cash & Setup's sub-rail row and section title: the counter's printers, scanner and drawer.
  ///
  /// In en, this message translates to:
  /// **'Devices'**
  String get cashSetupDevices;

  /// Screen reader label of Cash & Setup's sub-rail.
  ///
  /// In en, this message translates to:
  /// **'Cash & Setup sections'**
  String get cashSetupSections;

  /// The End of day row's badge in the sub-rail: how many pre-close checks still fail.
  ///
  /// In en, this message translates to:
  /// **'{count} open'**
  String cashSetupBadgeOpen(int count);

  /// The End of day row's badge in the sub-rail once the business day is closed.
  ///
  /// In en, this message translates to:
  /// **'Closed'**
  String get cashSetupBadgeClosed;

  /// The Devices row's badge in the sub-rail: how many devices are not ready.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 issue} other{{count} issues}}'**
  String cashSetupBadgeIssues(int count);

  /// Current drawer's status pill while the counter's drawer session is open.
  ///
  /// In en, this message translates to:
  /// **'Drawer open'**
  String get drawerPillOpen;

  /// Current drawer's status pill while no drawer session is open (none yet, or counted).
  ///
  /// In en, this message translates to:
  /// **'Drawer closed'**
  String get drawerPillClosed;

  /// Under Current drawer's title: the counter, when its drawer was opened and by whom.
  ///
  /// In en, this message translates to:
  /// **'{counter}, opened {time} by {name}'**
  String drawerSubtitleOpened(String counter, String time, String name);

  /// Under Current drawer's title, when the tablet does not know who opened the drawer.
  ///
  /// In en, this message translates to:
  /// **'{counter}, opened {time}'**
  String drawerSubtitleOpenedAt(String counter, String time);

  /// Under Current drawer's title while the business day is closed: the drawer actions are off.
  ///
  /// In en, this message translates to:
  /// **'{counter}, business day closed'**
  String drawerSubtitleDayClosed(String counter);

  /// Current drawer's ledger row, and a Drawer history row: the cash the drawer started with (floats added included).
  ///
  /// In en, this message translates to:
  /// **'Opening float'**
  String get drawerOpeningFloat;

  /// Current drawer's ledger row: cash taken for sales.
  ///
  /// In en, this message translates to:
  /// **'Cash sales'**
  String get drawerCashSales;

  /// Current drawer's ledger row: cash paid back for refunds.
  ///
  /// In en, this message translates to:
  /// **'Cash refunds'**
  String get drawerCashRefunds;

  /// Current drawer's ledger row: cash taken out of the drawer, none yet.
  ///
  /// In en, this message translates to:
  /// **'Cash pickups'**
  String get drawerCashPickups;

  /// Current drawer's ledger row with one pickup: when, and who took it.
  ///
  /// In en, this message translates to:
  /// **'Cash pickups ({time}, {name})'**
  String drawerCashPickupsOne(String time, String name);

  /// Current drawer's ledger row with one pickup by someone this tablet does not know.
  ///
  /// In en, this message translates to:
  /// **'Cash pickups ({time})'**
  String drawerCashPickupsOneAt(String time);

  /// Current drawer's ledger row with more than one pickup: how many.
  ///
  /// In en, this message translates to:
  /// **'Cash pickups ({count})'**
  String drawerCashPickupsSeveral(int count);

  /// Current drawer's total row: the cash that should be in the drawer.
  ///
  /// In en, this message translates to:
  /// **'Expected in drawer'**
  String get drawerExpected;

  /// Current drawer's button: put cash into the drawer (opens it with its float when none is open).
  ///
  /// In en, this message translates to:
  /// **'Add float'**
  String get drawerAddFloat;

  /// Current drawer's button, and a Drawer history row: take cash out of the drawer.
  ///
  /// In en, this message translates to:
  /// **'Cash pickup'**
  String get drawerCashPickup;

  /// Current drawer's button: open the cash drawer with no sale.
  ///
  /// In en, this message translates to:
  /// **'Open drawer'**
  String get drawerOpenDrawer;

  /// Current drawer's primary button: count the cash and close the drawer session.
  ///
  /// In en, this message translates to:
  /// **'Count & close drawer'**
  String get drawerCountClose;

  /// Under Drawer history's title: the counter and the business day.
  ///
  /// In en, this message translates to:
  /// **'{counter}, {date}'**
  String drawerHistorySubtitle(String counter, String date);

  /// A Drawer history row: cash put into an open drawer.
  ///
  /// In en, this message translates to:
  /// **'Float added'**
  String get drawerHistoryFloatAdded;

  /// A Drawer history row: the drawer opened with no sale.
  ///
  /// In en, this message translates to:
  /// **'Drawer opened'**
  String get drawerHistoryOpened;

  /// A Drawer history row: the drawer counted and closed.
  ///
  /// In en, this message translates to:
  /// **'Drawer closed'**
  String get drawerHistoryClosed;

  /// Drawer history: the amount of a movement that moves no cash.
  ///
  /// In en, this message translates to:
  /// **'No change'**
  String get drawerHistoryNoChange;

  /// The line under a Drawer history row: when, and who.
  ///
  /// In en, this message translates to:
  /// **'{time}, {name}'**
  String drawerHistoryLine(String time, String name);

  /// After a Drawer history row's line: the reason given, in brackets.
  ///
  /// In en, this message translates to:
  /// **'({reason})'**
  String drawerHistoryReason(String reason);

  /// After a Drawer history row's line: a count that matched what was expected.
  ///
  /// In en, this message translates to:
  /// **'(Counted, exact)'**
  String get drawerHistoryCountedExact;

  /// Drawer history with nothing to list.
  ///
  /// In en, this message translates to:
  /// **'No drawer movements yet.'**
  String get drawerHistoryEmpty;

  /// Under the Add float / Cash pickup dialog's title: the counter and the cash expected in its drawer.
  ///
  /// In en, this message translates to:
  /// **'{counter}, {amount} in drawer'**
  String drawerDialogInDrawer(String counter, String amount);

  /// Under the Add float dialog's title before the counter's drawer is opened (the float opens it).
  ///
  /// In en, this message translates to:
  /// **'{counter}, no drawer open'**
  String drawerDialogNoDrawer(String counter);

  /// The heading over a drawer dialog's reasons (Add float, Cash pickup, Open drawer, a count's variance).
  ///
  /// In en, this message translates to:
  /// **'Reason'**
  String get drawerReason;

  /// In a drawer dialog when Back Office has no reasons of that kind: the action can't be recorded.
  ///
  /// In en, this message translates to:
  /// **'No reasons set up in Back Office.'**
  String get drawerNoReasons;

  /// The label over the amount typed on the Add float / Cash pickup keypad.
  ///
  /// In en, this message translates to:
  /// **'Amount'**
  String get drawerAmount;

  /// The label over the amount typed on the Count & close drawer keypad: the cash counted in the drawer.
  ///
  /// In en, this message translates to:
  /// **'Counted cash'**
  String get drawerCountedCash;

  /// At the foot of the Add float / Cash pickup dialog: the cash the drawer will hold after it.
  ///
  /// In en, this message translates to:
  /// **'Leaves {amount} in the drawer.'**
  String drawerLeaves(String amount);

  /// Footer hint of the Cash pickup dialog when the amount typed is more than the drawer holds (the pickup can't be recorded).
  ///
  /// In en, this message translates to:
  /// **'More than the {amount} in the drawer'**
  String drawerPickupTooMuch(String amount);

  /// The Cash pickup dialog's commit button before an amount is typed.
  ///
  /// In en, this message translates to:
  /// **'Record pickup'**
  String get drawerRecordPickup;

  /// The Cash pickup dialog's commit button with the amount typed.
  ///
  /// In en, this message translates to:
  /// **'Record pickup {amount}'**
  String drawerRecordPickupAmount(String amount);

  /// The Add float dialog's commit button with the amount typed.
  ///
  /// In en, this message translates to:
  /// **'Add float {amount}'**
  String drawerAddFloatAmount(String amount);

  /// Count & close drawer, under Expected in drawer while counting: the count is less than expected by this much.
  ///
  /// In en, this message translates to:
  /// **'Difference: {amount} short'**
  String drawerDifferenceShort(String amount);

  /// Count & close drawer, under Expected in drawer while counting: the count is more than expected by this much.
  ///
  /// In en, this message translates to:
  /// **'Difference: {amount} over'**
  String drawerDifferenceOver(String amount);

  /// Count & close drawer, under Expected in drawer: the count is what was expected.
  ///
  /// In en, this message translates to:
  /// **'Counted cash matches.'**
  String get drawerCountMatches;

  /// Count & close drawer, in red after Close drawer with a shortfall and no reason: pick a variance reason.
  ///
  /// In en, this message translates to:
  /// **'Short by {amount}.'**
  String drawerShortBy(String amount);

  /// Count & close drawer, in red after Close drawer with more cash than expected and no reason: pick a variance reason.
  ///
  /// In en, this message translates to:
  /// **'Over by {amount}.'**
  String drawerOverBy(String amount);

  /// Count & close drawer's commit button.
  ///
  /// In en, this message translates to:
  /// **'Close drawer'**
  String get drawerCloseDrawer;

  /// What the manager approves for Add float, on the approval card.
  ///
  /// In en, this message translates to:
  /// **'Add float {amount} ({reason})'**
  String drawerWhatAddFloat(String amount, String reason);

  /// What the manager approves for a cash pickup, on the approval card.
  ///
  /// In en, this message translates to:
  /// **'Cash pickup {amount} ({reason})'**
  String drawerWhatPickup(String amount, String reason);

  /// What the manager approves for opening the drawer with no sale, on the approval card.
  ///
  /// In en, this message translates to:
  /// **'Open cash drawer ({reason})'**
  String drawerWhatOpen(String reason);

  /// What the manager approves for Count & close when the count matches, on the approval card.
  ///
  /// In en, this message translates to:
  /// **'Close drawer, counted {amount}'**
  String drawerWhatCount(String amount);

  /// What the manager approves for Count & close with a shortfall, on the approval card; the reason in lower case.
  ///
  /// In en, this message translates to:
  /// **'Close drawer, counted {amount} (short {difference}, {reason})'**
  String drawerWhatCountShort(String amount, String difference, String reason);

  /// What the manager approves for Count & close with more cash than expected, on the approval card; the reason in lower case.
  ///
  /// In en, this message translates to:
  /// **'Close drawer, counted {amount} (over {difference}, {reason})'**
  String drawerWhatCountOver(String amount, String difference, String reason);

  /// Toast after Add float is recorded.
  ///
  /// In en, this message translates to:
  /// **'Float added'**
  String get drawerToastFloatAdded;

  /// Toast after a cash pickup is recorded.
  ///
  /// In en, this message translates to:
  /// **'Cash pickup recorded'**
  String get drawerToastPickup;

  /// Toast after the drawer is opened with no sale.
  ///
  /// In en, this message translates to:
  /// **'Cash drawer opened'**
  String get drawerToastOpened;

  /// Toast after Count & close when the count matched.
  ///
  /// In en, this message translates to:
  /// **'Drawer counted and closed'**
  String get drawerToastCounted;

  /// Toast after Count & close with a shortfall.
  ///
  /// In en, this message translates to:
  /// **'Drawer closed, short by {amount}'**
  String drawerToastShort(String amount);

  /// Toast after Count & close with more cash than expected.
  ///
  /// In en, this message translates to:
  /// **'Drawer closed, over by {amount}'**
  String drawerToastOver(String amount);

  /// Toast when a drawer action (float, pickup, no sale, count) is refused on the tablet; code is the refusal's code, for support.
  ///
  /// In en, this message translates to:
  /// **'Couldn\'t record that on the drawer ({code}).'**
  String drawerActionFailed(String code);

  /// End of day's subtitle: the business day being closed.
  ///
  /// In en, this message translates to:
  /// **'{date}, all counters'**
  String endOfDaySubtitle(String date);

  /// End of day's amber pill: how many pre-close checks still fail.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 needs attention} other{{count} need attention}}'**
  String endOfDayPillAttention(int count);

  /// End of day's green pill when every pre-close check passed.
  ///
  /// In en, this message translates to:
  /// **'Ready to close'**
  String get endOfDayPillReady;

  /// End of day: the label over the checks that must pass before the day closes.
  ///
  /// In en, this message translates to:
  /// **'Pre-close checks'**
  String get endOfDayPreClose;

  /// End of day: the label over the checks that never block closing.
  ///
  /// In en, this message translates to:
  /// **'Ready & automatic'**
  String get endOfDayAutomatic;

  /// End of day check: no order is still waiting in the kitchen or for pickup.
  ///
  /// In en, this message translates to:
  /// **'Kitchen & pickup orders cleared'**
  String get endOfDayKitchen;

  /// Under the kitchen check while it fails.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 order still waiting for pickup} other{{count} orders still waiting for pickup}}'**
  String endOfDayKitchenOpen(int count);

  /// End of day check: every order is paid.
  ///
  /// In en, this message translates to:
  /// **'All tables & bills paid'**
  String get endOfDayOrders;

  /// Under the bills check while it fails.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 order not paid} other{{count} orders not paid}}'**
  String endOfDayOrdersOpen(int count);

  /// End of day check: every counter's drawer is counted and closed.
  ///
  /// In en, this message translates to:
  /// **'Drawers counted'**
  String get endOfDayDrawers;

  /// Under the drawers check while it fails: the counters whose drawer is not counted, joined.
  ///
  /// In en, this message translates to:
  /// **'{counters} not counted'**
  String endOfDayDrawersOpen(String counters);

  /// End of day check: nobody is still clocked in.
  ///
  /// In en, this message translates to:
  /// **'Staff clocked out'**
  String get endOfDayStaff;

  /// Under the staff check while it fails: who is still clocked in.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 still clocked in: {names}} other{{count} still clocked in: {names}}}'**
  String endOfDayStaffOpen(int count, String names);

  /// End of day's automatic row for the day's cash pickups.
  ///
  /// In en, this message translates to:
  /// **'Cash pickups reconciled'**
  String get endOfDayPickups;

  /// Under Cash pickups reconciled: the day's pickups and their total.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 pickup, {amount}} other{{count} pickups, {amount}}}'**
  String endOfDayPickupsLine(int count, String amount);

  /// Under Cash pickups reconciled when there was no pickup today.
  ///
  /// In en, this message translates to:
  /// **'None today'**
  String get endOfDayPickupsNone;

  /// End of day's automatic row: the card terminal settles its own batch.
  ///
  /// In en, this message translates to:
  /// **'Card terminal settlement'**
  String get endOfDayCard;

  /// Button on a failing End of day check: opens the Orders tab.
  ///
  /// In en, this message translates to:
  /// **'View orders'**
  String get endOfDayViewOrders;

  /// Button on the failing drawers check: opens Current drawer to count it.
  ///
  /// In en, this message translates to:
  /// **'Count drawer'**
  String get endOfDayCountDrawer;

  /// Button on the failing staff check: opens Clock out staff.
  ///
  /// In en, this message translates to:
  /// **'Clock out'**
  String get endOfDayClockOut;

  /// At the right of an End of day check that passed.
  ///
  /// In en, this message translates to:
  /// **'Done'**
  String get endOfDayDone;

  /// At the right of the card terminal settlement row: it happens on its own.
  ///
  /// In en, this message translates to:
  /// **'Auto'**
  String get endOfDayAuto;

  /// The title of End of day's summary card.
  ///
  /// In en, this message translates to:
  /// **'Day summary'**
  String get endOfDaySummary;

  /// At the right of the Day summary card's title when End of day can't reach the server: the figures are the last ones read.
  ///
  /// In en, this message translates to:
  /// **'Offline'**
  String get endOfDayOffline;

  /// Day summary row: the day's gross sales.
  ///
  /// In en, this message translates to:
  /// **'Gross sales'**
  String get endOfDayGross;

  /// Day summary row: the cash the drawers should hold.
  ///
  /// In en, this message translates to:
  /// **'Cash expected'**
  String get endOfDayCashExpected;

  /// Day summary row: what card and e-wallet payments collected.
  ///
  /// In en, this message translates to:
  /// **'Card & e-wallet'**
  String get endOfDayNonCash;

  /// Day summary row: how many orders were completed.
  ///
  /// In en, this message translates to:
  /// **'Orders completed'**
  String get endOfDayOrdersCompleted;

  /// End of day button while a pre-close check fails: a manager closes the day anyway, with a reason.
  ///
  /// In en, this message translates to:
  /// **'Close with manager PIN'**
  String get endOfDayCloseWithPin;

  /// End of day button when every pre-close check passed.
  ///
  /// In en, this message translates to:
  /// **'Close day'**
  String get endOfDayCloseDay;

  /// End of day button: opens the summary report.
  ///
  /// In en, this message translates to:
  /// **'Print summary'**
  String get endOfDayPrintSummary;

  /// In End of day's body when it has never reached the server.
  ///
  /// In en, this message translates to:
  /// **'End of day needs a connection to check the day.'**
  String get endOfDayNeedsConnection;

  /// In End of day's body when the server's answer could not be read and nothing was read before.
  ///
  /// In en, this message translates to:
  /// **'Couldn\'t check the day. Try again.'**
  String get endOfDayCheckFailed;

  /// In End of day's body while it is read for the first time.
  ///
  /// In en, this message translates to:
  /// **'Checking the day…'**
  String get endOfDayChecking;

  /// End of day's button to read the day again after a failure.
  ///
  /// In en, this message translates to:
  /// **'Try again'**
  String get endOfDayRetry;

  /// What the manager approves when closing a day whose checks all passed, on the approval card.
  ///
  /// In en, this message translates to:
  /// **'Close {day}'**
  String endOfDayWhat(String day);

  /// What the manager approves when closing a day while checks still fail, on the approval card.
  ///
  /// In en, this message translates to:
  /// **'Close {day} with open checks'**
  String endOfDayWhatOpenChecks(String day);

  /// Toast when the server refused to close the day because a check now fails; End of day is read again.
  ///
  /// In en, this message translates to:
  /// **'Something changed. Check the day again.'**
  String get endOfDayToastBlocked;

  /// Toast when the day is closed with no connection.
  ///
  /// In en, this message translates to:
  /// **'Closing the day needs a connection.'**
  String get endOfDayToastOffline;

  /// Toast when the server says the day being closed is not open.
  ///
  /// In en, this message translates to:
  /// **'This day is not open.'**
  String get endOfDayToastNotOpen;

  /// Toast when the approving manager may not close the day.
  ///
  /// In en, this message translates to:
  /// **'That manager can\'t close the day.'**
  String get endOfDayToastNotAllowed;

  /// Toast when another device closed the day first and its Z-report could not be read.
  ///
  /// In en, this message translates to:
  /// **'This day is already closed.'**
  String get endOfDayToastAlreadyClosed;

  /// Toast when closing the day failed for another reason.
  ///
  /// In en, this message translates to:
  /// **'Couldn\'t close the day. Try again.'**
  String get endOfDayToastFailed;

  /// The Day closed card's title, after the day is closed.
  ///
  /// In en, this message translates to:
  /// **'Business day closed'**
  String get dayClosedTitle;

  /// Under the Day closed card's title: the day, the manager who approved the close, and when.
  ///
  /// In en, this message translates to:
  /// **'{date} settled by {name} at {time}'**
  String dayClosedSettled(String date, String name, String time);

  /// Under the Day closed card's title when the manager's name is not known on this tablet.
  ///
  /// In en, this message translates to:
  /// **'{date} settled at {time}'**
  String dayClosedSettledAt(String date, String time);

  /// Day closed card row: the Z-report's number.
  ///
  /// In en, this message translates to:
  /// **'Z-report #'**
  String get dayClosedZReport;

  /// Day closed card row: the day's gross sales, and how many orders were completed.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{Gross sales (1 order)} other{Gross sales ({count} orders)}}'**
  String dayClosedGross(int count);

  /// Day closed card row: the counted cash against the expected.
  ///
  /// In en, this message translates to:
  /// **'Cash variance'**
  String get dayClosedVariance;

  /// Cash variance when the counted cash matched.
  ///
  /// In en, this message translates to:
  /// **'{amount} (Exact)'**
  String dayClosedExact(String amount);

  /// Cash variance when more cash was counted than expected.
  ///
  /// In en, this message translates to:
  /// **'+{amount} (Over)'**
  String dayClosedOver(String amount);

  /// Cash variance when less cash was counted than expected.
  ///
  /// In en, this message translates to:
  /// **'−{amount} (Short)'**
  String dayClosedShort(String amount);

  /// Day closed card row: the day's card and e-wallet payments.
  ///
  /// In en, this message translates to:
  /// **'Card & QR batch'**
  String get dayClosedBatch;

  /// Card & QR batch: what card and e-wallet payments collected.
  ///
  /// In en, this message translates to:
  /// **'Settled ({amount})'**
  String dayClosedBatchSettled(String amount);

  /// Card & QR batch with no connection.
  ///
  /// In en, this message translates to:
  /// **'Settles when back online'**
  String get dayClosedBatchOffline;

  /// In the Day closed card's figure box when the Z-report is not on this tablet and it is offline.
  ///
  /// In en, this message translates to:
  /// **'The Z-report shows when back online.'**
  String get dayClosedNoReport;

  /// Day closed card button: prints the Z-report.
  ///
  /// In en, this message translates to:
  /// **'Print Z-report'**
  String get dayClosedPrint;

  /// Day closed card button: goes to Current drawer.
  ///
  /// In en, this message translates to:
  /// **'Back to Cash & Setup'**
  String get dayClosedBack;

  /// Day closed card button: locks the POS until the next day.
  ///
  /// In en, this message translates to:
  /// **'Lock POS for night'**
  String get dayClosedLock;

  /// Under Lock POS for night: where the next business day is opened.
  ///
  /// In en, this message translates to:
  /// **'Reopen from Tables or Takeaway.'**
  String get dayClosedReopen;

  /// Toast after Print Z-report.
  ///
  /// In en, this message translates to:
  /// **'Printing Z-report {number}'**
  String dayClosedToastPrint(String number);

  /// Toast after Lock POS for night.
  ///
  /// In en, this message translates to:
  /// **'POS locked. The business day stays closed.'**
  String get dayClosedToastLocked;

  /// The summary report dialog's title.
  ///
  /// In en, this message translates to:
  /// **'Summary report'**
  String get summaryReportTitle;

  /// The summary report's counter list label.
  ///
  /// In en, this message translates to:
  /// **'Counter'**
  String get summaryReportCounter;

  /// The summary report's business day list label.
  ///
  /// In en, this message translates to:
  /// **'Business day'**
  String get summaryReportDay;

  /// The summary report's counter choice for the whole outlet.
  ///
  /// In en, this message translates to:
  /// **'All counters'**
  String get summaryReportAllCounters;

  /// Summary report row: net sales.
  ///
  /// In en, this message translates to:
  /// **'Net sales'**
  String get summaryReportNet;

  /// Summary report row: how many bills (orders) were completed.
  ///
  /// In en, this message translates to:
  /// **'Bills'**
  String get summaryReportBills;

  /// Summary report row: cash collected.
  ///
  /// In en, this message translates to:
  /// **'Cash'**
  String get summaryReportCash;

  /// Summary report row: card and e-wallet payments collected.
  ///
  /// In en, this message translates to:
  /// **'Cards and e-wallets'**
  String get summaryReportCards;

  /// Summary report row: discounts given.
  ///
  /// In en, this message translates to:
  /// **'Discounts'**
  String get summaryReportDiscounts;

  /// Summary report row: voided and refunded orders.
  ///
  /// In en, this message translates to:
  /// **'Voids and refunds'**
  String get summaryReportVoids;

  /// Summary report, Voids and refunds: how many orders were voided or refunded, and the refunds.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 order ({amount})} other{{count} orders ({amount})}}'**
  String summaryReportVoidsValue(int count, String amount);

  /// In the summary report's place when it can't be read.
  ///
  /// In en, this message translates to:
  /// **'The summary needs a connection.'**
  String get summaryReportOffline;

  /// Closes the summary report.
  ///
  /// In en, this message translates to:
  /// **'Done'**
  String get summaryReportDone;

  /// Prints the summary report.
  ///
  /// In en, this message translates to:
  /// **'Print'**
  String get summaryReportPrint;

  /// Toast after Print on the summary report.
  ///
  /// In en, this message translates to:
  /// **'Printing summary for {counter}, {date}'**
  String summaryReportToastPrint(String counter, String date);

  /// Devices with no device known on this counter (until printers and scanners are wired).
  ///
  /// In en, this message translates to:
  /// **'No devices set up on this counter yet.'**
  String get devicesNone;

  /// Devices: the pill of a device that is connected and working.
  ///
  /// In en, this message translates to:
  /// **'Ready'**
  String get devicesReady;

  /// Devices: the status line of a device that is not connected, in its warning card.
  ///
  /// In en, this message translates to:
  /// **'Not connected'**
  String get devicesNotConnected;

  /// Devices: the button that sends a test to a ready device (a test page to a printer).
  ///
  /// In en, this message translates to:
  /// **'Test'**
  String get devicesTest;

  /// Devices: the button that looks for a device that is not connected.
  ///
  /// In en, this message translates to:
  /// **'Reconnect'**
  String get devicesReconnect;

  /// Toast after Reconnect on Devices: the tablet is looking for the device.
  ///
  /// In en, this message translates to:
  /// **'Looking for {device}'**
  String devicesToastReconnect(String device);

  /// Toast after Test on Devices: a test was sent to the device.
  ///
  /// In en, this message translates to:
  /// **'Test page sent to {device}'**
  String devicesToastTest(String device);

  /// Counter & modes: the row of the training mode switch (practice sales that are not recorded).
  ///
  /// In en, this message translates to:
  /// **'Training mode'**
  String get settingsTrainingMode;

  /// Counter & modes: the line under Training mode (practice sales are not recorded).
  ///
  /// In en, this message translates to:
  /// **'No sales recorded'**
  String get settingsTrainingNote;

  /// Counter & modes: the row of the switch that tries the tablet as if it were offline.
  ///
  /// In en, this message translates to:
  /// **'Offline mode test'**
  String get settingsOfflineTest;

  /// Counter & modes: beside a switch that cannot be used yet.
  ///
  /// In en, this message translates to:
  /// **'Not available yet'**
  String get settingsNotAvailable;

  /// Counter & modes: the row naming the counter this tablet is paired to (read only).
  ///
  /// In en, this message translates to:
  /// **'Counter assignment'**
  String get settingsCounterAssignment;

  /// Title of the Clock in / out dialog, and of the lock screen's who-and-PIN step before it.
  ///
  /// In en, this message translates to:
  /// **'Clock in / out'**
  String get clockTitle;

  /// Under the Clock in / out dialog's title: the person's full name and role.
  ///
  /// In en, this message translates to:
  /// **'{name}, {role}'**
  String clockSubtitle(String name, String role);

  /// Clock in / out: the label over the time the person clocked in.
  ///
  /// In en, this message translates to:
  /// **'Clocked in'**
  String get clockClockedIn;

  /// Clock in / out: the label while the person is not clocked in.
  ///
  /// In en, this message translates to:
  /// **'Not clocked in'**
  String get clockNotClockedIn;

  /// Clock in / out: the button that clocks the person in.
  ///
  /// In en, this message translates to:
  /// **'Clock in'**
  String get clockIn;

  /// Clock in / out and Clock out staff: the button that clocks a person out.
  ///
  /// In en, this message translates to:
  /// **'Clock out'**
  String get clockOut;

  /// Clock in / out from the staff menu: locks the tablet so the next person signs in.
  ///
  /// In en, this message translates to:
  /// **'Switch staff'**
  String get clockSwitchStaff;

  /// Toast after clocking in.
  ///
  /// In en, this message translates to:
  /// **'Clocked in at {time}'**
  String clockToastIn(String time);

  /// Toast after clocking out.
  ///
  /// In en, this message translates to:
  /// **'Clocked out at {time}'**
  String clockToastOut(String time);

  /// Toast when the tablet refuses a clock in or out; code is the rule's code.
  ///
  /// In en, this message translates to:
  /// **'Couldn\'t record that clocking ({code}).'**
  String clockFailed(String code);

  /// The lock screen's Clock in / out step: who is clocking, and their PIN.
  ///
  /// In en, this message translates to:
  /// **'Pick yourself and enter your PIN.'**
  String get clockWho;

  /// The lock screen's Clock in / out step: the heading over the staff and the PIN pad.
  ///
  /// In en, this message translates to:
  /// **'Your PIN'**
  String get clockYourPin;

  /// The lock screen's Clock in / out step: the button that checks the PIN and opens Clock in / out.
  ///
  /// In en, this message translates to:
  /// **'Continue'**
  String get clockContinue;

  /// The lock screen's Clock in / out step with no staff to pick.
  ///
  /// In en, this message translates to:
  /// **'No staff on this tablet yet.'**
  String get clockNoStaff;

  /// Title of the Clock out staff dialog (End of day): everyone still clocked in.
  ///
  /// In en, this message translates to:
  /// **'Clock out staff'**
  String get clockOutStaffTitle;

  /// Clock out staff: the line under the signed-in person's name, in place of their role.
  ///
  /// In en, this message translates to:
  /// **'You'**
  String get clockOutStaffYou;

  /// Clock out staff: when the person clocked in.
  ///
  /// In en, this message translates to:
  /// **'In since {time}'**
  String clockInSince(String time);

  /// Clock out staff: in place of the Clock out button once the person is clocked out.
  ///
  /// In en, this message translates to:
  /// **'Out at {time}'**
  String clockOutAt(String time);

  /// Clock out staff: in place of the Clock out button when the person was clocked out elsewhere.
  ///
  /// In en, this message translates to:
  /// **'Clocked out'**
  String get clockOutGone;

  /// Clock out staff with nobody clocked in.
  ///
  /// In en, this message translates to:
  /// **'Everyone clocked out'**
  String get clockEveryoneOut;

  /// The Clock in / out and Clock out staff dialogs' button that closes them.
  ///
  /// In en, this message translates to:
  /// **'Done'**
  String get clockDone;

  /// The approval's line when the lock screen's End of day is tapped: a manager signs in to End of day.
  ///
  /// In en, this message translates to:
  /// **'Open End of day'**
  String get lockEndOfDayWhat;

  /// The Orders hub's switch: online orders waiting to be accepted (T15).
  ///
  /// In en, this message translates to:
  /// **'Incoming'**
  String get ordersHubIncoming;

  /// The Orders hub's switch: the orders sent to the kitchen, not yet collected.
  ///
  /// In en, this message translates to:
  /// **'Queue'**
  String get ordersHubQueue;

  /// The Orders hub's switch: the business day's paid, voided, cancelled and refunded orders.
  ///
  /// In en, this message translates to:
  /// **'Order history'**
  String get ordersHubHistory;

  /// The Orders hub's button to look up a delivery platform's order (T15).
  ///
  /// In en, this message translates to:
  /// **'Find delivery order'**
  String get ordersHubFindDelivery;

  /// The Queue's first column: orders sent to the kitchen, not started.
  ///
  /// In en, this message translates to:
  /// **'New'**
  String get queueNew;

  /// The Queue's second column: orders the kitchen is making.
  ///
  /// In en, this message translates to:
  /// **'Preparing'**
  String get queuePreparing;

  /// The Queue's third column: orders made, waiting to be collected.
  ///
  /// In en, this message translates to:
  /// **'Ready'**
  String get queueReady;

  /// A Queue column with no cards.
  ///
  /// In en, this message translates to:
  /// **'No orders'**
  String get queueNone;

  /// Where a Queue card comes from: a table's order.
  ///
  /// In en, this message translates to:
  /// **'Dine-in, {table}'**
  String queueSourceTable(String table);

  /// A Queue card's source when its order was sent in several rounds.
  ///
  /// In en, this message translates to:
  /// **'{source}, round {number}'**
  String queueSourceRound(String source, int number);

  /// How long a Queue card has waited.
  ///
  /// In en, this message translates to:
  /// **'{minutes} min'**
  String queueMinutes(int minutes);

  /// How long a late Queue card has waited (the whole wait, 10 minutes or more).
  ///
  /// In en, this message translates to:
  /// **'{minutes} min late'**
  String queueMinutesLate(int minutes);

  /// How long a Queue card has been ready.
  ///
  /// In en, this message translates to:
  /// **'Ready {minutes} min'**
  String queueReadyMinutes(int minutes);

  /// A New card's button: the kitchen starts it.
  ///
  /// In en, this message translates to:
  /// **'Start'**
  String get queueStart;

  /// A Preparing card's button: the order is made.
  ///
  /// In en, this message translates to:
  /// **'Ready'**
  String get queueMarkReady;

  /// A Ready card's button: the order was handed over.
  ///
  /// In en, this message translates to:
  /// **'Collected'**
  String get queueCollect;

  /// The button of a Queue card whose items were all voided: takes it off the board.
  ///
  /// In en, this message translates to:
  /// **'Clear'**
  String get queueClear;

  /// Toast after Ready on the Queue.
  ///
  /// In en, this message translates to:
  /// **'Order {number} ready'**
  String queueToastReady(String number);

  /// Toast after Collected on the Queue; with Undo.
  ///
  /// In en, this message translates to:
  /// **'Order {number} collected'**
  String queueToastCollected(String number);

  /// Toast after Clear on the Queue; with Undo.
  ///
  /// In en, this message translates to:
  /// **'Order {number} cleared'**
  String queueToastCleared(String number);

  /// Toast when an order on the Queue was voided or cancelled on another till.
  ///
  /// In en, this message translates to:
  /// **'Order {number} is no longer in the kitchen'**
  String queueToastGone(String number);

  /// Order history's search field placeholder: matches the order number or an item's name.
  ///
  /// In en, this message translates to:
  /// **'Search order # or item'**
  String get historySearchHint;

  /// Order history's period filter: the whole business day.
  ///
  /// In en, this message translates to:
  /// **'Today'**
  String get historyToday;

  /// Order history's period filter: orders opened in the last hour.
  ///
  /// In en, this message translates to:
  /// **'Last hour'**
  String get historyLastHour;

  /// Order history's channel filter pill, with the channel chosen.
  ///
  /// In en, this message translates to:
  /// **'Channel: {value}'**
  String historyChannel(String value);

  /// Order history's status filter pill, with the status chosen.
  ///
  /// In en, this message translates to:
  /// **'Status: {value}'**
  String historyStatus(String value);

  /// Order history's filter option: no filter on the channel or status.
  ///
  /// In en, this message translates to:
  /// **'All'**
  String get historyAll;

  /// Order history: the channel of an order taken at a till (the Channel column and filter).
  ///
  /// In en, this message translates to:
  /// **'POS'**
  String get historyChannelPos;

  /// Order history: a paid order's status tag, and the status filter's option.
  ///
  /// In en, this message translates to:
  /// **'Paid'**
  String get historyPaid;

  /// Order history: a voided order's status tag, and the status filter's option.
  ///
  /// In en, this message translates to:
  /// **'Voided'**
  String get historyVoided;

  /// Order history: a cancelled order's status tag, and the status filter's option.
  ///
  /// In en, this message translates to:
  /// **'Cancelled'**
  String get historyCancelled;

  /// Order history: a refunded order's status tag, and the status filter's option (part refunds included).
  ///
  /// In en, this message translates to:
  /// **'Refunded'**
  String get historyRefunded;

  /// Order history: the status tag of an order refunded in part.
  ///
  /// In en, this message translates to:
  /// **'Part refunded'**
  String get historyPartRefunded;

  /// Order history's button that turns every filter off.
  ///
  /// In en, this message translates to:
  /// **'Clear filters'**
  String get historyClearFilters;

  /// Order history's column header: the order number.
  ///
  /// In en, this message translates to:
  /// **'Order'**
  String get historyColOrder;

  /// Order history's column header: when the order was opened; tapping it flips the sort.
  ///
  /// In en, this message translates to:
  /// **'Time'**
  String get historyColTime;

  /// Order history's column header: where the order came from.
  ///
  /// In en, this message translates to:
  /// **'Channel'**
  String get historyColChannel;

  /// Order history's column header: the order's items.
  ///
  /// In en, this message translates to:
  /// **'Items'**
  String get historyColItems;

  /// Order history's column header: the order's total.
  ///
  /// In en, this message translates to:
  /// **'Total'**
  String get historyColTotal;

  /// Order history's column header: paid, voided, cancelled or refunded.
  ///
  /// In en, this message translates to:
  /// **'Status'**
  String get historyColStatus;

  /// Order history's column header over Reprint and Details.
  ///
  /// In en, this message translates to:
  /// **'Actions'**
  String get historyColActions;

  /// Screen reader label of the Time header while the newest order is first.
  ///
  /// In en, this message translates to:
  /// **'Sort by time, newest first'**
  String get historySortNewest;

  /// Screen reader label of the Time header while the oldest order is first.
  ///
  /// In en, this message translates to:
  /// **'Sort by time, oldest first'**
  String get historySortOldest;

  /// An item in Order history's Items column and an order's detail: how many, and its name.
  ///
  /// In en, this message translates to:
  /// **'{quantity}× {name}'**
  String historyItem(int quantity, String name);

  /// Order history's and an order detail's button: print the receipt again.
  ///
  /// In en, this message translates to:
  /// **'Reprint'**
  String get historyReprint;

  /// Order history's button that opens an order's detail.
  ///
  /// In en, this message translates to:
  /// **'Details'**
  String get historyDetails;

  /// Order history with a search that found nothing.
  ///
  /// In en, this message translates to:
  /// **'No orders match “{query}”'**
  String historyNoMatch(String query);

  /// Order history with filters on that found nothing.
  ///
  /// In en, this message translates to:
  /// **'No orders match these filters'**
  String get historyNoMatchFilters;

  /// Order history with no filter on and no order yet.
  ///
  /// In en, this message translates to:
  /// **'No orders yet today'**
  String get historyNoneYet;

  /// Under Order history's no-match line.
  ///
  /// In en, this message translates to:
  /// **'Clear the filters to see every order today.'**
  String get historyClearHint;

  /// Under Order history's empty line.
  ///
  /// In en, this message translates to:
  /// **'Orders show here as they are paid.'**
  String get historyNoneHint;

  /// Order history while the tablet is offline: the history is the server's.
  ///
  /// In en, this message translates to:
  /// **'Order history needs a connection.'**
  String get historyOffline;

  /// Under Order history's offline line.
  ///
  /// In en, this message translates to:
  /// **'Orders show here when the tablet is back online.'**
  String get historyOfflineHint;

  /// Order history when the server's answer failed.
  ///
  /// In en, this message translates to:
  /// **'Order history didn\'t load.'**
  String get historyFailed;

  /// Order history's button that reads the history again after a failure.
  ///
  /// In en, this message translates to:
  /// **'Try again'**
  String get historyRetry;

  /// An order detail's title.
  ///
  /// In en, this message translates to:
  /// **'Order {number}'**
  String orderDetailTitle(String number);

  /// An order detail's title in the refund's reason step.
  ///
  /// In en, this message translates to:
  /// **'Refund order {number}'**
  String orderDetailRefundTitle(String number);

  /// Under a paid order's detail title: how and when it was paid, and its type.
  ///
  /// In en, this message translates to:
  /// **'Paid by {tenders} at {time}, {type}'**
  String orderDetailPaid(String tenders, String time, String type);

  /// Under a refunded order's detail title.
  ///
  /// In en, this message translates to:
  /// **'Refunded, paid by {tenders} at {time}, {type}'**
  String orderDetailRefunded(String tenders, String time, String type);

  /// Under a part-refunded order's detail title.
  ///
  /// In en, this message translates to:
  /// **'Part refunded, paid by {tenders} at {time}, {type}'**
  String orderDetailPartRefunded(String tenders, String time, String type);

  /// Under a voided order's detail title: when it was ordered.
  ///
  /// In en, this message translates to:
  /// **'Voided, ordered at {time}, {type}'**
  String orderDetailVoided(String time, String type);

  /// Under a cancelled order's detail title: when it was ordered.
  ///
  /// In en, this message translates to:
  /// **'Cancelled, ordered at {time}, {type}'**
  String orderDetailCancelled(String time, String type);

  /// Joins the tenders an order was paid with: "card and cash".
  ///
  /// In en, this message translates to:
  /// **'{a} and {b}'**
  String orderDetailAnd(String a, String b);

  /// A tender in an order detail's line, lower case: "Paid by cash".
  ///
  /// In en, this message translates to:
  /// **'cash'**
  String get orderDetailCash;

  /// A tender in an order detail's line, lower case: "Paid by card".
  ///
  /// In en, this message translates to:
  /// **'card'**
  String get orderDetailCard;

  /// A tender in an order detail's line: "Paid by DuitNow QR".
  ///
  /// In en, this message translates to:
  /// **'DuitNow QR'**
  String get orderDetailDuitNow;

  /// A tender in an order detail's line, lower case: "Paid by e-wallet".
  ///
  /// In en, this message translates to:
  /// **'e-wallet'**
  String get orderDetailEWallet;

  /// An order detail's type: dine-in at a table.
  ///
  /// In en, this message translates to:
  /// **'Dine-in {table}'**
  String orderDetailDineInTable(String table);

  /// An order detail's type: dine-in with no table.
  ///
  /// In en, this message translates to:
  /// **'Dine-in'**
  String get orderDetailDineIn;

  /// An order detail's type: takeaway.
  ///
  /// In en, this message translates to:
  /// **'Takeaway'**
  String get orderDetailTakeaway;

  /// An order detail's type: delivery.
  ///
  /// In en, this message translates to:
  /// **'Delivery'**
  String get orderDetailDelivery;

  /// An order detail's ledger row: the lines before discounts and charges.
  ///
  /// In en, this message translates to:
  /// **'Subtotal'**
  String get orderDetailSubtotal;

  /// An order detail's ledger row, with the outlet's rate.
  ///
  /// In en, this message translates to:
  /// **'Service charge {rate}'**
  String orderDetailServiceCharge(String rate);

  /// An order detail's ledger row: the sales and service tax, with its rate.
  ///
  /// In en, this message translates to:
  /// **'SST {rate}'**
  String orderDetailSst(String rate);

  /// An order detail's ledger row: the cash rounding.
  ///
  /// In en, this message translates to:
  /// **'Rounding'**
  String get orderDetailRounding;

  /// An order detail's total row: what the customer paid.
  ///
  /// In en, this message translates to:
  /// **'Total'**
  String get orderDetailTotal;

  /// Under an order detail's ledger: a cash refund comes out of this counter's drawer.
  ///
  /// In en, this message translates to:
  /// **'The refund comes out of the {counter} drawer.'**
  String refundNoteCash(String counter);

  /// Under an order detail's ledger: a card payment's refund.
  ///
  /// In en, this message translates to:
  /// **'The refund goes back to the card.'**
  String get refundNoteCard;

  /// Under an order detail's ledger: a DuitNow QR payment's refund.
  ///
  /// In en, this message translates to:
  /// **'The refund goes back to the account that paid.'**
  String get refundNoteDuitNow;

  /// Under an order detail's ledger: an e-wallet payment's refund.
  ///
  /// In en, this message translates to:
  /// **'The refund goes back to the e-wallet.'**
  String get refundNoteEWallet;

  /// Under an order detail's ledger: a refund to more than one tender, cash among them.
  ///
  /// In en, this message translates to:
  /// **'Each part goes back the way it was paid, cash from the {counter} drawer.'**
  String refundNoteMixedCash(String counter);

  /// Under an order detail's ledger: a refund to more than one tender, no cash.
  ///
  /// In en, this message translates to:
  /// **'Each part goes back the way it was paid.'**
  String get refundNoteMixed;

  /// Under an order detail's ledger while the business day is closed: no refund then.
  ///
  /// In en, this message translates to:
  /// **'Open the business day to refund.'**
  String get refundDayClosed;

  /// An order detail's button that refunds the order, with what goes back.
  ///
  /// In en, this message translates to:
  /// **'Refund {amount}'**
  String refundButton(String amount);

  /// The manager approval's line for a refund: the order, the amount and the reason.
  ///
  /// In en, this message translates to:
  /// **'Refund order {number}, {amount} ({reason})'**
  String refundWhat(String number, String amount, String reason);

  /// Toast after an order's refund is recorded.
  ///
  /// In en, this message translates to:
  /// **'Order {number} refunded'**
  String refundDone(String number);

  /// Toast after Reprint on an order (printing comes with the printers, T12).
  ///
  /// In en, this message translates to:
  /// **'Reprinting {number}'**
  String historyReprinting(String number);

  /// Toast when a refund is refused: the order was refunded already (another till).
  ///
  /// In en, this message translates to:
  /// **'This order has nothing left to refund.'**
  String get refundNothingLeft;

  /// Toast when a refund is refused: the order is not paid.
  ///
  /// In en, this message translates to:
  /// **'Only a paid order can be refunded.'**
  String get refundNotPaid;

  /// Toast when a refund or a table's action is refused in training mode.
  ///
  /// In en, this message translates to:
  /// **'End training first.'**
  String get trainingEndFirst;

  /// Toast when a refund is refused for another reason; code is the refusal's code, for support.
  ///
  /// In en, this message translates to:
  /// **'The refund wasn\'t recorded ({code}).'**
  String refundFailed(String code);

  /// The floor's header button: move a seated table's order to a free table (also the Move mode's name).
  ///
  /// In en, this message translates to:
  /// **'Move table'**
  String get tablesMoveTable;

  /// The floor's header button: merge two seated tables onto one bill.
  ///
  /// In en, this message translates to:
  /// **'Merge'**
  String get tablesMerge;

  /// Screen reader label of the floor header's ⋯ button (Table display, Edit floor plan).
  ///
  /// In en, this message translates to:
  /// **'Table options'**
  String get tablesOptions;

  /// A free table's tile on the floor: how many seats it has.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 seat} other{{count} seats}}'**
  String tablesSeats(int count);

  /// The badge on a table whose bill was printed.
  ///
  /// In en, this message translates to:
  /// **'Bill'**
  String get tablesBill;

  /// The badge on a table seated an hour or more, and the Key's legend for it.
  ///
  /// In en, this message translates to:
  /// **'1h+'**
  String get tablesLongStay;

  /// A table's dining time under an hour, in minutes.
  ///
  /// In en, this message translates to:
  /// **'{minutes}m'**
  String tablesMinutes(int minutes);

  /// A table's dining time in whole hours.
  ///
  /// In en, this message translates to:
  /// **'{hours}h'**
  String tablesHours(int hours);

  /// A table's dining time over an hour: hours and minutes.
  ///
  /// In en, this message translates to:
  /// **'{hours}h {minutes}m'**
  String tablesHoursMinutes(int hours, int minutes);

  /// A table's tile: its guests out of its seats.
  ///
  /// In en, this message translates to:
  /// **'{guests}/{seats}'**
  String tablesGuestsOfSeats(int guests, int seats);

  /// Screen reader label of a free table's tile.
  ///
  /// In en, this message translates to:
  /// **'{name}, free, {seats}'**
  String tablesTileFree(String name, String seats);

  /// Screen reader label of a seated table's tile. What the tile shows follows (tablesTileValue).
  ///
  /// In en, this message translates to:
  /// **'{name}, seated'**
  String tablesTileSeated(String name);

  /// Screen reader label of a table whose bill was printed. What the tile shows follows (tablesTileValue).
  ///
  /// In en, this message translates to:
  /// **'{name}, bill printed'**
  String tablesTileBilled(String name);

  /// A table tile's screen reader label so far and the next thing the tile shows.
  ///
  /// In en, this message translates to:
  /// **'{said}, {value}'**
  String tablesTileValue(String said, String value);

  /// Screen reader words for the guests on a table's tile (2/4).
  ///
  /// In en, this message translates to:
  /// **'{guests, plural, =1{1 guest} other{{guests} guests}} of {seats}'**
  String tablesTileGuests(int guests, String seats);

  /// Screen reader label of the floor's zoom controls.
  ///
  /// In en, this message translates to:
  /// **'Zoom'**
  String get tablesZoom;

  /// The floor's zoom out button.
  ///
  /// In en, this message translates to:
  /// **'Zoom out'**
  String get tablesZoomOut;

  /// The floor's zoom in button.
  ///
  /// In en, this message translates to:
  /// **'Zoom in'**
  String get tablesZoomIn;

  /// The floor's zoom level.
  ///
  /// In en, this message translates to:
  /// **'{percent}%'**
  String tablesZoomPercent(int percent);

  /// The floor's button that zooms to show every table of the area.
  ///
  /// In en, this message translates to:
  /// **'Fit'**
  String get tablesFit;

  /// Screen reader label of an area's button on the floor: its name and occupied tables.
  ///
  /// In en, this message translates to:
  /// **'{area}, {count} occupied'**
  String tablesAreaSemantics(String area, int count);

  /// The floor's button that shows what the tiles' colours mean.
  ///
  /// In en, this message translates to:
  /// **'Key'**
  String get tablesKey;

  /// The floor Key's row about the tiles' look.
  ///
  /// In en, this message translates to:
  /// **'Card'**
  String get tablesKeyCard;

  /// The floor Key's row about the dining-time ring's colours.
  ///
  /// In en, this message translates to:
  /// **'Time'**
  String get tablesKeyTime;

  /// The floor Key: the area's free tables.
  ///
  /// In en, this message translates to:
  /// **'{count} Free'**
  String tablesKeyFree(int count);

  /// The floor Key: the area's tables whose bill was printed.
  ///
  /// In en, this message translates to:
  /// **'{count} Bill'**
  String tablesKeyBill(int count);

  /// The floor Key: the ring's colour under 30 minutes.
  ///
  /// In en, this message translates to:
  /// **'<30m'**
  String get tablesKeyUnder30;

  /// The floor Key: the ring's colour from 30 minutes to an hour.
  ///
  /// In en, this message translates to:
  /// **'30–60m'**
  String get tablesKeyThirtyToSixty;

  /// The floor Key's note: a tile's size follows its seats.
  ///
  /// In en, this message translates to:
  /// **'Tile size reflects 2, 4, and 6-top seating'**
  String get tablesKeyNote;

  /// The floor's ⋯ menu heading: what the tiles show.
  ///
  /// In en, this message translates to:
  /// **'Table display'**
  String get tablesDisplayTitle;

  /// Beside Table display: at most two can be chosen.
  ///
  /// In en, this message translates to:
  /// **'Max 2'**
  String get tablesDisplayMax;

  /// Table display chip: the tiles show the bill.
  ///
  /// In en, this message translates to:
  /// **'Amount'**
  String get tablesDisplayAmount;

  /// Table display chip: the tiles show how long the table has been seated.
  ///
  /// In en, this message translates to:
  /// **'Dining time'**
  String get tablesDisplayDiningTime;

  /// Table display chip: the tiles show guests out of seats.
  ///
  /// In en, this message translates to:
  /// **'Guests'**
  String get tablesDisplayGuests;

  /// The floor's ⋯ menu row that opens the floor plan editor (a manager's).
  ///
  /// In en, this message translates to:
  /// **'Edit floor plan'**
  String get tablesEditFloorPlan;

  /// The tag beside Edit floor plan: it needs a manager.
  ///
  /// In en, this message translates to:
  /// **'Manager'**
  String get tablesManagerTag;

  /// Under Edit floor plan while the tablet is offline.
  ///
  /// In en, this message translates to:
  /// **'Editing the floor plan needs a connection.'**
  String get tablesEditNeedsConnection;

  /// The floor when the outlet has no areas.
  ///
  /// In en, this message translates to:
  /// **'No tables set up yet.'**
  String get tablesNoneTitle;

  /// Under the floor's no-tables line.
  ///
  /// In en, this message translates to:
  /// **'A manager can add them in Edit floor plan.'**
  String get tablesNoneBody;

  /// The lock screen's Occupied tables figure: tables seated or billed, of every table.
  ///
  /// In en, this message translates to:
  /// **'{occupied} / {total}'**
  String tablesOccupiedOfTotal(int occupied, int total);

  /// The table's ticket: its header (name is the table's).
  ///
  /// In en, this message translates to:
  /// **'Table {name}'**
  String tableTicketTitle(String name);

  /// The table's ticket header while the table's name is not known.
  ///
  /// In en, this message translates to:
  /// **'Table'**
  String get tableTicketTitleUnnamed;

  /// Screen reader label of the table's ticket back arrow.
  ///
  /// In en, this message translates to:
  /// **'Back to Tables'**
  String get tableTicketBack;

  /// The band over a round of lines the kitchen has not finished.
  ///
  /// In en, this message translates to:
  /// **'Sent to kitchen'**
  String get tableTicketSentBand;

  /// The band over a round of lines all served.
  ///
  /// In en, this message translates to:
  /// **'Served'**
  String get tableTicketServedBand;

  /// A sent line's tag: the kitchen is preparing it.
  ///
  /// In en, this message translates to:
  /// **'Preparing'**
  String get tableTicketLinePreparing;

  /// A sent line's tag: it was served.
  ///
  /// In en, this message translates to:
  /// **'Served'**
  String get tableTicketLineServed;

  /// A sent line's quantity, before its name.
  ///
  /// In en, this message translates to:
  /// **'{quantity}×'**
  String tableTicketQuantity(int quantity);

  /// The table's ticket total: service charge (its rate) and SST are in it. Opens the breakdown.
  ///
  /// In en, this message translates to:
  /// **'+{rate} SC & SST'**
  String tableTicketChargesChip(String rate);

  /// A breakdown row when a line is takeaway: the charge is on the dine-in lines only.
  ///
  /// In en, this message translates to:
  /// **'Service charge {rate} (dine-in items)'**
  String tableTicketServiceChargeDineIn(String rate);

  /// The table's ticket button: opens checkout for the table's order.
  ///
  /// In en, this message translates to:
  /// **'Pay bill'**
  String get tableTicketPayBill;

  /// The table's ticket button: sends the new items to the kitchen; count is their units.
  ///
  /// In en, this message translates to:
  /// **'Send {count} new'**
  String tableTicketSend(int count);

  /// The table's ticket button: prints the bill for the table.
  ///
  /// In en, this message translates to:
  /// **'Print bill'**
  String get tableTicketPrintBill;

  /// Toast after Send on a table's ticket; table is tableTicketTitle.
  ///
  /// In en, this message translates to:
  /// **'Sent to kitchen for {table}'**
  String tableTicketSent(String table);

  /// Under the table's Dining option menu title; table is tableTicketTitle.
  ///
  /// In en, this message translates to:
  /// **'{table}. Takeaway packs every item to go; the table stays on the bill.'**
  String tableTicketDiningSubtitle(String table);

  /// Toast after the table's Dining option turned to Takeaway, nothing sent yet.
  ///
  /// In en, this message translates to:
  /// **'All items to takeaway'**
  String get tableTicketAllTakeaway;

  /// Toast after the table's Dining option turned to Takeaway, some items already at the kitchen.
  ///
  /// In en, this message translates to:
  /// **'All items to takeaway. Kitchen told to pack the sent ones'**
  String get tableTicketAllTakeawaySent;

  /// Toast after the table's Dining option turned back to Dine-in.
  ///
  /// In en, this message translates to:
  /// **'All items back to dine-in'**
  String get tableTicketAllDineIn;

  /// The item options sheet on a table's ticket: Dine-in or Takeaway for the line.
  ///
  /// In en, this message translates to:
  /// **'Serving option'**
  String get itemServingOption;

  /// The dialog a takeaway ticket's Dine-in opens: the free tables.
  ///
  /// In en, this message translates to:
  /// **'Pick a table'**
  String get tablesPickTitle;

  /// Under Pick a table, when the ticket has items; count is their units.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{The 1 item on this ticket goes to the table you pick.} other{The {count} items on this ticket go to the table you pick.}}'**
  String tablesPickItems(int count);

  /// Under Pick a table, when the ticket is empty.
  ///
  /// In en, this message translates to:
  /// **'Free tables'**
  String get tablesPickFree;

  /// Pick a table when every table is seated.
  ///
  /// In en, this message translates to:
  /// **'No free tables'**
  String get tablesPickNoneTitle;

  /// Under No free tables.
  ///
  /// In en, this message translates to:
  /// **'Seat the guests when a table frees up, or take the order as Takeaway.'**
  String get tablesPickNoneBody;

  /// Title of the dialog a sent line opens: its quantity and name. Also the item in sentLineToTakeaway and voidLineWhat.
  ///
  /// In en, this message translates to:
  /// **'{quantity}× {name}'**
  String sentLineTitle(int quantity, String name);

  /// Under the sent line dialog's title: when the line went to the kitchen, which is still preparing it.
  ///
  /// In en, this message translates to:
  /// **'Sent at {time}, preparing'**
  String sentLinePreparing(String time);

  /// Under the sent line dialog's title: when the line went to the kitchen; it was served.
  ///
  /// In en, this message translates to:
  /// **'Sent at {time}, served'**
  String sentLineServed(String time);

  /// Under the sent line dialog's title when the line has options; status is sentLinePreparing or sentLineServed.
  ///
  /// In en, this message translates to:
  /// **'{status}. {options}'**
  String sentLineWithOptions(String status, String options);

  /// The sent line dialog's button: takes the line off the bill, with a manager's approval.
  ///
  /// In en, this message translates to:
  /// **'Void item'**
  String get sentLineVoid;

  /// Closes the sent line dialog.
  ///
  /// In en, this message translates to:
  /// **'Done'**
  String get sentLineDone;

  /// Toast after a sent line turned to takeaway; item is sentLineTitle.
  ///
  /// In en, this message translates to:
  /// **'Kitchen told to pack {item}'**
  String sentLineToTakeaway(String item);

  /// Toast after a sent line turned back to dine-in.
  ///
  /// In en, this message translates to:
  /// **'{name} back to dine-in'**
  String sentLineToDineIn(String name);

  /// What the manager approves: voiding a sent line; item is sentLineTitle.
  ///
  /// In en, this message translates to:
  /// **'Void {item}'**
  String voidLineWhat(String item);

  /// Toast after a sent line was voided.
  ///
  /// In en, this message translates to:
  /// **'{name} voided ({reason})'**
  String voidLineDone(String name, String reason);

  /// What the manager approves: voiding a table's whole unpaid order; table is tableTicketTitle.
  ///
  /// In en, this message translates to:
  /// **'Void order {number}, {table}'**
  String voidOrderWhat(String number, String table);

  /// Toast on the floor after a table's order was voided; table is tableTicketTitle.
  ///
  /// In en, this message translates to:
  /// **'Order {number} voided. {table} is free'**
  String voidOrderDone(String number, String table);

  /// The manager approval's button when voiding a sent line or a table's order.
  ///
  /// In en, this message translates to:
  /// **'Approve void'**
  String get voidApprove;

  /// The table's order menu row: moves its order to another table.
  ///
  /// In en, this message translates to:
  /// **'Move table'**
  String get orderMenuMove;

  /// The table's order menu row: voids the order, some of it sent to the kitchen, with a manager's approval.
  ///
  /// In en, this message translates to:
  /// **'Void order'**
  String get orderMenuVoid;

  /// Toast after Print bill at a table; table is tableTicketTitle.
  ///
  /// In en, this message translates to:
  /// **'Bill printed for {table}'**
  String tableTicketBillPrinted(String table);

  /// Toast when Move table is tapped while the ticket has items not yet sent.
  ///
  /// In en, this message translates to:
  /// **'Send or clear the new items before moving the table'**
  String get moveTableNewItems;

  /// Toast when Move table is tapped with no order on the table; table is its name alone.
  ///
  /// In en, this message translates to:
  /// **'{table} has no order yet, so there is nothing to move'**
  String moveTableNoOrder(String table);

  /// Under Checkout's title for a table's order.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 guest} other{{count} guests}}'**
  String checkoutGuests(int count);

  /// Screen reader label of Checkout's back button for a table's order; table is tableTicketTitle.
  ///
  /// In en, this message translates to:
  /// **'Back to {table}'**
  String checkoutBackToTable(String table);

  /// Under Payment completed, for a table's order; table is tableTicketTitle.
  ///
  /// In en, this message translates to:
  /// **'Order {number}, {table}'**
  String paidSubtitleTable(String number, String table);

  /// Toast on the floor after a table's order was paid; said is what happened to the receipt, table is tableTicketTitle.
  ///
  /// In en, this message translates to:
  /// **'{said}. {table} is free'**
  String paidFinishedTable(String said, String table);

  /// Under Move table's title on the floor, no table picked yet.
  ///
  /// In en, this message translates to:
  /// **'Step 1 of 2: tap the table to move'**
  String get tablesMoveStepFirst;

  /// Under Move table's title, the table to move picked (two guests or fewer).
  ///
  /// In en, this message translates to:
  /// **'Step 2 of 2: tap a free table'**
  String get tablesMoveStepSecond;

  /// Under Move table's title, the table to move picked; guests is its number of guests, 3 or more.
  ///
  /// In en, this message translates to:
  /// **'Step 2 of 2: tap a free table with {guests} or more seats'**
  String tablesMoveStepSecondSeats(int guests);

  /// Under Move table's title, both tables picked.
  ///
  /// In en, this message translates to:
  /// **'Ready: {from} moves to {to} with its order and guests'**
  String tablesMoveReady(String from, String to);

  /// Button: confirm moving a table's order to a free table.
  ///
  /// In en, this message translates to:
  /// **'Move {from} to {to}'**
  String tablesMoveConfirm(String from, String to);

  /// Toast after a table's order was moved.
  ///
  /// In en, this message translates to:
  /// **'{from} moved to {to}'**
  String tablesMoveDone(String from, String to);

  /// The floor's Merge mode: its title, and its Confirm button until two tables are picked.
  ///
  /// In en, this message translates to:
  /// **'Merge tables'**
  String get tablesMergeTitle;

  /// Under Merge tables' title on the floor, no table picked yet.
  ///
  /// In en, this message translates to:
  /// **'Step 1 of 2: tap the first table to merge'**
  String get tablesMergeStepFirst;

  /// Under Merge tables' title, the first table picked.
  ///
  /// In en, this message translates to:
  /// **'Step 2 of 2: tap the table to merge {from} with'**
  String tablesMergeStepSecond(String from);

  /// Under Merge tables' title, both tables picked.
  ///
  /// In en, this message translates to:
  /// **'Ready: {from} joins {to} on one bill'**
  String tablesMergeReady(String from, String to);

  /// Button: confirm merging two tables onto one bill.
  ///
  /// In en, this message translates to:
  /// **'Merge {from} and {to}'**
  String tablesMergeConfirm(String from, String to);

  /// Toast after a table's order joined another's.
  ///
  /// In en, this message translates to:
  /// **'{from} merged into {to}'**
  String tablesMergeDone(String from, String to);

  /// Toast when two tables can't merge because each has a bill discount.
  ///
  /// In en, this message translates to:
  /// **'Remove the bill discount from {from} or {to} first.'**
  String tablesMergeDiscounts(String from, String to);

  /// Toast when two tables can't merge because both orders have the same item discount.
  ///
  /// In en, this message translates to:
  /// **'{from} and {to} have the same discount. Remove it from one first.'**
  String tablesMergeSameDiscount(String from, String to);

  /// Toast when Move or Merge is confirmed but a table picked was seated, paid or changed since.
  ///
  /// In en, this message translates to:
  /// **'The tables changed, pick them again'**
  String get tablesMoveMergeChanged;

  /// Screen reader label of a picked table's chip in the floor's Move and Merge bar: takes the pick back.
  ///
  /// In en, this message translates to:
  /// **'Undo {table}'**
  String tablesUndoPick(String table);

  /// Button on the manager approval card: let the floor plan be edited.
  ///
  /// In en, this message translates to:
  /// **'Approve floor plan edit'**
  String get floorEditorApprove;

  /// Screen reader label of the floor plan editor's row of area tabs.
  ///
  /// In en, this message translates to:
  /// **'Areas'**
  String get floorEditorAreas;

  /// Button after the area tabs in the floor plan editor, with a plus icon: add an area.
  ///
  /// In en, this message translates to:
  /// **'Area'**
  String get floorEditorAddArea;

  /// Button: take back the last change to the floor plan.
  ///
  /// In en, this message translates to:
  /// **'Undo'**
  String get floorEditorUndo;

  /// Button: leave the floor plan editor without saving.
  ///
  /// In en, this message translates to:
  /// **'Discard'**
  String get floorEditorDiscard;

  /// Button: save the floor plan.
  ///
  /// In en, this message translates to:
  /// **'Save layout'**
  String get floorEditorSave;

  /// Screen reader label of the floor plan editor's switch between Select and Hand.
  ///
  /// In en, this message translates to:
  /// **'Tool'**
  String get floorEditorTool;

  /// The floor plan editor's tool that picks and moves tables.
  ///
  /// In en, this message translates to:
  /// **'Select'**
  String get floorEditorSelect;

  /// The floor plan editor's tool that moves the view of the floor.
  ///
  /// In en, this message translates to:
  /// **'Hand'**
  String get floorEditorHand;

  /// Heading over the shapes a new table can have.
  ///
  /// In en, this message translates to:
  /// **'Add table'**
  String get floorEditorAddTable;

  /// A table's shape.
  ///
  /// In en, this message translates to:
  /// **'Square'**
  String get floorEditorSquare;

  /// A table's shape.
  ///
  /// In en, this message translates to:
  /// **'Circle'**
  String get floorEditorCircle;

  /// A table's shape: a long rectangle.
  ///
  /// In en, this message translates to:
  /// **'Long'**
  String get floorEditorLong;

  /// Screen reader label of a shape in Add table.
  ///
  /// In en, this message translates to:
  /// **'Add a {shape} table'**
  String floorEditorAddShape(String shape);

  /// The floor plan editor's panel with no table picked.
  ///
  /// In en, this message translates to:
  /// **'No table selected'**
  String get floorEditorNoneTitle;

  /// Under No table selected, with the Select tool.
  ///
  /// In en, this message translates to:
  /// **'Tap a table to edit it, or drag across the floor to pick several.'**
  String get floorEditorNoneSelect;

  /// Under No table selected, with the Hand tool.
  ///
  /// In en, this message translates to:
  /// **'Tap a table to edit it.'**
  String get floorEditorNoneHand;

  /// Heading of the panel that edits the picked table.
  ///
  /// In en, this message translates to:
  /// **'Selected table'**
  String get floorEditorSelectedOne;

  /// Heading of the panel while several tables are picked.
  ///
  /// In en, this message translates to:
  /// **'Selected tables'**
  String get floorEditorSelectedMany;

  /// Screen reader label of the × that lets go of the picked table.
  ///
  /// In en, this message translates to:
  /// **'Done with this table'**
  String get floorEditorDoneOne;

  /// Screen reader label of the × that lets go of the picked tables.
  ///
  /// In en, this message translates to:
  /// **'Done with these tables'**
  String get floorEditorDoneMany;

  /// Label of the picked table's name field.
  ///
  /// In en, this message translates to:
  /// **'Table name'**
  String get floorEditorName;

  /// Label of the picked table's seat count.
  ///
  /// In en, this message translates to:
  /// **'Seats'**
  String get floorEditorSeats;

  /// What the seat stepper counts, for screen readers (One more seat).
  ///
  /// In en, this message translates to:
  /// **'seat'**
  String get floorEditorSeat;

  /// Label of the picked table's shape buttons.
  ///
  /// In en, this message translates to:
  /// **'Shape'**
  String get floorEditorShape;

  /// Screen reader label of the button that turns a long table.
  ///
  /// In en, this message translates to:
  /// **'Rotate 90 degrees'**
  String get floorEditorRotate;

  /// Button: copy the picked tables.
  ///
  /// In en, this message translates to:
  /// **'Duplicate'**
  String get floorEditorDuplicate;

  /// Button: take the picked tables off the floor plan.
  ///
  /// In en, this message translates to:
  /// **'Delete'**
  String get floorEditorDelete;

  /// The picked tables' names when there are more than six: the first six, then how many more.
  ///
  /// In en, this message translates to:
  /// **'{names} and {count} more'**
  String floorEditorNamesMore(String names, int count);

  /// Under the picked tables' names.
  ///
  /// In en, this message translates to:
  /// **'Drag one to move them together.'**
  String get floorEditorDragTogether;

  /// On a table that has an open order in the floor plan editor: it can't be edited.
  ///
  /// In en, this message translates to:
  /// **'Occupied'**
  String get floorEditorOccupied;

  /// Toast after a table was added to the floor plan.
  ///
  /// In en, this message translates to:
  /// **'{name} added'**
  String floorEditorToastAdded(String name);

  /// Toast when a new or copied table has no clear place.
  ///
  /// In en, this message translates to:
  /// **'No room left here. Move or delete a table first'**
  String get floorEditorToastNoRoom;

  /// Toast when a table is added in the floor plan editor while the floor has no area.
  ///
  /// In en, this message translates to:
  /// **'Add an area first, then its tables'**
  String get floorEditorToastNoArea;

  /// Toast when a new table is dropped on another or off the floor.
  ///
  /// In en, this message translates to:
  /// **'Tables can\'t overlap. Drop it on a clear spot'**
  String get floorEditorToastDropOverlaps;

  /// Toast when a dragged table is let go where it can't stand.
  ///
  /// In en, this message translates to:
  /// **'{name} would overlap another table'**
  String floorEditorToastOverlapsOne(String name);

  /// Toast when dragged tables are let go where they can't stand.
  ///
  /// In en, this message translates to:
  /// **'Those tables would overlap another table'**
  String get floorEditorToastOverlapsMany;

  /// Toast when a table with an open order is tapped in the floor plan editor.
  ///
  /// In en, this message translates to:
  /// **'{name} is occupied. Edit it once it is free'**
  String floorEditorToastLocked(String name);

  /// Toast after a table was copied.
  ///
  /// In en, this message translates to:
  /// **'{from} duplicated as {to}'**
  String floorEditorToastDuplicated(String from, String to);

  /// Toast after two tables or more were copied.
  ///
  /// In en, this message translates to:
  /// **'{count} tables duplicated'**
  String floorEditorToastDuplicatedMany(int count);

  /// Toast after a table was taken off the floor plan, with Undo.
  ///
  /// In en, this message translates to:
  /// **'{name} deleted'**
  String floorEditorToastDeleted(String name);

  /// Toast after two tables or more were taken off the floor plan, with Undo.
  ///
  /// In en, this message translates to:
  /// **'{count} tables deleted'**
  String floorEditorToastDeletedMany(int count);

  /// Toast when a table's new shape fits nowhere near.
  ///
  /// In en, this message translates to:
  /// **'No room for that shape here'**
  String get floorEditorToastNoShapeRoom;

  /// Toast when a long table can't be turned.
  ///
  /// In en, this message translates to:
  /// **'No room to turn {name} here'**
  String floorEditorToastNoTurnRoom(String name);

  /// Toast when a table's new name isn't allowed.
  ///
  /// In en, this message translates to:
  /// **'A table name is 1 to 4 letters or numbers'**
  String get floorEditorToastNameInvalid;

  /// Toast when a table's new name is another's.
  ///
  /// In en, this message translates to:
  /// **'{name} is already a table name'**
  String floorEditorToastNameTaken(String name);

  /// Toast when deleting a renamed table whose saved name was given to another table since.
  ///
  /// In en, this message translates to:
  /// **'{table} can\'t be deleted while another table has its old name, {name}'**
  String floorEditorToastSavedNameReused(String table, String name);

  /// Toast when there is no change to take back.
  ///
  /// In en, this message translates to:
  /// **'Nothing to undo'**
  String get floorEditorToastNothingToUndo;

  /// Title of the dialog that adds an area to the floor plan.
  ///
  /// In en, this message translates to:
  /// **'Add area'**
  String get floorEditorAddAreaTitle;

  /// Label of the new area's name field.
  ///
  /// In en, this message translates to:
  /// **'Area name'**
  String get floorEditorAreaNameLabel;

  /// Placeholder in the new area's name field.
  ///
  /// In en, this message translates to:
  /// **'Your area name'**
  String get floorEditorAreaNameHint;

  /// Button: add the area named to the floor plan.
  ///
  /// In en, this message translates to:
  /// **'Add area'**
  String get floorEditorAddAreaConfirm;

  /// Toast when a new area's name is another's.
  ///
  /// In en, this message translates to:
  /// **'{name} is already an area name'**
  String floorEditorAreaNameTaken(String name);

  /// Toast when an area is added to a floor plan that has all it can.
  ///
  /// In en, this message translates to:
  /// **'A floor plan can have up to {count} areas'**
  String floorEditorAreasFull(int count);

  /// The Save layout button while the floor plan is being saved.
  ///
  /// In en, this message translates to:
  /// **'Saving…'**
  String get floorEditorSaving;

  /// Toast after the floor plan was saved.
  ///
  /// In en, this message translates to:
  /// **'Floor plan saved'**
  String get floorEditorSaved;

  /// Toast after leaving the floor plan editor without saving what was changed.
  ///
  /// In en, this message translates to:
  /// **'Floor plan changes discarded'**
  String get floorEditorDiscarded;

  /// On the manager approval card: what is approved, when the server refused the first approval.
  ///
  /// In en, this message translates to:
  /// **'Save the floor plan'**
  String get floorEditorSaveApprovalWhat;

  /// Toast when the floor plan can't be saved offline.
  ///
  /// In en, this message translates to:
  /// **'Saving the floor plan needs a connection.'**
  String get floorEditorSaveOffline;

  /// Toast when Back Office changed the floor plan while it was being edited: the editor closes.
  ///
  /// In en, this message translates to:
  /// **'The floor plan changed in Back Office. Your changes were not saved.'**
  String get floorEditorSaveChanged;

  /// Toast when a deleted table has an open order, so the floor plan wasn't saved.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{{tables} has an open order. Keep the table, or move its order first.} other{{tables} have open orders. Keep the tables, or move their orders first.}}'**
  String floorEditorSaveTablesInUse(int count, String tables);

  /// Toast when the server refused the approval the floor plan was saved with; the approval card opens under it.
  ///
  /// In en, this message translates to:
  /// **'A manager needs to approve saving the floor plan.'**
  String get floorEditorSaveNotAllowed;

  /// Toast when the server refused tables' names (such as the name of a table taken off the floor before).
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{The floor plan wasn\'t saved: the table name {names} can\'t be used. Rename it and save again.} other{The floor plan wasn\'t saved: the table names {names} can\'t be used. Rename them and save again.}}'**
  String floorEditorSaveNamesRefused(int count, String names);

  /// Toast when the server refused the floor plan for a reason the app can't name.
  ///
  /// In en, this message translates to:
  /// **'The floor plan wasn\'t saved: a name or a place isn\'t allowed. Check the tables and save again.'**
  String get floorEditorSaveInvalid;

  /// Toast when saving the floor plan failed.
  ///
  /// In en, this message translates to:
  /// **'The floor plan wasn\'t saved. Try again.'**
  String get floorEditorSaveFailed;

  /// Split bill's tab: every guest pays the same.
  ///
  /// In en, this message translates to:
  /// **'Equally'**
  String get splitEqually;

  /// Split bill's tab: each check has its own items.
  ///
  /// In en, this message translates to:
  /// **'By item'**
  String get splitByItem;

  /// Split bill's tab: each payment is typed as it is paid.
  ///
  /// In en, this message translates to:
  /// **'By amount'**
  String get splitByAmount;

  /// The button that drops the split, in its set-up.
  ///
  /// In en, this message translates to:
  /// **'Back to full bill'**
  String get splitFullBill;

  /// Toast for a tap on By item while the bill has a single item.
  ///
  /// In en, this message translates to:
  /// **'Only one item on this bill. Split it equally or by amount'**
  String get splitOneItem;

  /// How many guests share the bill, beside its stepper.
  ///
  /// In en, this message translates to:
  /// **'Guests'**
  String get splitGuests;

  /// A guest's part of a bill split equally, by its place.
  ///
  /// In en, this message translates to:
  /// **'Guest {n}'**
  String splitGuest(int n);

  /// A check of a bill split by item, by its place.
  ///
  /// In en, this message translates to:
  /// **'Check {n}'**
  String splitCheck(int n);

  /// The bill's tag while it is split equally, in place of Split bill.
  ///
  /// In en, this message translates to:
  /// **'Split, {n} guests'**
  String splitTagGuests(int n);

  /// The bill's tag while it is split by item.
  ///
  /// In en, this message translates to:
  /// **'Split, {n} checks'**
  String splitTagChecks(int n);

  /// The bill's tag while it is split by amount.
  ///
  /// In en, this message translates to:
  /// **'Split by amount'**
  String get splitTagAmount;

  /// The bill's tag while its checks are being set up.
  ///
  /// In en, this message translates to:
  /// **'Split by item'**
  String get splitTagItem;

  /// The commit of a split being set up, until it has an amount.
  ///
  /// In en, this message translates to:
  /// **'Continue to pay'**
  String get splitContinue;

  /// The commit of a bill split equally.
  ///
  /// In en, this message translates to:
  /// **'Continue to pay ({n} guests)'**
  String splitContinueGuests(int n);

  /// The commit of a payment typed by amount.
  ///
  /// In en, this message translates to:
  /// **'Continue to pay ({amount})'**
  String splitContinueAmount(String amount);

  /// By amount: what is left after the amount typed.
  ///
  /// In en, this message translates to:
  /// **'Remaining'**
  String get splitRemaining;

  /// By amount: the button that takes all that is left.
  ///
  /// In en, this message translates to:
  /// **'Pay remaining'**
  String get splitPayRemaining;

  /// By amount: the last chip of the strip, what is left after the payment being taken.
  ///
  /// In en, this message translates to:
  /// **'The rest'**
  String get splitTheRest;

  /// By amount: why Continue to pay is off at RM 0.00.
  ///
  /// In en, this message translates to:
  /// **'Enter an amount first'**
  String get splitEnterAmount;

  /// By amount: an amount that would go above what is left to pay.
  ///
  /// In en, this message translates to:
  /// **'{amount} is more than the {left} left'**
  String splitOverLeft(String amount, String left);

  /// Toast for a bill with less than 1 sen for each guest.
  ///
  /// In en, this message translates to:
  /// **'{amount} is too small to split between {n} guests'**
  String splitTooSmall(String amount, int n);

  /// The button beside the parts that opens the set-up again, until the first payment.
  ///
  /// In en, this message translates to:
  /// **'Change split'**
  String get splitChange;

  /// The cash display's label for a part of a split bill, cash rounded to 5 sen.
  ///
  /// In en, this message translates to:
  /// **'{part}, cash due (rounded)'**
  String splitCashDueRounded(String part);

  /// The cash display's label for a part of a split bill, cash not rounded.
  ///
  /// In en, this message translates to:
  /// **'{part}, cash due'**
  String splitCashDue(String part);

  /// The title of the card after a part of a split bill is paid.
  ///
  /// In en, this message translates to:
  /// **'{part} paid'**
  String splitPartPaidTitle(String part);

  /// The part's paid card: on to the next part.
  ///
  /// In en, this message translates to:
  /// **'Continue to {part}'**
  String splitContinueTo(String part);

  /// The part's paid card: its Print button once used.
  ///
  /// In en, this message translates to:
  /// **'Printed'**
  String get splitPrinted;

  /// The part's paid card: its Email button once used.
  ///
  /// In en, this message translates to:
  /// **'Emailed'**
  String get splitEmailed;

  /// The part's paid card: its QR e-receipt button once used.
  ///
  /// In en, this message translates to:
  /// **'QR shown'**
  String get splitQrShown;

  /// Screen reader: a paid part in the strip.
  ///
  /// In en, this message translates to:
  /// **'{part} paid, {amount}'**
  String splitPartPaid(String part, String amount);

  /// Screen reader: the part being paid, in the strip.
  ///
  /// In en, this message translates to:
  /// **'{part}, paying now, {amount}'**
  String splitPartNow(String part, String amount);

  /// Screen reader: a part still to pay, in the strip.
  ///
  /// In en, this message translates to:
  /// **'{part}, {amount}'**
  String splitPartDue(String part, String amount);

  /// Screen reader: the button of a check still to pay, which takes it next.
  ///
  /// In en, this message translates to:
  /// **'Pay {part} now, {amount}'**
  String splitPayPartNow(String part, String amount);

  /// Toast when a part is no longer as it was shown (another till paid it or changed the split); nothing was paid.
  ///
  /// In en, this message translates to:
  /// **'That part changed. Check the amount and try again.'**
  String get splitPartChanged;

  /// Toast when a change to the bill dropped its split.
  ///
  /// In en, this message translates to:
  /// **'The order changed, so the split was removed. Split again if needed.'**
  String get splitRemoved;

  /// The console of an order paid in full by two tills and still open.
  ///
  /// In en, this message translates to:
  /// **'Everything is paid'**
  String get splitSettled;

  /// Under splitSettled.
  ///
  /// In en, this message translates to:
  /// **'Complete the order to finish.'**
  String get splitSettledHint;

  /// The commit that completes an order already paid in full.
  ///
  /// In en, this message translates to:
  /// **'Complete order'**
  String get splitComplete;

  /// The band over the items no check has yet, splitting by item.
  ///
  /// In en, this message translates to:
  /// **'Not on a check'**
  String get splitNotOnCheck;

  /// How many items are on no check, or on one.
  ///
  /// In en, this message translates to:
  /// **'{n, plural, =1{1 item} other{{n} items}}'**
  String splitItems(int n);

  /// The bill panel once no item is left to put on a check.
  ///
  /// In en, this message translates to:
  /// **'Every item is on a check'**
  String get splitAllOnChecks;

  /// How many items are ticked, splitting by item.
  ///
  /// In en, this message translates to:
  /// **'{n} selected'**
  String splitSelected(int n);

  /// No item is ticked, splitting by item.
  ///
  /// In en, this message translates to:
  /// **'None selected'**
  String get splitNoneSelected;

  /// The button that shares the ticked items between checks; also its dialog's title.
  ///
  /// In en, this message translates to:
  /// **'Share between checks'**
  String get splitShare;

  /// How to split by item, over the checks.
  ///
  /// In en, this message translates to:
  /// **'Tick items on the bill, then move them to a check'**
  String get splitHint;

  /// Before the whole bill's amount, over the checks.
  ///
  /// In en, this message translates to:
  /// **'Bill'**
  String get splitBillAmount;

  /// The button that adds an empty check, up to 6.
  ///
  /// In en, this message translates to:
  /// **'Add check'**
  String get splitAddCheck;

  /// Screen reader label of the × on an empty third or later check.
  ///
  /// In en, this message translates to:
  /// **'Remove Check {n}'**
  String splitRemoveCheck(int n);

  /// Under a check's amount: what it holds and that the amount has the service charge and SST in it. items is splitItems.
  ///
  /// In en, this message translates to:
  /// **'{items}, with SC & SST'**
  String splitCheckMeta(String items);

  /// As splitCheckMeta, for a check that carries no service charge.
  ///
  /// In en, this message translates to:
  /// **'{items}, with SST'**
  String splitCheckMetaSst(String items);

  /// As splitCheckMeta, for a check that carries no SST.
  ///
  /// In en, this message translates to:
  /// **'{items}, with SC'**
  String splitCheckMetaCharge(String items);

  /// The button on a check that takes the ticked items.
  ///
  /// In en, this message translates to:
  /// **'Move {n} here'**
  String splitMoveHere(int n);

  /// Screen reader label of splitMoveHere, with the check it is on (splitCheck).
  ///
  /// In en, this message translates to:
  /// **'Move {n} here, {check}'**
  String splitMoveHereLabel(int n, String check);

  /// Screen reader label of the × beside an item on a check.
  ///
  /// In en, this message translates to:
  /// **'Take {item} off Check {n}'**
  String splitTakeOff(String item, int n);

  /// A check with nothing on it.
  ///
  /// In en, this message translates to:
  /// **'No items yet'**
  String get splitNoItems;

  /// In place of the price of an item at RM 0.00.
  ///
  /// In en, this message translates to:
  /// **'Free'**
  String get splitFree;

  /// Toast when Continue is tapped with items on no check.
  ///
  /// In en, this message translates to:
  /// **'Put every item on a check first ({n} left)'**
  String splitItemsLeft(int n);

  /// Toast when Continue is tapped with everything on one check.
  ///
  /// In en, this message translates to:
  /// **'Use 2 checks or more'**
  String get splitTwoChecks;

  /// Toast when Continue is tapped while a check comes to RM 0.00 (only free items on it), which no split allows.
  ///
  /// In en, this message translates to:
  /// **'Check {n} has nothing to pay. Add an item with a price to it.'**
  String splitNothingToPay(int n);

  /// Toast when Continue is tapped while a check has more lines than a split can record.
  ///
  /// In en, this message translates to:
  /// **'Check {n} has more than {max} different items. Move some to another check.'**
  String splitCheckFull(int n, int max);

  /// Toast when Continue is tapped while hundreds of one item are split, a few of them shared by different numbers of checks: finer than a split can record.
  ///
  /// In en, this message translates to:
  /// **'{item} is shared in too many different ways. Share fewer of it.'**
  String splitTooFine(String item);

  /// The commit of a split by item, once it is ready.
  ///
  /// In en, this message translates to:
  /// **'Continue to pay ({n} checks)'**
  String splitContinueChecks(int n);

  /// Toast after the bill was split by item.
  ///
  /// In en, this message translates to:
  /// **'Split into {n} checks'**
  String splitDone(int n);

  /// Under the share dialog's title: the ticked items and their price. items is splitItems.
  ///
  /// In en, this message translates to:
  /// **'{items}, {amount}'**
  String splitShareSubtitle(String items, String amount);

  /// Before what each check pays of the shared items, before service charge and SST.
  ///
  /// In en, this message translates to:
  /// **'Each check pays'**
  String get splitEachPays;

  /// In the share dialog while fewer than 2 checks are picked.
  ///
  /// In en, this message translates to:
  /// **'Pick 2 or more checks'**
  String get splitPickChecks;

  /// The share dialog's commit.
  ///
  /// In en, this message translates to:
  /// **'Share'**
  String get splitShareDone;

  /// Title of the question before leaving a split by item whose checks hold items.
  ///
  /// In en, this message translates to:
  /// **'Discard these checks?'**
  String get splitDiscardTitle;

  /// Under splitDiscardTitle.
  ///
  /// In en, this message translates to:
  /// **'The bill goes back to one payment.'**
  String get splitDiscardBody;

  /// Answers splitDiscardTitle: the checks stay.
  ///
  /// In en, this message translates to:
  /// **'Keep editing'**
  String get splitKeepEditing;

  /// Answers splitDiscardTitle: the split is dropped.
  ///
  /// In en, this message translates to:
  /// **'Discard'**
  String get splitDiscard;

  /// The total of the check being paid, on its bill.
  ///
  /// In en, this message translates to:
  /// **'Check {n} total'**
  String splitCheckTotal(int n);

  /// The check's share of the order's discounts, on its bill.
  ///
  /// In en, this message translates to:
  /// **'Discounts share'**
  String get splitDiscountsShare;

  /// The Paid card's line of an order split by item; subtitle is paidSubtitle or paidSubtitleTable.
  ///
  /// In en, this message translates to:
  /// **'{subtitle}, {n} checks'**
  String paidSubtitleChecks(String subtitle, int n);

  /// A paid part's details: how it was paid.
  ///
  /// In en, this message translates to:
  /// **'Method'**
  String get splitMethod;

  /// A paid part's details: what was collected.
  ///
  /// In en, this message translates to:
  /// **'Paid'**
  String get splitPaid;

  /// A paid part's details: the 5-sen rounding of cash.
  ///
  /// In en, this message translates to:
  /// **'Rounding'**
  String get splitRounding;

  /// A paid part's details: the change given back.
  ///
  /// In en, this message translates to:
  /// **'Change'**
  String get splitChangeGiven;

  /// The button that pays a paid part back.
  ///
  /// In en, this message translates to:
  /// **'Refund payment'**
  String get splitRefund;

  /// The manager's approval of a part's refund.
  ///
  /// In en, this message translates to:
  /// **'Approve refund'**
  String get splitRefundApprove;

  /// What the manager approves: the payment's number, how it was paid and how much. method is paidMethod….
  ///
  /// In en, this message translates to:
  /// **'Refund payment {n}, {method} {amount}'**
  String splitRefundWhat(int n, String method, String amount);

  /// Toast after a part was paid back.
  ///
  /// In en, this message translates to:
  /// **'Payment refunded, {amount} left to pay'**
  String splitRefundDone(String amount);

  /// Toast when a part's refund is refused: another till paid it back first.
  ///
  /// In en, this message translates to:
  /// **'That payment was already refunded.'**
  String get splitRefundGone;

  /// The button that takes all that is left of an equal split as one payment.
  ///
  /// In en, this message translates to:
  /// **'Pay rest as one'**
  String get splitPayRest;

  /// The button that goes back from splitPayRest to one guest at a time.
  ///
  /// In en, this message translates to:
  /// **'Back to guests'**
  String get splitBackToGuests;

  /// The Paid card's button that prints a receipt copy for each payment.
  ///
  /// In en, this message translates to:
  /// **'Copy per payer'**
  String get paidCopyPerPayer;

  /// Toast after paidCopyPerPayer; n is how many.
  ///
  /// In en, this message translates to:
  /// **'Printed a receipt copy for each payer ({n})'**
  String paidCopiesPrinted(int n);

  /// Find member's title and main button.
  ///
  /// In en, this message translates to:
  /// **'Find member'**
  String get memberFind;

  /// Under Find member's title.
  ///
  /// In en, this message translates to:
  /// **'Enter the customer\'s mobile number'**
  String get memberFindSubtitle;

  /// Over the number box in Find member.
  ///
  /// In en, this message translates to:
  /// **'Mobile number'**
  String get memberMobile;

  /// Find member's main button while it searches.
  ///
  /// In en, this message translates to:
  /// **'Finding…'**
  String get memberFinding;

  /// The button that puts the member found on the order.
  ///
  /// In en, this message translates to:
  /// **'Link member'**
  String get memberLink;

  /// The button that signs a number up and puts the new member on the order.
  ///
  /// In en, this message translates to:
  /// **'Create and link member'**
  String get memberCreate;

  /// Takes the member off the order.
  ///
  /// In en, this message translates to:
  /// **'Remove member'**
  String get memberRemove;

  /// The discounts sheet's button to change or remove the order's member.
  ///
  /// In en, this message translates to:
  /// **'Switch'**
  String get memberSwitch;

  /// Searches the same number again, when members could not be looked up.
  ///
  /// In en, this message translates to:
  /// **'Try again'**
  String get memberTryAgain;

  /// Saves the number on the order with no connection: the button and the step's title.
  ///
  /// In en, this message translates to:
  /// **'Save number'**
  String get memberSaveNumber;

  /// Find member with too few digits.
  ///
  /// In en, this message translates to:
  /// **'Enter the full mobile number'**
  String get memberTooShort;

  /// Find member with a number that is no Malaysian mobile.
  ///
  /// In en, this message translates to:
  /// **'That isn\'t a Malaysian mobile number'**
  String get memberNotMobile;

  /// The number is no member's.
  ///
  /// In en, this message translates to:
  /// **'No member found'**
  String get memberNotFound;

  /// Under memberNotFound.
  ///
  /// In en, this message translates to:
  /// **'Create one to earn points'**
  String get memberNotFoundHint;

  /// No connection to the members' system.
  ///
  /// In en, this message translates to:
  /// **'Can\'t look up members now'**
  String get memberUnavailable;

  /// Under memberUnavailable.
  ///
  /// In en, this message translates to:
  /// **'Save the number to link it later'**
  String get memberUnavailableHint;

  /// The till searched too often.
  ///
  /// In en, this message translates to:
  /// **'Too many searches. Wait a moment.'**
  String get memberTooMany;

  /// Beside the order's member, as Find member opens.
  ///
  /// In en, this message translates to:
  /// **'Linked to this order'**
  String get memberOnOrder;

  /// From the sign-up step back to the number.
  ///
  /// In en, this message translates to:
  /// **'Back'**
  String get memberBack;

  /// The sign-up step's title.
  ///
  /// In en, this message translates to:
  /// **'New member'**
  String get memberNew;

  /// Under memberNew.
  ///
  /// In en, this message translates to:
  /// **'Name and email are optional'**
  String get memberNewSubtitle;

  /// Under the step that saves a number.
  ///
  /// In en, this message translates to:
  /// **'The member is added once the order is paid'**
  String get memberSaveSubtitle;

  /// The step's button that saves the number on the order.
  ///
  /// In en, this message translates to:
  /// **'Save to order'**
  String get memberSaveToOrder;

  /// The sign-up's name field.
  ///
  /// In en, this message translates to:
  /// **'First name'**
  String get memberFirstName;

  /// The sign-up's email field, and the email consent.
  ///
  /// In en, this message translates to:
  /// **'Email'**
  String get memberEmail;

  /// Under the sign-up's email field when it is no address.
  ///
  /// In en, this message translates to:
  /// **'Enter a full email address'**
  String get memberEmailRefused;

  /// Consent to messages by SMS.
  ///
  /// In en, this message translates to:
  /// **'SMS'**
  String get memberSms;

  /// Consent to messages by WhatsApp.
  ///
  /// In en, this message translates to:
  /// **'WhatsApp'**
  String get memberWhatsapp;

  /// The privacy notice under the number, over the consents. Its wording is product's and legal's to settle.
  ///
  /// In en, this message translates to:
  /// **'We use this number for offers and news. The customer can opt out at any time.'**
  String get memberNotice;

  /// In place of the name of a member who gave none.
  ///
  /// In en, this message translates to:
  /// **'Member'**
  String get memberUnnamed;

  /// The order's member when this tablet does not know the name.
  ///
  /// In en, this message translates to:
  /// **'Member linked'**
  String get memberLinked;

  /// The order has a customer's number, not a member yet.
  ///
  /// In en, this message translates to:
  /// **'Number saved'**
  String get memberNumberSaved;

  /// Beside memberNumberSaved.
  ///
  /// In en, this message translates to:
  /// **'Added once paid'**
  String get memberAddedOncePaid;

  /// The member row's action when the order has a member or number.
  ///
  /// In en, this message translates to:
  /// **'Change'**
  String get memberChange;

  /// A member's points with what the Tenant calls them.
  ///
  /// In en, this message translates to:
  /// **'{points} {name}'**
  String memberPoints(String points, String name);

  /// A member's name with their tier.
  ///
  /// In en, this message translates to:
  /// **'{name} ({tier})'**
  String memberNameTier(String name, String tier);

  /// Under Checkout's title: the order type or guests, then the member.
  ///
  /// In en, this message translates to:
  /// **'{order}, {member}'**
  String memberCheckout(String order, String member);

  /// The member found: their number, then their points.
  ///
  /// In en, this message translates to:
  /// **'{number}, {points}'**
  String memberNumberPoints(String number, String points);

  /// Toast once a member with no tier is on the order.
  ///
  /// In en, this message translates to:
  /// **'{name} added'**
  String memberAdded(String name);

  /// Toast once a member is on the order.
  ///
  /// In en, this message translates to:
  /// **'{name} added ({tier})'**
  String memberAddedTier(String name, String tier);

  /// Toast after a sign-up whose number was a member's already.
  ///
  /// In en, this message translates to:
  /// **'Already a member, now linked'**
  String get memberAlready;

  /// Toast after a number is saved.
  ///
  /// In en, this message translates to:
  /// **'Number saved on the order'**
  String get memberNumberSavedToast;

  /// Toast after the member or number is taken off; with Undo for a member.
  ///
  /// In en, this message translates to:
  /// **'Member removed'**
  String get memberRemoved;

  /// Toast when the Tenant has no members' system.
  ///
  /// In en, this message translates to:
  /// **'Members aren\'t available here'**
  String get memberNotOffered;

  /// Title of the dialog that marks items sold out (86), and the screen reader label of the pencil beside Search that opens it.
  ///
  /// In en, this message translates to:
  /// **'Item availability'**
  String get availabilityTitle;

  /// Under the title; outlet is its name.
  ///
  /// In en, this message translates to:
  /// **'{outlet}, changes update right away'**
  String availabilitySubtitle(String outlet);

  /// The table's column and the category list's screen reader label.
  ///
  /// In en, this message translates to:
  /// **'Category'**
  String get availabilityCategory;

  /// The dialog's search field.
  ///
  /// In en, this message translates to:
  /// **'Search items'**
  String get availabilitySearch;

  /// The dialog's footer.
  ///
  /// In en, this message translates to:
  /// **'Manage GrabFood and Foodpanda stock in Back Office.'**
  String get availabilityBackOffice;

  /// The dialog's footer while offline.
  ///
  /// In en, this message translates to:
  /// **'Changing availability needs a connection.'**
  String get availabilityNeedsConnection;

  /// Button that fetches the menu again.
  ///
  /// In en, this message translates to:
  /// **'Refresh menu'**
  String get availabilityRefresh;

  /// Closes the dialog; every change is saved already.
  ///
  /// In en, this message translates to:
  /// **'Done'**
  String get availabilityDone;

  /// The table's first column.
  ///
  /// In en, this message translates to:
  /// **'Item'**
  String get availabilityItem;

  /// A sales channel: the till.
  ///
  /// In en, this message translates to:
  /// **'POS'**
  String get availabilityChannelPos;

  /// A sales channel: the ordering kiosk.
  ///
  /// In en, this message translates to:
  /// **'Kiosk'**
  String get availabilityChannelKiosk;

  /// A sales channel: the mini program.
  ///
  /// In en, this message translates to:
  /// **'Mini Program'**
  String get availabilityChannelMiniProgram;

  /// A sales channel: the customer's app.
  ///
  /// In en, this message translates to:
  /// **'Mobile App'**
  String get availabilityChannelMobileApp;

  /// Every sales channel, in the toasts.
  ///
  /// In en, this message translates to:
  /// **'POS, Kiosk, Mini Program and Mobile App'**
  String get availabilityAllChannels;

  /// Screen reader label of an item's switch for a channel.
  ///
  /// In en, this message translates to:
  /// **'{item} on {channel}'**
  String availabilitySwitch(String item, String channel);

  /// Button: the item goes off on every channel.
  ///
  /// In en, this message translates to:
  /// **'Mark sold out'**
  String get availabilityMarkSoldOut;

  /// Button: the item goes on sale on every channel.
  ///
  /// In en, this message translates to:
  /// **'Mark available'**
  String get availabilityMarkAvailable;

  /// Toast after Mark sold out; channels is availabilityAllChannels, or one channel.
  ///
  /// In en, this message translates to:
  /// **'{item} sold out on {channels}'**
  String availabilitySoldOutOn(String item, String channels);

  /// Toast after Mark available; channels as in availabilitySoldOutOn.
  ///
  /// In en, this message translates to:
  /// **'{item} available on {channels}'**
  String availabilityAvailableOn(String item, String channels);

  /// Toast after Refresh menu found changes; count is the menu's items.
  ///
  /// In en, this message translates to:
  /// **'Menu updated ({count, plural, =1{1 item} other{{count} items}}, {changes, plural, =1{1 change} other{{changes} changes}})'**
  String availabilityMenuUpdated(int count, int changes);

  /// Toast when the server didn't take a change.
  ///
  /// In en, this message translates to:
  /// **'That change wasn\'t made. Try again.'**
  String get availabilityFailed;

  /// Toast when a change had no answer: it may have arrived.
  ///
  /// In en, this message translates to:
  /// **'No connection. Check the item once you\'re back online.'**
  String get availabilityOffline;

  /// The empty table under the Sold out filter.
  ///
  /// In en, this message translates to:
  /// **'Nothing is sold out'**
  String get availabilityNoneSoldOut;

  /// Under availabilityNoneSoldOut.
  ///
  /// In en, this message translates to:
  /// **'Items marked sold out on any channel show here.'**
  String get availabilityNoneSoldOutBody;

  /// The empty table of an empty category.
  ///
  /// In en, this message translates to:
  /// **'No items in this category'**
  String get availabilityNoItems;

  /// Under availabilityNoItems.
  ///
  /// In en, this message translates to:
  /// **'Pick All categories to see every item.'**
  String get availabilityNoItemsBody;

  /// Button of the empty table: back to every category.
  ///
  /// In en, this message translates to:
  /// **'Show all'**
  String get availabilityShowAll;

  /// Toast after training mode starts.
  ///
  /// In en, this message translates to:
  /// **'Training mode on'**
  String get trainingOnToast;

  /// Toast after training mode ends.
  ///
  /// In en, this message translates to:
  /// **'Training mode off'**
  String get trainingOffToast;

  /// Toast after the practice orders are deleted.
  ///
  /// In en, this message translates to:
  /// **'Practice orders cleared'**
  String get trainingClearedToast;

  /// Title of the step on the lock screen that asks who ends training.
  ///
  /// In en, this message translates to:
  /// **'End training'**
  String get trainingEndTitle;

  /// The lock screen's End training step: who ends it.
  ///
  /// In en, this message translates to:
  /// **'Who is ending training on {counter}?'**
  String trainingEndWho(String counter);

  /// The lock screen's End training step: the button that checks the PIN and ends training.
  ///
  /// In en, this message translates to:
  /// **'End training'**
  String get trainingEndButton;

  /// Dialog when training mode ended without this tablet's End training.
  ///
  /// In en, this message translates to:
  /// **'Training mode has ended'**
  String get trainingEndedTitle;

  /// Under trainingEndedTitle.
  ///
  /// In en, this message translates to:
  /// **'Orders from now on are real sales.'**
  String get trainingEndedBody;

  /// Dialog when the server refused this tablet's End training.
  ///
  /// In en, this message translates to:
  /// **'Training mode is still on'**
  String get trainingResumedTitle;

  /// Under trainingResumedTitle.
  ///
  /// In en, this message translates to:
  /// **'It couldn\'t be ended. Ask someone else to end training before you sell.'**
  String get trainingResumedBody;

  /// The button that closes the training mode dialogs.
  ///
  /// In en, this message translates to:
  /// **'OK'**
  String get trainingOk;

  /// Tag on the Paid card of a practice order.
  ///
  /// In en, this message translates to:
  /// **'Training mode (nothing charged)'**
  String get trainingPaidTag;

  /// Under the Paid card's disabled receipt buttons of a practice order.
  ///
  /// In en, this message translates to:
  /// **'Receipts by email or QR and tax invoices are off in training'**
  String get trainingPaidOff;

  /// Counter & modes: the row that clears the practice orders.
  ///
  /// In en, this message translates to:
  /// **'Practice orders'**
  String get trainingPractice;

  /// Counter & modes: the line under Practice orders.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{1 on this counter, kept 30 days} other{{count} on this counter, kept 30 days}}'**
  String trainingPracticeCount(int count);

  /// Counter & modes: the button that deletes the practice orders.
  ///
  /// In en, this message translates to:
  /// **'Clear'**
  String get trainingClear;

  /// Manager approval, what is approved: deleting the practice orders.
  ///
  /// In en, this message translates to:
  /// **'{count, plural, =1{Clear 1 practice order on {counter}.} other{Clear {count} practice orders on {counter}.}}'**
  String trainingClearWhat(int count, String counter);

  /// Manager approval's commit button, deleting the practice orders.
  ///
  /// In en, this message translates to:
  /// **'Approve clearing'**
  String get trainingApproveClear;

  /// Under a practice order's refund ledger.
  ///
  /// In en, this message translates to:
  /// **'Practice refund. No money goes back.'**
  String get trainingRefundNote;

  /// Order history's period filter in training: every practice order kept.
  ///
  /// In en, this message translates to:
  /// **'Last 30 days'**
  String get trainingLast30Days;

  /// Order history's status tag of a practice order left unpaid when training ended.
  ///
  /// In en, this message translates to:
  /// **'Not finished'**
  String get trainingNotFinished;

  /// Order history in training with no filter on and no practice order.
  ///
  /// In en, this message translates to:
  /// **'No practice orders yet'**
  String get trainingHistoryNone;

  /// Under trainingHistoryNone.
  ///
  /// In en, this message translates to:
  /// **'Practice orders show here as they are paid.'**
  String get trainingHistoryHint;

  /// Under Order history's no-match line, in training.
  ///
  /// In en, this message translates to:
  /// **'Clear the filters to see every practice order.'**
  String get trainingClearHint;

  /// Toast when a change is refused because training mode has just ended.
  ///
  /// In en, this message translates to:
  /// **'Training has just ended. Try again.'**
  String get trainingJustEnded;

  /// Toast when training mode is started with no business day of today open.
  ///
  /// In en, this message translates to:
  /// **'Open today\'s business day first.'**
  String get trainingOpenDayFirst;

  /// The tax invoice form's title.
  ///
  /// In en, this message translates to:
  /// **'Full tax invoice'**
  String get taxInvoiceTitle;

  /// The form's line: the order and its bill total.
  ///
  /// In en, this message translates to:
  /// **'Order {number} ({amount})'**
  String taxInvoiceOrder(String number, String amount);

  /// The form's line for a split bill: the invoice is for the whole order.
  ///
  /// In en, this message translates to:
  /// **'Order {number} ({amount}), the whole bill'**
  String taxInvoiceOrderWhole(String number, String amount);

  /// The form's buyer name label.
  ///
  /// In en, this message translates to:
  /// **'Company or name'**
  String get taxInvoiceName;

  /// Placeholder of the buyer name.
  ///
  /// In en, this message translates to:
  /// **'e.g. Your Company Sdn Bhd'**
  String get taxInvoiceNameHint;

  /// Under an empty buyer name.
  ///
  /// In en, this message translates to:
  /// **'Enter the name'**
  String get taxInvoiceNameMissing;

  /// Label of the buyer's registration type (Business, MyKad, Passport, MyTentera).
  ///
  /// In en, this message translates to:
  /// **'Registration type'**
  String get taxInvoiceIdType;

  /// Registration type: a business registration number (BRN).
  ///
  /// In en, this message translates to:
  /// **'Business'**
  String get taxInvoiceTypeBusiness;

  /// Registration type: a Malaysian identity card. MyKad stays as it is.
  ///
  /// In en, this message translates to:
  /// **'MyKad'**
  String get taxInvoiceTypeMyKad;

  /// Registration type: a passport.
  ///
  /// In en, this message translates to:
  /// **'Passport'**
  String get taxInvoiceTypePassport;

  /// Registration type: an armed forces card. MyTentera stays as it is.
  ///
  /// In en, this message translates to:
  /// **'MyTentera'**
  String get taxInvoiceTypeMyTentera;

  /// Label of the number field for a business.
  ///
  /// In en, this message translates to:
  /// **'Registration number'**
  String get taxInvoiceNumberBusiness;

  /// Label of the number field for a MyKad.
  ///
  /// In en, this message translates to:
  /// **'MyKad number'**
  String get taxInvoiceNumberMyKad;

  /// Label of the number field for a passport.
  ///
  /// In en, this message translates to:
  /// **'Passport number'**
  String get taxInvoiceNumberPassport;

  /// Label of the number field for a MyTentera card.
  ///
  /// In en, this message translates to:
  /// **'MyTentera number'**
  String get taxInvoiceNumberMyTentera;

  /// Placeholder of a business registration number.
  ///
  /// In en, this message translates to:
  /// **'e.g. 201901023456'**
  String get taxInvoiceNumberBusinessHint;

  /// Placeholder of a MyKad number.
  ///
  /// In en, this message translates to:
  /// **'e.g. 900101145678'**
  String get taxInvoiceNumberMyKadHint;

  /// Placeholder of a passport number.
  ///
  /// In en, this message translates to:
  /// **'e.g. A12345678'**
  String get taxInvoiceNumberPassportHint;

  /// Placeholder of a MyTentera number.
  ///
  /// In en, this message translates to:
  /// **'e.g. 1234567'**
  String get taxInvoiceNumberMyTenteraHint;

  /// Under an empty registration number.
  ///
  /// In en, this message translates to:
  /// **'Enter the number'**
  String get taxInvoiceNumberMissing;

  /// Under a MyKad number that isn't 12 digits.
  ///
  /// In en, this message translates to:
  /// **'A MyKad number has 12 digits'**
  String get taxInvoiceMyKadDigits;

  /// Label of the buyer's tax identification number. TIN stays as it is.
  ///
  /// In en, this message translates to:
  /// **'Tax ID (TIN)'**
  String get taxInvoiceTin;

  /// Placeholder of the TIN.
  ///
  /// In en, this message translates to:
  /// **'e.g. C20880012345'**
  String get taxInvoiceTinHint;

  /// Under a TIN that isn't LHDN's shape.
  ///
  /// In en, this message translates to:
  /// **'One or two letters, then 8 to 12 digits'**
  String get taxInvoiceTinWrong;

  /// Label of the buyer's SST registration number. SST stays as it is.
  ///
  /// In en, this message translates to:
  /// **'SST number (optional)'**
  String get taxInvoiceSst;

  /// Placeholder of the SST number.
  ///
  /// In en, this message translates to:
  /// **'e.g. W10-1808-32000001'**
  String get taxInvoiceSstHint;

  /// Under a field over its limit.
  ///
  /// In en, this message translates to:
  /// **'Too long'**
  String get taxInvoiceTooLong;

  /// Label of the buyer's phone.
  ///
  /// In en, this message translates to:
  /// **'Phone'**
  String get taxInvoicePhone;

  /// Placeholder of the phone.
  ///
  /// In en, this message translates to:
  /// **'e.g. 03-2282 3456'**
  String get taxInvoicePhoneHint;

  /// Under a phone that can't be read.
  ///
  /// In en, this message translates to:
  /// **'Enter a full phone number'**
  String get taxInvoicePhoneWrong;

  /// Label of the buyer's email.
  ///
  /// In en, this message translates to:
  /// **'Email (optional)'**
  String get taxInvoiceEmail;

  /// Placeholder of the email.
  ///
  /// In en, this message translates to:
  /// **'e.g. you@yourcompany.com'**
  String get taxInvoiceEmailHint;

  /// Under an email that can't be read.
  ///
  /// In en, this message translates to:
  /// **'Enter a full email address'**
  String get taxInvoiceEmailWrong;

  /// Label of the buyer's address, first line.
  ///
  /// In en, this message translates to:
  /// **'Address'**
  String get taxInvoiceAddress;

  /// Placeholder of the address.
  ///
  /// In en, this message translates to:
  /// **'e.g. 12 Jalan Ampang'**
  String get taxInvoiceAddressHint;

  /// Under an empty address.
  ///
  /// In en, this message translates to:
  /// **'Enter the address'**
  String get taxInvoiceAddressMissing;

  /// Label of the address's second line.
  ///
  /// In en, this message translates to:
  /// **'Address line 2 (optional)'**
  String get taxInvoiceAddress2;

  /// Placeholder of the address's second line.
  ///
  /// In en, this message translates to:
  /// **'e.g. Level 3, Menara ABC'**
  String get taxInvoiceAddress2Hint;

  /// Label of the postcode.
  ///
  /// In en, this message translates to:
  /// **'Postcode'**
  String get taxInvoicePostcode;

  /// Placeholder of the postcode.
  ///
  /// In en, this message translates to:
  /// **'e.g. 50450'**
  String get taxInvoicePostcodeHint;

  /// Under a postcode that isn't 5 digits.
  ///
  /// In en, this message translates to:
  /// **'Enter the 5-digit postcode'**
  String get taxInvoicePostcodeWrong;

  /// Label of the city.
  ///
  /// In en, this message translates to:
  /// **'City'**
  String get taxInvoiceCity;

  /// Placeholder of the city.
  ///
  /// In en, this message translates to:
  /// **'e.g. Kuala Lumpur'**
  String get taxInvoiceCityHint;

  /// Under an empty city.
  ///
  /// In en, this message translates to:
  /// **'Enter the city'**
  String get taxInvoiceCityMissing;

  /// Label of the state.
  ///
  /// In en, this message translates to:
  /// **'State'**
  String get taxInvoiceState;

  /// The state field before one is chosen, and under it when none is.
  ///
  /// In en, this message translates to:
  /// **'Choose the state'**
  String get taxInvoiceStateChoose;

  /// Line on the form while the email is empty.
  ///
  /// In en, this message translates to:
  /// **'Without an email, the customer gets it only by scanning the code.'**
  String get taxInvoiceNoEmail;

  /// The form's footer line. MyInvois stays as it is.
  ///
  /// In en, this message translates to:
  /// **'Sent to MyInvois once a manager approves'**
  String get taxInvoiceFootLine;

  /// The form's main button.
  ///
  /// In en, this message translates to:
  /// **'Issue tax invoice'**
  String get taxInvoiceIssue;

  /// The manager approval's line for a tax invoice.
  ///
  /// In en, this message translates to:
  /// **'Full tax invoice for Order {number}'**
  String taxInvoiceApprovalWhat(String number);

  /// The manager approval's button for a tax invoice.
  ///
  /// In en, this message translates to:
  /// **'Approve tax invoice'**
  String get taxInvoiceApprove;

  /// Toast after a request; also the screen reader's label of the button once asked for.
  ///
  /// In en, this message translates to:
  /// **'Tax invoice requested'**
  String get taxInvoiceRequested;

  /// Toast after a request on an order not paid yet.
  ///
  /// In en, this message translates to:
  /// **'Tax invoice requested. It is issued once the order is paid.'**
  String get taxInvoiceRequestedUnpaid;

  /// Toast after a request made offline.
  ///
  /// In en, this message translates to:
  /// **'Tax invoice requested. Its number comes when this tablet is back online.'**
  String get taxInvoiceRequestedOffline;

  /// Toast when the number of a request made here comes.
  ///
  /// In en, this message translates to:
  /// **'Tax invoice {invoice} issued'**
  String taxInvoiceIssuedToast(String invoice);

  /// Toast when a request made here is declined.
  ///
  /// In en, this message translates to:
  /// **'Order {number}: tax invoice not issued'**
  String taxInvoiceNotIssuedToast(String number);

  /// Toast when LHDN finds a tax invoice asked for here invalid. LHDN stays as it is.
  ///
  /// In en, this message translates to:
  /// **'Order {number}: LHDN refused the tax invoice'**
  String taxInvoiceInvalidToast(String number);

  /// Toast when the server refuses a request made here.
  ///
  /// In en, this message translates to:
  /// **'Order {number}: tax invoice not sent'**
  String taxInvoiceNotSentToast(String number);

  /// The status sheet's title.
  ///
  /// In en, this message translates to:
  /// **'Tax invoice'**
  String get taxInvoiceSheetTitle;

  /// Status sheet: asked for, no answer or no number yet.
  ///
  /// In en, this message translates to:
  /// **'Requested'**
  String get taxInvoiceStageRequested;

  /// Status sheet, under Requested, while offline.
  ///
  /// In en, this message translates to:
  /// **'Waiting for the connection'**
  String get taxInvoiceWaitingConnection;

  /// Status sheet, under Requested, online.
  ///
  /// In en, this message translates to:
  /// **'Waiting for its number'**
  String get taxInvoiceWaitingNumber;

  /// Status sheet: requested on an order not paid.
  ///
  /// In en, this message translates to:
  /// **'Issued once the order is paid'**
  String get taxInvoiceUnpaid;

  /// Status sheet: numbered, LHDN not done.
  ///
  /// In en, this message translates to:
  /// **'Issued'**
  String get taxInvoiceIssued;

  /// Status sheet: issued, waiting for LHDN; also in the place of LHDN's QR.
  ///
  /// In en, this message translates to:
  /// **'LHDN is checking it'**
  String get taxInvoiceChecking;

  /// Status sheet: issued but not reaching LHDN. Back Office stays as it is.
  ///
  /// In en, this message translates to:
  /// **'Not with LHDN yet. Ask a manager to check it in the Back Office.'**
  String get taxInvoiceStuck;

  /// Status sheet: LHDN validated it.
  ///
  /// In en, this message translates to:
  /// **'Valid'**
  String get taxInvoiceValid;

  /// Status sheet: LHDN found it invalid.
  ///
  /// In en, this message translates to:
  /// **'LHDN refused it'**
  String get taxInvoiceInvalid;

  /// Status sheet: the error codes of an invalid invoice.
  ///
  /// In en, this message translates to:
  /// **'LHDN\'s codes: {codes}'**
  String taxInvoiceErrorCodes(String codes);

  /// Status sheet, under an invalid invoice.
  ///
  /// In en, this message translates to:
  /// **'A manager corrects it in the Back Office'**
  String get taxInvoiceCorrect;

  /// Status sheet: declined or withdrawn.
  ///
  /// In en, this message translates to:
  /// **'Not issued'**
  String get taxInvoiceNotIssued;

  /// Status sheet: the invoice was cancelled at LHDN.
  ///
  /// In en, this message translates to:
  /// **'Cancelled'**
  String get taxInvoiceCancelled;

  /// Status sheet: a credit note stands against the invoice.
  ///
  /// In en, this message translates to:
  /// **'Credited'**
  String get taxInvoiceCredited;

  /// Status sheet: the server refused the request.
  ///
  /// In en, this message translates to:
  /// **'Not sent'**
  String get taxInvoiceNotSent;

  /// Status sheet: opens the form again after a refused request.
  ///
  /// In en, this message translates to:
  /// **'Ask again'**
  String get taxInvoiceAskAgain;

  /// Caption of the customer's QR.
  ///
  /// In en, this message translates to:
  /// **'Customer scans to open their invoice'**
  String get taxInvoiceCustomerScans;

  /// Caption of LHDN's validation QR.
  ///
  /// In en, this message translates to:
  /// **'Scan to check it with LHDN'**
  String get taxInvoiceLhdnScan;

  /// Status sheet's list: a refund note.
  ///
  /// In en, this message translates to:
  /// **'Refund note'**
  String get taxInvoiceRefundNote;

  /// Status sheet's list: a credit note.
  ///
  /// In en, this message translates to:
  /// **'Credit note'**
  String get taxInvoiceCreditNote;

  /// Why not issued: declined, already_consolidated.
  ///
  /// In en, this message translates to:
  /// **'This sale is already in the month\'s e-invoice.'**
  String get taxInvoiceReasonConsolidated;

  /// Why not issued: declined, general_public_invoice_issued.
  ///
  /// In en, this message translates to:
  /// **'This sale already has a general e-invoice.'**
  String get taxInvoiceReasonGeneralPublic;

  /// Why not issued: declined invoice_exists, or refused tax_invoice_exists.
  ///
  /// In en, this message translates to:
  /// **'This order already has a tax invoice.'**
  String get taxInvoiceReasonExists;

  /// Why not issued: withdrawn.
  ///
  /// In en, this message translates to:
  /// **'The order was cancelled.'**
  String get taxInvoiceReasonCancelled;

  /// Why not sent: tax_invoices_not_offered.
  ///
  /// In en, this message translates to:
  /// **'This outlet doesn\'t issue tax invoices.'**
  String get taxInvoiceReasonNotOffered;

  /// Why not sent: order_closed.
  ///
  /// In en, this message translates to:
  /// **'Nothing is left to invoice.'**
  String get taxInvoiceReasonNothingLeft;

  /// Why not issued or not sent, for a reason this app doesn't know.
  ///
  /// In en, this message translates to:
  /// **'The server didn\'t take it. Ask a manager to check it in the Back Office.'**
  String get taxInvoiceReasonGeneral;

  /// The Paid card's line for a bill above RM 10,000.
  ///
  /// In en, this message translates to:
  /// **'Above RM 10,000: offer a full tax invoice'**
  String get taxInvoiceOfferAbove;

  /// Toast when a merge is refused because the source table's order has a tax invoice requested.
  ///
  /// In en, this message translates to:
  /// **'{from} has a tax invoice requested, so it can\'t be merged into {to}.'**
  String taxInvoiceMergeRefused(String from, String to);
}

class _AppLocalizationsDelegate
    extends LocalizationsDelegate<AppLocalizations> {
  const _AppLocalizationsDelegate();

  @override
  Future<AppLocalizations> load(Locale locale) {
    return SynchronousFuture<AppLocalizations>(lookupAppLocalizations(locale));
  }

  @override
  bool isSupported(Locale locale) =>
      <String>['en', 'ms', 'zh'].contains(locale.languageCode);

  @override
  bool shouldReload(_AppLocalizationsDelegate old) => false;
}

AppLocalizations lookupAppLocalizations(Locale locale) {
  // Lookup logic when only language code is specified.
  switch (locale.languageCode) {
    case 'en':
      return AppLocalizationsEn();
    case 'ms':
      return AppLocalizationsMs();
    case 'zh':
      return AppLocalizationsZh();
  }

  throw FlutterError(
    'AppLocalizations.delegate failed to load unsupported locale "$locale". This is likely '
    'an issue with the localizations generation tool. Please file an issue '
    'on GitHub with a reproducible sample app and the gen-l10n configuration '
    'that was used.',
  );
}
