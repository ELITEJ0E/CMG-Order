// ignore: unused_import
import 'package:intl/intl.dart' as intl;

import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for English (`en`).
class AppLocalizationsEn extends AppLocalizations {
  AppLocalizationsEn([String locale = 'en']) : super(locale);

  @override
  String get appTitle => 'Genie POS';

  @override
  String get navTables => 'Tables';

  @override
  String get navTakeaway => 'Takeaway';

  @override
  String get navOrders => 'Orders';

  @override
  String get navCashSetup => 'Cash & Setup';

  @override
  String get navCashSetupShort => 'Setup';

  @override
  String get navLock => 'Lock';

  @override
  String get navPages => 'Pages';

  @override
  String navOrdersBadge(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count new orders',
      one: '1 new order',
    );
    return '$_temp0';
  }

  @override
  String get statusOnline => 'Online';

  @override
  String get statusOffline => 'Offline';

  @override
  String statusOfflinePending(int count) {
    return 'Offline ($count)';
  }

  @override
  String get statusConnecting => 'Connecting';

  @override
  String get bannerTraining =>
      'Training mode: practice orders won\'t count as sales or open the cash drawer';

  @override
  String bannerOffline(int pending, String time) {
    String _temp0 = intl.Intl.pluralLogic(
      pending,
      locale: localeName,
      other:
          'Offline since $time. Cash and kitchen printing still work, and $pending orders are waiting to sync.',
      one:
          'Offline since $time. Cash and kitchen printing still work, and 1 order is waiting to sync.',
      zero: 'Offline since $time. Cash and kitchen printing still work.',
    );
    return '$_temp0';
  }

  @override
  String bannerTrainingOffline(int pending, String time) {
    String _temp0 = intl.Intl.pluralLogic(
      pending,
      locale: localeName,
      other:
          'Training mode, offline since $time. $pending orders waiting to sync.',
      one: 'Training mode, offline since $time. 1 order waiting to sync.',
      zero: 'Training mode, offline since $time.',
    );
    return '$_temp0';
  }

  @override
  String get bannerEndTraining => 'End training';

  @override
  String get toastUndo => 'Undo';

  @override
  String get dialogClose => 'Close';

  @override
  String get settingsCounterModes => 'Counter & modes';

  @override
  String get settingsLanguage => 'Language';

  @override
  String get settingsLayout => 'Layout';

  @override
  String get settingsLayoutTopBar => 'Top bar';

  @override
  String get settingsLayoutSideRail => 'Side rail';

  @override
  String get actionCancel => 'Cancel';

  @override
  String get pinClear => 'Clear';

  @override
  String get pinDelete => 'Delete';

  @override
  String pinDotsLabel(int filled, int length) {
    return '$filled of $length digits entered';
  }

  @override
  String pinWrong(int triesLeft) {
    String _temp0 = intl.Intl.pluralLogic(
      triesLeft,
      locale: localeName,
      other: 'Wrong PIN, $triesLeft tries left',
      one: 'Wrong PIN, 1 try left',
    );
    return '$_temp0';
  }

  @override
  String get pinLocked => 'Too many tries. Ask a manager to sign you in.';

  @override
  String get roleCashier => 'Cashier';

  @override
  String get roleKitchenCrew => 'Kitchen Crew';

  @override
  String get roleAssistantManager => 'Assistant Manager';

  @override
  String get roleOutletManager => 'Outlet Manager';

  @override
  String get lockDayOpen => 'Business day open';

  @override
  String lockDayStillOpen(String weekday) {
    return '$weekday still open';
  }

  @override
  String get lockDayClosed => 'Business day closed';

  @override
  String lockNextDay(String day) {
    return 'Next business day: $day';
  }

  @override
  String get lockKpiTables => 'Occupied tables';

  @override
  String get lockKpiOnline => 'Pending online';

  @override
  String get lockKpiKitchen => 'In kitchen queue';

  @override
  String get lockKpiStaff => 'Staff on shift';

  @override
  String get lockKpiNone => '–';

  @override
  String get lockSwitch => 'Switch';

  @override
  String lockSwitchLabel(String name) {
    return 'Signing in as $name. Tap to pick someone else.';
  }

  @override
  String get lockNoStaff =>
      'No staff on this tablet yet. The staff list loads once the tablet is online.';

  @override
  String lockPreviousDayTitle(String weekday) {
    return '$weekday is still open';
  }

  @override
  String lockPreviousDayBody(String day) {
    return 'Ask a manager to close $day before signing in.';
  }

  @override
  String lockPreviousDayClose(String weekday) {
    return 'Close $weekday';
  }

  @override
  String get lockSummaryReport => 'Summary report';

  @override
  String get lockEndOfDay => 'End of day';

  @override
  String closeDayWhat(String day) {
    return 'Close the business day of $day, so staff can sign in.';
  }

  @override
  String get approveEndOfDay => 'Approve end of day';

  @override
  String openDayWhat(String day) {
    return 'Open business day ($day)';
  }

  @override
  String get approveAndOpen => 'Approve and open';

  @override
  String dayOpenedToast(String day) {
    return 'Business day open: $day';
  }

  @override
  String dayClosedBody(String day) {
    return '$day is closed. Open the next business day to take orders.';
  }

  @override
  String get dayClosedFirst =>
      'No business day is open yet. Open one to take orders.';

  @override
  String dayClosedOpen(String day) {
    return 'Open business day ($day)';
  }

  @override
  String get approvalTitle => 'Manager approval';

  @override
  String get approvalReason => 'Reason';

  @override
  String get approvalRequired => 'Required';

  @override
  String get approvalSelected => 'Selected';

  @override
  String get approvalManagerPin => 'Manager PIN';

  @override
  String get approvalApprove => 'Approve';

  @override
  String get approvalLocked => 'Too many tries. Pick another manager.';

  @override
  String get approvalNoManagers =>
      'No one on this tablet\'s staff list can approve this.';

  @override
  String get approveTraining => 'Approve training mode';

  @override
  String trainingWhat(String counter) {
    return 'Start training mode on $counter.';
  }

  @override
  String get staffMenuChangePin => 'Change my PIN';

  @override
  String get staffMenuClock => 'Clock in / out';

  @override
  String get changePinCurrent => 'Current PIN';

  @override
  String get changePinNew => 'New PIN';

  @override
  String get changePinConfirm => 'Confirm new PIN';

  @override
  String get changePinNote =>
      '6 digits. Forgotten PINs can be reset in Back Office.';

  @override
  String get changePinOffline => 'Changing a PIN needs a connection.';

  @override
  String get changePinMismatch => 'Doesn\'t match the new PIN.';

  @override
  String get changePinSave => 'Save new PIN';

  @override
  String get changePinDone => 'PIN changed';

  @override
  String changePinWrongCurrent(int triesLeft) {
    String _temp0 = intl.Intl.pluralLogic(
      triesLeft,
      locale: localeName,
      other: 'Wrong current PIN, $triesLeft tries left',
      one: 'Wrong current PIN, 1 try left',
      zero: 'Wrong current PIN. Changing your PIN is now locked for a few minutes.',
    );
    return '$_temp0';
  }

  @override
  String changePinLocked(int minutes) {
    String _temp0 = intl.Intl.pluralLogic(
      minutes,
      locale: localeName,
      other: 'Too many wrong PINs. Try again in $minutes minutes.',
      one: 'Too many wrong PINs. Try again in 1 minute.',
    );
    return '$_temp0';
  }

  @override
  String get changePinNotChanged => 'Your PIN was not changed. Try again.';

  @override
  String get changePinNoAnswer =>
      'No answer from the server. Your PIN may have changed: try it once you are online.';

  @override
  String changePinFailed(String code) {
    return 'Couldn\'t change the PIN ($code).';
  }

  @override
  String get pinRuleSixDigits => 'A PIN is 6 digits.';

  @override
  String get pinRuleSameDigit => 'Use different digits, not one repeated.';

  @override
  String get pinRuleSequential => 'Not a run like 123456 or 654321.';

  @override
  String get pairingBrandTitle => 'Set up this tablet';

  @override
  String get pairingStep1 => 'In the Back Office, open Devices.';

  @override
  String get pairingStep2 =>
      'Pick this tablet\'s counter and make a pairing code.';

  @override
  String get pairingStep3 =>
      'Type the code here. It works once, for 10 minutes.';

  @override
  String get pairingBrandFoot =>
      'A tablet is paired once. To move it to another counter, revoke it in the Back Office and pair it again.';

  @override
  String get pairingTitle => 'Pair this tablet';

  @override
  String get pairingBody => 'Enter the 8-character code the Back Office shows.';

  @override
  String get pairingHint => '8 characters';

  @override
  String get pairingPair => 'Pair tablet';

  @override
  String get pairingBusy => 'Pairing…';

  @override
  String get pairingDoneTitle => 'Tablet paired';

  @override
  String pairingDoneBody(String counter, String outlet) {
    return 'This tablet is $counter at $outlet.';
  }

  @override
  String get pairingContinue => 'Continue';

  @override
  String get pairingErrorInvalid =>
      'That code doesn\'t work. A code works once, for 10 minutes: make a new one in the Back Office.';

  @override
  String get pairingErrorCounterHasDevice =>
      'That counter already has a tablet. Revoke the old tablet in the Back Office (Devices) first, then make a new code.';

  @override
  String get pairingErrorNotEntitled =>
      'This business doesn\'t have Genie POS. Ask your administrator.';

  @override
  String get pairingErrorTooMany =>
      'Too many tries. Wait a minute, then try again.';

  @override
  String get pairingErrorOffline =>
      'Can\'t reach Genie. Check the tablet\'s Wi-Fi, then try again.';

  @override
  String pairingErrorOther(String code) {
    return 'Pairing didn\'t work ($code). Try again.';
  }

  @override
  String syncBackOnline(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Back online, $count orders synced',
      one: 'Back online, 1 order synced',
    );
    return '$_temp0';
  }

  @override
  String get bannerSyncBlocked =>
      'Orders aren\'t syncing. A manager can check Devices.';

  @override
  String get bannerUpdateRequired => 'Update the app. Sales still sync.';

  @override
  String dayOpenFailed(String code) {
    return 'Couldn\'t open the business day ($code).';
  }

  @override
  String get settingsMenuSync => 'Menu sync';

  @override
  String settingsMenuSynced(String time) {
    return 'Synced $time';
  }

  @override
  String get settingsMenuNotSynced => 'Not synced yet';

  @override
  String get settingsSyncNow => 'Sync now';

  @override
  String get syncNeedsConnection =>
      'Sync needs a connection. Try again once online.';

  @override
  String get syncFailed => 'Couldn\'t sync. Try again.';

  @override
  String menuUpdated(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Menu updated ($count items)',
      one: 'Menu updated (1 item)',
    );
    return '$_temp0';
  }

  @override
  String get menuUpToDate => 'Menu is up to date';

  @override
  String get pairingUnsentTitle => 'Orders not synced';

  @override
  String pairingUnsentBody(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other:
          '$count orders made before this tablet was revoked haven\'t synced. Pairing at the same outlet sends them; a code from another outlet discards them.',
      one: '1 order made before this tablet was revoked hasn\'t synced. Pairing at the same outlet sends it; a code from another outlet discards it.',
    );
    return '$_temp0';
  }

  @override
  String get pairingUnsentContinue => 'Pair tablet';

  @override
  String stepperLess(String item) {
    return 'One fewer $item';
  }

  @override
  String stepperMore(String item) {
    return 'One more $item';
  }

  @override
  String orderTitle(String number) {
    return 'Order $number';
  }

  @override
  String get orderTakeaway => 'Takeaway';

  @override
  String get orderDineIn => 'Dine-in';

  @override
  String get orderMoreActions => 'More actions';

  @override
  String get orderAddMember => 'Add member';

  @override
  String get orderMemberHint => 'Points and vouchers';

  @override
  String get orderMemberFind => 'Find';

  @override
  String get orderAddNote => 'Add order note';

  @override
  String get orderNewNotSent => 'New, not sent';

  @override
  String orderItems(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count items',
      one: '1 item',
    );
    return '$_temp0';
  }

  @override
  String get orderEmptyTitle => 'Ticket is empty';

  @override
  String get orderEmptyBody => 'Tap an item to add it.';

  @override
  String orderTaxChip(String rate) {
    return '+SST $rate';
  }

  @override
  String get orderSubtotal => 'Subtotal';

  @override
  String orderTax(String rate) {
    return 'SST $rate';
  }

  @override
  String orderServiceCharge(String rate) {
    return 'Service charge $rate';
  }

  @override
  String get orderHold => 'Hold';

  @override
  String get orderPay => 'Pay';

  @override
  String orderPayTotal(String total) {
    return 'Pay $total';
  }

  @override
  String orderPayLeft(String amount) {
    return 'Pay $amount left';
  }

  @override
  String get orderItemsFixed =>
      'Part of this order is paid, so its items can\'t change';

  @override
  String get orderSearchClear => 'Clear search';

  @override
  String get orderSearchResults => 'Search results';

  @override
  String orderFound(int count) {
    return '$count found';
  }

  @override
  String orderNoMatchTitle(String query) {
    return 'No items match “$query”';
  }

  @override
  String get orderNoMatchBody => 'Try another name, or clear the search.';

  @override
  String get orderSoldOut => 'Sold out';

  @override
  String orderDaypart(String name, String hours) {
    return '$name, $hours';
  }

  @override
  String orderSoldOutTry(String item, String other) {
    return '$item is sold out. Try $other instead.';
  }

  @override
  String orderSoldOutAlone(String item) {
    return '$item is sold out.';
  }

  @override
  String orderServedDuring(String item, String name, String hours) {
    return '$item is served during $name ($hours)';
  }

  @override
  String orderItemAdded(String item, String price) {
    return '$item added ($price)';
  }

  @override
  String get orderItemUpdated => 'Item updated';

  @override
  String orderRefused(String code) {
    return 'That change wasn\'t made ($code)';
  }

  @override
  String orderGone(String number) {
    return 'Order $number is no longer on this ticket';
  }

  @override
  String get orderNoMenu =>
      'The menu hasn\'t loaded yet. It loads once the tablet is online.';

  @override
  String orderHeld(String number) {
    return 'Order $number held. Find it under Held orders on the ⋯ menu';
  }

  @override
  String orderResumed(String number) {
    return 'Order $number back on the ticket';
  }

  @override
  String get orderCancelled => 'Order cancelled and saved to history';

  @override
  String orderMenuHeld(int count) {
    return 'Held orders ($count)';
  }

  @override
  String get orderMenuClearNew => 'Clear new items';

  @override
  String get orderMenuCancel => 'Cancel order';

  @override
  String get heldTitle => 'Held orders';

  @override
  String heldSubtitle(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count orders on hold',
      one: '1 order on hold',
    );
    return '$_temp0';
  }

  @override
  String heldRow(int count, String number, String total) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Order $number, $count items, $total',
      one: 'Order $number, 1 item, $total',
    );
    return '$_temp0';
  }

  @override
  String heldAt(String time) {
    return 'Held $time';
  }

  @override
  String get cancelTitle => 'Cancel this order?';

  @override
  String cancelBody(String number) {
    return 'Order $number hasn\'t been paid and will be recorded as cancelled.';
  }

  @override
  String get cancelReason => 'Reason';

  @override
  String get cancelRequired => 'Required';

  @override
  String get cancelSelected => 'Selected';

  @override
  String get cancelKeep => 'Keep order';

  @override
  String clearTitle(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Clear $count new items?',
      one: 'Clear 1 new item?',
    );
    return '$_temp0';
  }

  @override
  String get clearKeep => 'Keep';

  @override
  String get clearConfirm => 'Clear';

  @override
  String get noteTitle => 'Order note';

  @override
  String get noteSubtitle =>
      'Printed on the kitchen ticket for the whole order';

  @override
  String get notePlaceholder => 'e.g. pack sauces separately, allergy note';

  @override
  String get noteRemove => 'Remove note';

  @override
  String get noteCancel => 'Cancel';

  @override
  String get noteSave => 'Save note';

  @override
  String get noteSaved => 'Order note saved';

  @override
  String get noteRemoved => 'Order note removed';

  @override
  String get diningTitle => 'Dining option';

  @override
  String get diningSubtitle => 'Dine-in seats this order at a table.';

  @override
  String get itemNote => 'Item note';

  @override
  String get itemNotePlaceholder => 'e.g. sauce on the side';

  @override
  String get itemSelected => 'Selected options';

  @override
  String get itemIncluded => 'Included';

  @override
  String get itemQuantity => 'Quantity';

  @override
  String itemAdd(String price) {
    return 'Add to order, $price';
  }

  @override
  String itemUpdate(String price) {
    return 'Update item, $price';
  }

  @override
  String itemRemove(String item) {
    return 'Remove $item';
  }

  @override
  String itemComplete(int count) {
    return '$count of $count complete';
  }

  @override
  String itemRequiredCount(int have, int count) {
    return 'Required, $have of $count';
  }

  @override
  String itemOptionalCount(int have, int count) {
    return 'Optional, $have of $count';
  }

  @override
  String itemChooseMore(String group, int count) {
    return '$group: choose $count more';
  }

  @override
  String get itemNoOptions => 'This item has no options';

  @override
  String itemEdit(String item) {
    return 'Edit $item';
  }

  @override
  String orderItemRemoved(String item) {
    return '$item removed';
  }

  @override
  String get orderSearchMenu => 'Search menu';

  @override
  String get orderAllCategories => 'All categories';

  @override
  String checkoutOrderTitle(String number) {
    return 'Order $number';
  }

  @override
  String get checkoutTakeaway => 'Takeaway';

  @override
  String get checkoutBack => 'Back to the order';

  @override
  String get checkoutSplitBill => 'Split bill';

  @override
  String get checkoutDiscounts => 'Discounts & vouchers';

  @override
  String get checkoutTaxInvoice => 'Tax invoice';

  @override
  String get checkoutTotal => 'Total';

  @override
  String get checkoutPaidSoFar => 'Paid so far';

  @override
  String get checkoutLeftToPay => 'Left to pay';

  @override
  String get checkoutTabCash => 'Cash';

  @override
  String get checkoutTabCard => 'Card';

  @override
  String get checkoutTabDuitNow => 'DuitNow QR';

  @override
  String get checkoutTabEWallet => 'E-wallet';

  @override
  String get checkoutTabOffline => 'Offline';

  @override
  String get checkoutCardNeedsNetwork =>
      'The card terminal is offline. Use Offline to record the slip.';

  @override
  String get checkoutDuitNowNeedsNetwork =>
      'DuitNow QR needs an internet connection';

  @override
  String get checkoutEWalletNeedsNetwork =>
      'E-wallet needs an internet connection';

  @override
  String get checkoutCashDueRounded => 'Cash due (rounded)';

  @override
  String get checkoutCashDue => 'Cash due';

  @override
  String get checkoutBalance => 'Balance';

  @override
  String get checkoutChange => 'Change';

  @override
  String get checkoutShortBy => 'Short by';

  @override
  String get checkoutReceived => 'Received';

  @override
  String checkoutRounding(String amount) {
    return 'Rounding $amount';
  }

  @override
  String get checkoutNoRounding => 'No rounding';

  @override
  String get checkoutExact => 'Exact';

  @override
  String get checkoutDeleteDigit => 'Delete';

  @override
  String get checkoutConfirmCash => 'Confirm cash payment';

  @override
  String get checkoutEnterCash => 'Enter the cash received first';

  @override
  String checkoutCashShort(String due) {
    return 'Cash received must be at least $due';
  }

  @override
  String get checkoutCardHint =>
      'Take the payment on the card terminal, then record it here.';

  @override
  String get checkoutDuitNowHint =>
      'Check the payment on the DuitNow QR stand or app, then record it here.';

  @override
  String get checkoutEWalletHint =>
      'Check the payment on the e-wallet app, then record it here.';

  @override
  String get checkoutSlipDetails => 'Slip details';

  @override
  String get checkoutOptional => 'Optional';

  @override
  String get checkoutCardType => 'Card type';

  @override
  String get checkoutEWalletProvider => 'E-wallet provider';

  @override
  String get checkoutApprovalCode => 'Approval code';

  @override
  String get checkoutApprovalCodeHint => 'e.g. A10422';

  @override
  String get checkoutTraceNumber => 'Trace number';

  @override
  String get checkoutTraceNumberHint => 'e.g. 000318';

  @override
  String get checkoutReference => 'Reference number';

  @override
  String get checkoutReferenceHint => 'e.g. 2026113000418';

  @override
  String checkoutRecordCard(String amount) {
    return 'Record card payment ($amount)';
  }

  @override
  String checkoutRecordDuitNow(String amount) {
    return 'Record DuitNow QR payment ($amount)';
  }

  @override
  String checkoutRecordEWallet(String amount) {
    return 'Record e-wallet payment ($amount)';
  }

  @override
  String checkoutRecordOffline(String amount) {
    return 'Record offline payment ($amount)';
  }

  @override
  String get checkoutOfflineCard => 'Offline card';

  @override
  String get checkoutOfflineEWallet => 'Offline e-wallet';

  @override
  String get checkoutOfflineReason => 'Reason for offline payment';

  @override
  String get checkoutRequired => 'Required';

  @override
  String get checkoutSelected => 'Selected';

  @override
  String get checkoutPickReason => 'Pick a reason';

  @override
  String get checkoutEnterApprovalCode => 'Enter the approval code';

  @override
  String get checkoutEnterReference => 'Enter the reference number';

  @override
  String get discountNoMember => 'No member';

  @override
  String get discountFindMemberHint =>
      'Find a member to use points and vouchers';

  @override
  String get discountFindMember => 'Find member';

  @override
  String get discountTab => 'Discounts';

  @override
  String get discountPartnerTab => 'Partner';

  @override
  String get discountPartnerNotYet =>
      'Partner vouchers are not available on this till yet';

  @override
  String get discountBillHeading => 'Bill discounts';

  @override
  String get discountBillNote => 'One per order, check ID at counter';

  @override
  String get discountItemHeading => 'Item discounts';

  @override
  String discountPercentOff(String percent) {
    return '$percent off the bill';
  }

  @override
  String discountPercentOffMax(String percent, String cap) {
    return '$percent off the bill, max $cap';
  }

  @override
  String discountAmountOff(String amount) {
    return '$amount off the bill';
  }

  @override
  String discountNeedsApproval(String terms) {
    return '$terms, needs manager approval';
  }

  @override
  String discountOnlyOn(String days) {
    return 'Only on $days';
  }

  @override
  String discountDaysAnd(String list, String last) {
    return '$list and $last';
  }

  @override
  String get discountMondays => 'Mondays';

  @override
  String get discountTuesdays => 'Tuesdays';

  @override
  String get discountWednesdays => 'Wednesdays';

  @override
  String get discountThursdays => 'Thursdays';

  @override
  String get discountFridays => 'Fridays';

  @override
  String get discountSaturdays => 'Saturdays';

  @override
  String get discountSundays => 'Sundays';

  @override
  String discountNeedsItem(String category) {
    return 'Needs an item from $category on the order';
  }

  @override
  String get discountApply => 'Apply';

  @override
  String get discountRemove => 'Remove';

  @override
  String get discountLocked => 'Locked';

  @override
  String discountRemoveNamed(String name) {
    return 'Remove $name';
  }

  @override
  String get discountTotalSavings => 'Total savings';

  @override
  String get discountMemberHelp =>
      'Member vouchers and points need a member on the order';

  @override
  String get discountDone => 'Done';

  @override
  String get discountFixed => 'The bill is fixed once a payment is taken';

  @override
  String discountApprovalWhat(String name, String number) {
    return '$name for Order $number';
  }

  @override
  String get discountApprove => 'Approve discount';

  @override
  String get paidTitle => 'Payment completed';

  @override
  String paidSubtitle(String number) {
    return 'Order $number, Takeaway';
  }

  @override
  String get paidAmount => 'Amount paid';

  @override
  String get paidChangeDue => 'Change due';

  @override
  String get paidMethod => 'Payment method';

  @override
  String get paidReceived => 'Received';

  @override
  String paidPaymentNumber(int n) {
    return 'Payment $n';
  }

  @override
  String get paidMethodCash => 'Cash';

  @override
  String get paidMethodCard => 'Card';

  @override
  String paidMethodCardOf(String provider) {
    return 'Card · $provider';
  }

  @override
  String get paidMethodDuitNow => 'DuitNow QR';

  @override
  String get paidMethodEWallet => 'E-wallet';

  @override
  String paidMethodEWalletOf(String provider) {
    return 'E-wallet · $provider';
  }

  @override
  String get paidMethodOfflineCard => 'Offline card';

  @override
  String get paidMethodOfflineEWallet => 'Offline e-wallet';

  @override
  String paidPaymentLine(String method, String amount) {
    return '$method $amount';
  }

  @override
  String paidPaymentLineChange(String method, String amount, String change) {
    return '$method $amount, change $change';
  }

  @override
  String get paidReceipt => 'Receipt';

  @override
  String get paidPrint => 'Print';

  @override
  String get paidEmail => 'Email';

  @override
  String get paidQr => 'QR e-receipt';

  @override
  String get paidTaxInvoice => 'Tax invoice';

  @override
  String get paidNoReceipt => 'No receipt';

  @override
  String paidFinished(String said, String number) {
    return '$said. Order $number is ready';
  }

  @override
  String get paidSaidPrinted => 'Receipt printed';

  @override
  String get paidSaidEmailed => 'Receipt emailed';

  @override
  String get paidSaidQr => 'E-receipt code scanned';

  @override
  String get paidSaidNone => 'No receipt';

  @override
  String get receiptEmailTitle => 'Email receipt';

  @override
  String get receiptEmailSubtitle => 'Official PDF e-receipt';

  @override
  String get receiptEmailLabel => 'Customer email';

  @override
  String get receiptEmailHint => 'e.g. you@yourcompany.com';

  @override
  String get receiptEmailNote =>
      'Used only to send this receipt. We won\'t send marketing emails.';

  @override
  String get receiptEmailHelp => 'Enter an email to send';

  @override
  String get receiptEmailSend => 'Send receipt';

  @override
  String get receiptQrTitle => 'QR e-receipt';

  @override
  String get receiptQrSubtitle =>
      'Customer scans to download their PDF e-receipt';

  @override
  String get receiptQrDone => 'Done';

  @override
  String get cashSetupGroupCash => 'Cash management';

  @override
  String get cashSetupGroupManager => 'Manager settings';

  @override
  String get cashSetupDrawer => 'Current drawer';

  @override
  String get cashSetupHistory => 'Drawer history';

  @override
  String get cashSetupEndOfDay => 'End of day';

  @override
  String get cashSetupDevices => 'Devices';

  @override
  String get cashSetupSections => 'Cash & Setup sections';

  @override
  String cashSetupBadgeOpen(int count) {
    return '$count open';
  }

  @override
  String get cashSetupBadgeClosed => 'Closed';

  @override
  String cashSetupBadgeIssues(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count issues',
      one: '1 issue',
    );
    return '$_temp0';
  }

  @override
  String get drawerPillOpen => 'Drawer open';

  @override
  String get drawerPillClosed => 'Drawer closed';

  @override
  String drawerSubtitleOpened(String counter, String time, String name) {
    return '$counter, opened $time by $name';
  }

  @override
  String drawerSubtitleOpenedAt(String counter, String time) {
    return '$counter, opened $time';
  }

  @override
  String drawerSubtitleDayClosed(String counter) {
    return '$counter, business day closed';
  }

  @override
  String get drawerOpeningFloat => 'Opening float';

  @override
  String get drawerCashSales => 'Cash sales';

  @override
  String get drawerCashRefunds => 'Cash refunds';

  @override
  String get drawerCashPickups => 'Cash pickups';

  @override
  String drawerCashPickupsOne(String time, String name) {
    return 'Cash pickups ($time, $name)';
  }

  @override
  String drawerCashPickupsOneAt(String time) {
    return 'Cash pickups ($time)';
  }

  @override
  String drawerCashPickupsSeveral(int count) {
    return 'Cash pickups ($count)';
  }

  @override
  String get drawerExpected => 'Expected in drawer';

  @override
  String get drawerAddFloat => 'Add float';

  @override
  String get drawerCashPickup => 'Cash pickup';

  @override
  String get drawerOpenDrawer => 'Open drawer';

  @override
  String get drawerCountClose => 'Count & close drawer';

  @override
  String drawerHistorySubtitle(String counter, String date) {
    return '$counter, $date';
  }

  @override
  String get drawerHistoryFloatAdded => 'Float added';

  @override
  String get drawerHistoryOpened => 'Drawer opened';

  @override
  String get drawerHistoryClosed => 'Drawer closed';

  @override
  String get drawerHistoryNoChange => 'No change';

  @override
  String drawerHistoryLine(String time, String name) {
    return '$time, $name';
  }

  @override
  String drawerHistoryReason(String reason) {
    return '($reason)';
  }

  @override
  String get drawerHistoryCountedExact => '(Counted, exact)';

  @override
  String get drawerHistoryEmpty => 'No drawer movements yet.';

  @override
  String drawerDialogInDrawer(String counter, String amount) {
    return '$counter, $amount in drawer';
  }

  @override
  String drawerDialogNoDrawer(String counter) {
    return '$counter, no drawer open';
  }

  @override
  String get drawerReason => 'Reason';

  @override
  String get drawerNoReasons => 'No reasons set up in Back Office.';

  @override
  String get drawerAmount => 'Amount';

  @override
  String get drawerCountedCash => 'Counted cash';

  @override
  String drawerLeaves(String amount) {
    return 'Leaves $amount in the drawer.';
  }

  @override
  String drawerPickupTooMuch(String amount) {
    return 'More than the $amount in the drawer';
  }

  @override
  String get drawerRecordPickup => 'Record pickup';

  @override
  String drawerRecordPickupAmount(String amount) {
    return 'Record pickup $amount';
  }

  @override
  String drawerAddFloatAmount(String amount) {
    return 'Add float $amount';
  }

  @override
  String drawerDifferenceShort(String amount) {
    return 'Difference: $amount short';
  }

  @override
  String drawerDifferenceOver(String amount) {
    return 'Difference: $amount over';
  }

  @override
  String get drawerCountMatches => 'Counted cash matches.';

  @override
  String drawerShortBy(String amount) {
    return 'Short by $amount.';
  }

  @override
  String drawerOverBy(String amount) {
    return 'Over by $amount.';
  }

  @override
  String get drawerCloseDrawer => 'Close drawer';

  @override
  String drawerWhatAddFloat(String amount, String reason) {
    return 'Add float $amount ($reason)';
  }

  @override
  String drawerWhatPickup(String amount, String reason) {
    return 'Cash pickup $amount ($reason)';
  }

  @override
  String drawerWhatOpen(String reason) {
    return 'Open cash drawer ($reason)';
  }

  @override
  String drawerWhatCount(String amount) {
    return 'Close drawer, counted $amount';
  }

  @override
  String drawerWhatCountShort(String amount, String difference, String reason) {
    return 'Close drawer, counted $amount (short $difference, $reason)';
  }

  @override
  String drawerWhatCountOver(String amount, String difference, String reason) {
    return 'Close drawer, counted $amount (over $difference, $reason)';
  }

  @override
  String get drawerToastFloatAdded => 'Float added';

  @override
  String get drawerToastPickup => 'Cash pickup recorded';

  @override
  String get drawerToastOpened => 'Cash drawer opened';

  @override
  String get drawerToastCounted => 'Drawer counted and closed';

  @override
  String drawerToastShort(String amount) {
    return 'Drawer closed, short by $amount';
  }

  @override
  String drawerToastOver(String amount) {
    return 'Drawer closed, over by $amount';
  }

  @override
  String drawerActionFailed(String code) {
    return 'Couldn\'t record that on the drawer ($code).';
  }

  @override
  String endOfDaySubtitle(String date) {
    return '$date, all counters';
  }

  @override
  String endOfDayPillAttention(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count need attention',
      one: '1 needs attention',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayPillReady => 'Ready to close';

  @override
  String get endOfDayPreClose => 'Pre-close checks';

  @override
  String get endOfDayAutomatic => 'Ready & automatic';

  @override
  String get endOfDayKitchen => 'Kitchen & pickup orders cleared';

  @override
  String endOfDayKitchenOpen(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count orders still waiting for pickup',
      one: '1 order still waiting for pickup',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayOrders => 'All tables & bills paid';

  @override
  String endOfDayOrdersOpen(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count orders not paid',
      one: '1 order not paid',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayDrawers => 'Drawers counted';

  @override
  String endOfDayDrawersOpen(String counters) {
    return '$counters not counted';
  }

  @override
  String get endOfDayStaff => 'Staff clocked out';

  @override
  String endOfDayStaffOpen(int count, String names) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count still clocked in: $names',
      one: '1 still clocked in: $names',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayPickups => 'Cash pickups reconciled';

  @override
  String endOfDayPickupsLine(int count, String amount) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count pickups, $amount',
      one: '1 pickup, $amount',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayPickupsNone => 'None today';

  @override
  String get endOfDayCard => 'Card terminal settlement';

  @override
  String get endOfDayViewOrders => 'View orders';

  @override
  String get endOfDayCountDrawer => 'Count drawer';

  @override
  String get endOfDayClockOut => 'Clock out';

  @override
  String get endOfDayDone => 'Done';

  @override
  String get endOfDayAuto => 'Auto';

  @override
  String get endOfDaySummary => 'Day summary';

  @override
  String get endOfDayOffline => 'Offline';

  @override
  String get endOfDayGross => 'Gross sales';

  @override
  String get endOfDayCashExpected => 'Cash expected';

  @override
  String get endOfDayNonCash => 'Card & e-wallet';

  @override
  String get endOfDayOrdersCompleted => 'Orders completed';

  @override
  String get endOfDayCloseWithPin => 'Close with manager PIN';

  @override
  String get endOfDayCloseDay => 'Close day';

  @override
  String get endOfDayPrintSummary => 'Print summary';

  @override
  String get endOfDayNeedsConnection =>
      'End of day needs a connection to check the day.';

  @override
  String get endOfDayCheckFailed => 'Couldn\'t check the day. Try again.';

  @override
  String get endOfDayChecking => 'Checking the day…';

  @override
  String get endOfDayRetry => 'Try again';

  @override
  String endOfDayWhat(String day) {
    return 'Close $day';
  }

  @override
  String endOfDayWhatOpenChecks(String day) {
    return 'Close $day with open checks';
  }

  @override
  String get endOfDayToastBlocked => 'Something changed. Check the day again.';

  @override
  String get endOfDayToastOffline => 'Closing the day needs a connection.';

  @override
  String get endOfDayToastNotOpen => 'This day is not open.';

  @override
  String get endOfDayToastNotAllowed => 'That manager can\'t close the day.';

  @override
  String get endOfDayToastAlreadyClosed => 'This day is already closed.';

  @override
  String get endOfDayToastFailed => 'Couldn\'t close the day. Try again.';

  @override
  String get dayClosedTitle => 'Business day closed';

  @override
  String dayClosedSettled(String date, String name, String time) {
    return '$date settled by $name at $time';
  }

  @override
  String dayClosedSettledAt(String date, String time) {
    return '$date settled at $time';
  }

  @override
  String get dayClosedZReport => 'Z-report #';

  @override
  String dayClosedGross(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Gross sales ($count orders)',
      one: 'Gross sales (1 order)',
    );
    return '$_temp0';
  }

  @override
  String get dayClosedVariance => 'Cash variance';

  @override
  String dayClosedExact(String amount) {
    return '$amount (Exact)';
  }

  @override
  String dayClosedOver(String amount) {
    return '+$amount (Over)';
  }

  @override
  String dayClosedShort(String amount) {
    return '−$amount (Short)';
  }

  @override
  String get dayClosedBatch => 'Card & QR batch';

  @override
  String dayClosedBatchSettled(String amount) {
    return 'Settled ($amount)';
  }

  @override
  String get dayClosedBatchOffline => 'Settles when back online';

  @override
  String get dayClosedNoReport => 'The Z-report shows when back online.';

  @override
  String get dayClosedPrint => 'Print Z-report';

  @override
  String get dayClosedBack => 'Back to Cash & Setup';

  @override
  String get dayClosedLock => 'Lock POS for night';

  @override
  String get dayClosedReopen => 'Reopen from Tables or Takeaway.';

  @override
  String dayClosedToastPrint(String number) {
    return 'Printing Z-report $number';
  }

  @override
  String get dayClosedToastLocked =>
      'POS locked. The business day stays closed.';

  @override
  String get summaryReportTitle => 'Summary report';

  @override
  String get summaryReportCounter => 'Counter';

  @override
  String get summaryReportDay => 'Business day';

  @override
  String get summaryReportAllCounters => 'All counters';

  @override
  String get summaryReportNet => 'Net sales';

  @override
  String get summaryReportBills => 'Bills';

  @override
  String get summaryReportCash => 'Cash';

  @override
  String get summaryReportCards => 'Cards and e-wallets';

  @override
  String get summaryReportDiscounts => 'Discounts';

  @override
  String get summaryReportVoids => 'Voids and refunds';

  @override
  String summaryReportVoidsValue(int count, String amount) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count orders ($amount)',
      one: '1 order ($amount)',
    );
    return '$_temp0';
  }

  @override
  String get summaryReportOffline => 'The summary needs a connection.';

  @override
  String get summaryReportDone => 'Done';

  @override
  String get summaryReportPrint => 'Print';

  @override
  String summaryReportToastPrint(String counter, String date) {
    return 'Printing summary for $counter, $date';
  }

  @override
  String get devicesNone => 'No devices set up on this counter yet.';

  @override
  String get devicesReady => 'Ready';

  @override
  String get devicesNotConnected => 'Not connected';

  @override
  String get devicesTest => 'Test';

  @override
  String get devicesReconnect => 'Reconnect';

  @override
  String devicesToastReconnect(String device) {
    return 'Looking for $device';
  }

  @override
  String devicesToastTest(String device) {
    return 'Test page sent to $device';
  }

  @override
  String get settingsTrainingMode => 'Training mode';

  @override
  String get settingsTrainingNote => 'No sales recorded';

  @override
  String get settingsOfflineTest => 'Offline mode test';

  @override
  String get settingsNotAvailable => 'Not available yet';

  @override
  String get settingsCounterAssignment => 'Counter assignment';

  @override
  String get clockTitle => 'Clock in / out';

  @override
  String clockSubtitle(String name, String role) {
    return '$name, $role';
  }

  @override
  String get clockClockedIn => 'Clocked in';

  @override
  String get clockNotClockedIn => 'Not clocked in';

  @override
  String get clockIn => 'Clock in';

  @override
  String get clockOut => 'Clock out';

  @override
  String get clockSwitchStaff => 'Switch staff';

  @override
  String clockToastIn(String time) {
    return 'Clocked in at $time';
  }

  @override
  String clockToastOut(String time) {
    return 'Clocked out at $time';
  }

  @override
  String clockFailed(String code) {
    return 'Couldn\'t record that clocking ($code).';
  }

  @override
  String get clockWho => 'Pick yourself and enter your PIN.';

  @override
  String get clockYourPin => 'Your PIN';

  @override
  String get clockContinue => 'Continue';

  @override
  String get clockNoStaff => 'No staff on this tablet yet.';

  @override
  String get clockOutStaffTitle => 'Clock out staff';

  @override
  String get clockOutStaffYou => 'You';

  @override
  String clockInSince(String time) {
    return 'In since $time';
  }

  @override
  String clockOutAt(String time) {
    return 'Out at $time';
  }

  @override
  String get clockOutGone => 'Clocked out';

  @override
  String get clockEveryoneOut => 'Everyone clocked out';

  @override
  String get clockDone => 'Done';

  @override
  String get lockEndOfDayWhat => 'Open End of day';

  @override
  String get ordersHubIncoming => 'Incoming';

  @override
  String get ordersHubQueue => 'Queue';

  @override
  String get ordersHubHistory => 'Order history';

  @override
  String get ordersHubFindDelivery => 'Find delivery order';

  @override
  String get queueNew => 'New';

  @override
  String get queuePreparing => 'Preparing';

  @override
  String get queueReady => 'Ready';

  @override
  String get queueNone => 'No orders';

  @override
  String queueSourceTable(String table) {
    return 'Dine-in, $table';
  }

  @override
  String queueSourceRound(String source, int number) {
    return '$source, round $number';
  }

  @override
  String queueMinutes(int minutes) {
    return '$minutes min';
  }

  @override
  String queueMinutesLate(int minutes) {
    return '$minutes min late';
  }

  @override
  String queueReadyMinutes(int minutes) {
    return 'Ready $minutes min';
  }

  @override
  String get queueStart => 'Start';

  @override
  String get queueMarkReady => 'Ready';

  @override
  String get queueCollect => 'Collected';

  @override
  String get queueClear => 'Clear';

  @override
  String queueToastReady(String number) {
    return 'Order $number ready';
  }

  @override
  String queueToastCollected(String number) {
    return 'Order $number collected';
  }

  @override
  String queueToastCleared(String number) {
    return 'Order $number cleared';
  }

  @override
  String queueToastGone(String number) {
    return 'Order $number is no longer in the kitchen';
  }

  @override
  String get historySearchHint => 'Search order # or item';

  @override
  String get historyToday => 'Today';

  @override
  String get historyLastHour => 'Last hour';

  @override
  String historyChannel(String value) {
    return 'Channel: $value';
  }

  @override
  String historyStatus(String value) {
    return 'Status: $value';
  }

  @override
  String get historyAll => 'All';

  @override
  String get historyChannelPos => 'POS';

  @override
  String get historyPaid => 'Paid';

  @override
  String get historyVoided => 'Voided';

  @override
  String get historyCancelled => 'Cancelled';

  @override
  String get historyRefunded => 'Refunded';

  @override
  String get historyPartRefunded => 'Part refunded';

  @override
  String get historyClearFilters => 'Clear filters';

  @override
  String get historyColOrder => 'Order';

  @override
  String get historyColTime => 'Time';

  @override
  String get historyColChannel => 'Channel';

  @override
  String get historyColItems => 'Items';

  @override
  String get historyColTotal => 'Total';

  @override
  String get historyColStatus => 'Status';

  @override
  String get historyColActions => 'Actions';

  @override
  String get historySortNewest => 'Sort by time, newest first';

  @override
  String get historySortOldest => 'Sort by time, oldest first';

  @override
  String historyItem(int quantity, String name) {
    return '$quantity× $name';
  }

  @override
  String get historyReprint => 'Reprint';

  @override
  String get historyDetails => 'Details';

  @override
  String historyNoMatch(String query) {
    return 'No orders match “$query”';
  }

  @override
  String get historyNoMatchFilters => 'No orders match these filters';

  @override
  String get historyNoneYet => 'No orders yet today';

  @override
  String get historyClearHint => 'Clear the filters to see every order today.';

  @override
  String get historyNoneHint => 'Orders show here as they are paid.';

  @override
  String get historyOffline => 'Order history needs a connection.';

  @override
  String get historyOfflineHint =>
      'Orders show here when the tablet is back online.';

  @override
  String get historyFailed => 'Order history didn\'t load.';

  @override
  String get historyRetry => 'Try again';

  @override
  String orderDetailTitle(String number) {
    return 'Order $number';
  }

  @override
  String orderDetailRefundTitle(String number) {
    return 'Refund order $number';
  }

  @override
  String orderDetailPaid(String tenders, String time, String type) {
    return 'Paid by $tenders at $time, $type';
  }

  @override
  String orderDetailRefunded(String tenders, String time, String type) {
    return 'Refunded, paid by $tenders at $time, $type';
  }

  @override
  String orderDetailPartRefunded(String tenders, String time, String type) {
    return 'Part refunded, paid by $tenders at $time, $type';
  }

  @override
  String orderDetailVoided(String time, String type) {
    return 'Voided, ordered at $time, $type';
  }

  @override
  String orderDetailCancelled(String time, String type) {
    return 'Cancelled, ordered at $time, $type';
  }

  @override
  String orderDetailAnd(String a, String b) {
    return '$a and $b';
  }

  @override
  String get orderDetailCash => 'cash';

  @override
  String get orderDetailCard => 'card';

  @override
  String get orderDetailDuitNow => 'DuitNow QR';

  @override
  String get orderDetailEWallet => 'e-wallet';

  @override
  String orderDetailDineInTable(String table) {
    return 'Dine-in $table';
  }

  @override
  String get orderDetailDineIn => 'Dine-in';

  @override
  String get orderDetailTakeaway => 'Takeaway';

  @override
  String get orderDetailDelivery => 'Delivery';

  @override
  String get orderDetailSubtotal => 'Subtotal';

  @override
  String orderDetailServiceCharge(String rate) {
    return 'Service charge $rate';
  }

  @override
  String orderDetailSst(String rate) {
    return 'SST $rate';
  }

  @override
  String get orderDetailRounding => 'Rounding';

  @override
  String get orderDetailTotal => 'Total';

  @override
  String refundNoteCash(String counter) {
    return 'The refund comes out of the $counter drawer.';
  }

  @override
  String get refundNoteCard => 'The refund goes back to the card.';

  @override
  String get refundNoteDuitNow =>
      'The refund goes back to the account that paid.';

  @override
  String get refundNoteEWallet => 'The refund goes back to the e-wallet.';

  @override
  String refundNoteMixedCash(String counter) {
    return 'Each part goes back the way it was paid, cash from the $counter drawer.';
  }

  @override
  String get refundNoteMixed => 'Each part goes back the way it was paid.';

  @override
  String get refundDayClosed => 'Open the business day to refund.';

  @override
  String refundButton(String amount) {
    return 'Refund $amount';
  }

  @override
  String refundWhat(String number, String amount, String reason) {
    return 'Refund order $number, $amount ($reason)';
  }

  @override
  String refundDone(String number) {
    return 'Order $number refunded';
  }

  @override
  String historyReprinting(String number) {
    return 'Reprinting $number';
  }

  @override
  String get refundNothingLeft => 'This order has nothing left to refund.';

  @override
  String get refundNotPaid => 'Only a paid order can be refunded.';

  @override
  String get trainingEndFirst => 'End training first.';

  @override
  String refundFailed(String code) {
    return 'The refund wasn\'t recorded ($code).';
  }

  @override
  String get tablesMoveTable => 'Move table';

  @override
  String get tablesMerge => 'Merge';

  @override
  String get tablesOptions => 'Table options';

  @override
  String tablesSeats(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count seats',
      one: '1 seat',
    );
    return '$_temp0';
  }

  @override
  String get tablesBill => 'Bill';

  @override
  String get tablesLongStay => '1h+';

  @override
  String tablesMinutes(int minutes) {
    return '${minutes}m';
  }

  @override
  String tablesHours(int hours) {
    return '${hours}h';
  }

  @override
  String tablesHoursMinutes(int hours, int minutes) {
    return '${hours}h ${minutes}m';
  }

  @override
  String tablesGuestsOfSeats(int guests, int seats) {
    return '$guests/$seats';
  }

  @override
  String tablesTileFree(String name, String seats) {
    return '$name, free, $seats';
  }

  @override
  String tablesTileSeated(String name) {
    return '$name, seated';
  }

  @override
  String tablesTileBilled(String name) {
    return '$name, bill printed';
  }

  @override
  String tablesTileValue(String said, String value) {
    return '$said, $value';
  }

  @override
  String tablesTileGuests(int guests, String seats) {
    String _temp0 = intl.Intl.pluralLogic(
      guests,
      locale: localeName,
      other: '$guests guests',
      one: '1 guest',
    );
    return '$_temp0 of $seats';
  }

  @override
  String get tablesZoom => 'Zoom';

  @override
  String get tablesZoomOut => 'Zoom out';

  @override
  String get tablesZoomIn => 'Zoom in';

  @override
  String tablesZoomPercent(int percent) {
    return '$percent%';
  }

  @override
  String get tablesFit => 'Fit';

  @override
  String tablesAreaSemantics(String area, int count) {
    return '$area, $count occupied';
  }

  @override
  String get tablesKey => 'Key';

  @override
  String get tablesKeyCard => 'Card';

  @override
  String get tablesKeyTime => 'Time';

  @override
  String tablesKeyFree(int count) {
    return '$count Free';
  }

  @override
  String tablesKeyBill(int count) {
    return '$count Bill';
  }

  @override
  String get tablesKeyUnder30 => '<30m';

  @override
  String get tablesKeyThirtyToSixty => '30–60m';

  @override
  String get tablesKeyNote => 'Tile size reflects 2, 4, and 6-top seating';

  @override
  String get tablesDisplayTitle => 'Table display';

  @override
  String get tablesDisplayMax => 'Max 2';

  @override
  String get tablesDisplayAmount => 'Amount';

  @override
  String get tablesDisplayDiningTime => 'Dining time';

  @override
  String get tablesDisplayGuests => 'Guests';

  @override
  String get tablesEditFloorPlan => 'Edit floor plan';

  @override
  String get tablesManagerTag => 'Manager';

  @override
  String get tablesEditNeedsConnection =>
      'Editing the floor plan needs a connection.';

  @override
  String get tablesNoneTitle => 'No tables set up yet.';

  @override
  String get tablesNoneBody => 'A manager can add them in Edit floor plan.';

  @override
  String tablesOccupiedOfTotal(int occupied, int total) {
    return '$occupied / $total';
  }

  @override
  String tableTicketTitle(String name) {
    return 'Table $name';
  }

  @override
  String get tableTicketTitleUnnamed => 'Table';

  @override
  String get tableTicketBack => 'Back to Tables';

  @override
  String get tableTicketSentBand => 'Sent to kitchen';

  @override
  String get tableTicketServedBand => 'Served';

  @override
  String get tableTicketLinePreparing => 'Preparing';

  @override
  String get tableTicketLineServed => 'Served';

  @override
  String tableTicketQuantity(int quantity) {
    return '$quantity×';
  }

  @override
  String tableTicketChargesChip(String rate) {
    return '+$rate SC & SST';
  }

  @override
  String tableTicketServiceChargeDineIn(String rate) {
    return 'Service charge $rate (dine-in items)';
  }

  @override
  String get tableTicketPayBill => 'Pay bill';

  @override
  String tableTicketSend(int count) {
    return 'Send $count new';
  }

  @override
  String get tableTicketPrintBill => 'Print bill';

  @override
  String tableTicketSent(String table) {
    return 'Sent to kitchen for $table';
  }

  @override
  String tableTicketDiningSubtitle(String table) {
    return '$table. Takeaway packs every item to go; the table stays on the bill.';
  }

  @override
  String get tableTicketAllTakeaway => 'All items to takeaway';

  @override
  String get tableTicketAllTakeawaySent =>
      'All items to takeaway. Kitchen told to pack the sent ones';

  @override
  String get tableTicketAllDineIn => 'All items back to dine-in';

  @override
  String get itemServingOption => 'Serving option';

  @override
  String get tablesPickTitle => 'Pick a table';

  @override
  String tablesPickItems(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'The $count items on this ticket go to the table you pick.',
      one: 'The 1 item on this ticket goes to the table you pick.',
    );
    return '$_temp0';
  }

  @override
  String get tablesPickFree => 'Free tables';

  @override
  String get tablesPickNoneTitle => 'No free tables';

  @override
  String get tablesPickNoneBody =>
      'Seat the guests when a table frees up, or take the order as Takeaway.';

  @override
  String sentLineTitle(int quantity, String name) {
    return '$quantity× $name';
  }

  @override
  String sentLinePreparing(String time) {
    return 'Sent at $time, preparing';
  }

  @override
  String sentLineServed(String time) {
    return 'Sent at $time, served';
  }

  @override
  String sentLineWithOptions(String status, String options) {
    return '$status. $options';
  }

  @override
  String get sentLineVoid => 'Void item';

  @override
  String get sentLineDone => 'Done';

  @override
  String sentLineToTakeaway(String item) {
    return 'Kitchen told to pack $item';
  }

  @override
  String sentLineToDineIn(String name) {
    return '$name back to dine-in';
  }

  @override
  String voidLineWhat(String item) {
    return 'Void $item';
  }

  @override
  String voidLineDone(String name, String reason) {
    return '$name voided ($reason)';
  }

  @override
  String voidOrderWhat(String number, String table) {
    return 'Void order $number, $table';
  }

  @override
  String voidOrderDone(String number, String table) {
    return 'Order $number voided. $table is free';
  }

  @override
  String get voidApprove => 'Approve void';

  @override
  String get orderMenuMove => 'Move table';

  @override
  String get orderMenuVoid => 'Void order';

  @override
  String tableTicketBillPrinted(String table) {
    return 'Bill printed for $table';
  }

  @override
  String get moveTableNewItems =>
      'Send or clear the new items before moving the table';

  @override
  String moveTableNoOrder(String table) {
    return '$table has no order yet, so there is nothing to move';
  }

  @override
  String checkoutGuests(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count guests',
      one: '1 guest',
    );
    return '$_temp0';
  }

  @override
  String checkoutBackToTable(String table) {
    return 'Back to $table';
  }

  @override
  String paidSubtitleTable(String number, String table) {
    return 'Order $number, $table';
  }

  @override
  String paidFinishedTable(String said, String table) {
    return '$said. $table is free';
  }

  @override
  String get tablesMoveStepFirst => 'Step 1 of 2: tap the table to move';

  @override
  String get tablesMoveStepSecond => 'Step 2 of 2: tap a free table';

  @override
  String tablesMoveStepSecondSeats(int guests) {
    return 'Step 2 of 2: tap a free table with $guests or more seats';
  }

  @override
  String tablesMoveReady(String from, String to) {
    return 'Ready: $from moves to $to with its order and guests';
  }

  @override
  String tablesMoveConfirm(String from, String to) {
    return 'Move $from to $to';
  }

  @override
  String tablesMoveDone(String from, String to) {
    return '$from moved to $to';
  }

  @override
  String get tablesMergeTitle => 'Merge tables';

  @override
  String get tablesMergeStepFirst =>
      'Step 1 of 2: tap the first table to merge';

  @override
  String tablesMergeStepSecond(String from) {
    return 'Step 2 of 2: tap the table to merge $from with';
  }

  @override
  String tablesMergeReady(String from, String to) {
    return 'Ready: $from joins $to on one bill';
  }

  @override
  String tablesMergeConfirm(String from, String to) {
    return 'Merge $from and $to';
  }

  @override
  String tablesMergeDone(String from, String to) {
    return '$from merged into $to';
  }

  @override
  String tablesMergeDiscounts(String from, String to) {
    return 'Remove the bill discount from $from or $to first.';
  }

  @override
  String tablesMergeSameDiscount(String from, String to) {
    return '$from and $to have the same discount. Remove it from one first.';
  }

  @override
  String get tablesMoveMergeChanged => 'The tables changed, pick them again';

  @override
  String tablesUndoPick(String table) {
    return 'Undo $table';
  }

  @override
  String get floorEditorApprove => 'Approve floor plan edit';

  @override
  String get floorEditorAreas => 'Areas';

  @override
  String get floorEditorAddArea => 'Area';

  @override
  String get floorEditorUndo => 'Undo';

  @override
  String get floorEditorDiscard => 'Discard';

  @override
  String get floorEditorSave => 'Save layout';

  @override
  String get floorEditorTool => 'Tool';

  @override
  String get floorEditorSelect => 'Select';

  @override
  String get floorEditorHand => 'Hand';

  @override
  String get floorEditorAddTable => 'Add table';

  @override
  String get floorEditorSquare => 'Square';

  @override
  String get floorEditorCircle => 'Circle';

  @override
  String get floorEditorLong => 'Long';

  @override
  String floorEditorAddShape(String shape) {
    return 'Add a $shape table';
  }

  @override
  String get floorEditorNoneTitle => 'No table selected';

  @override
  String get floorEditorNoneSelect =>
      'Tap a table to edit it, or drag across the floor to pick several.';

  @override
  String get floorEditorNoneHand => 'Tap a table to edit it.';

  @override
  String get floorEditorSelectedOne => 'Selected table';

  @override
  String get floorEditorSelectedMany => 'Selected tables';

  @override
  String get floorEditorDoneOne => 'Done with this table';

  @override
  String get floorEditorDoneMany => 'Done with these tables';

  @override
  String get floorEditorName => 'Table name';

  @override
  String get floorEditorSeats => 'Seats';

  @override
  String get floorEditorSeat => 'seat';

  @override
  String get floorEditorShape => 'Shape';

  @override
  String get floorEditorRotate => 'Rotate 90 degrees';

  @override
  String get floorEditorDuplicate => 'Duplicate';

  @override
  String get floorEditorDelete => 'Delete';

  @override
  String floorEditorNamesMore(String names, int count) {
    return '$names and $count more';
  }

  @override
  String get floorEditorDragTogether => 'Drag one to move them together.';

  @override
  String get floorEditorOccupied => 'Occupied';

  @override
  String floorEditorToastAdded(String name) {
    return '$name added';
  }

  @override
  String get floorEditorToastNoRoom =>
      'No room left here. Move or delete a table first';

  @override
  String get floorEditorToastNoArea => 'Add an area first, then its tables';

  @override
  String get floorEditorToastDropOverlaps =>
      'Tables can\'t overlap. Drop it on a clear spot';

  @override
  String floorEditorToastOverlapsOne(String name) {
    return '$name would overlap another table';
  }

  @override
  String get floorEditorToastOverlapsMany =>
      'Those tables would overlap another table';

  @override
  String floorEditorToastLocked(String name) {
    return '$name is occupied. Edit it once it is free';
  }

  @override
  String floorEditorToastDuplicated(String from, String to) {
    return '$from duplicated as $to';
  }

  @override
  String floorEditorToastDuplicatedMany(int count) {
    return '$count tables duplicated';
  }

  @override
  String floorEditorToastDeleted(String name) {
    return '$name deleted';
  }

  @override
  String floorEditorToastDeletedMany(int count) {
    return '$count tables deleted';
  }

  @override
  String get floorEditorToastNoShapeRoom => 'No room for that shape here';

  @override
  String floorEditorToastNoTurnRoom(String name) {
    return 'No room to turn $name here';
  }

  @override
  String get floorEditorToastNameInvalid =>
      'A table name is 1 to 4 letters or numbers';

  @override
  String floorEditorToastNameTaken(String name) {
    return '$name is already a table name';
  }

  @override
  String floorEditorToastSavedNameReused(String table, String name) {
    return '$table can\'t be deleted while another table has its old name, $name';
  }

  @override
  String get floorEditorToastNothingToUndo => 'Nothing to undo';

  @override
  String get floorEditorAddAreaTitle => 'Add area';

  @override
  String get floorEditorAreaNameLabel => 'Area name';

  @override
  String get floorEditorAreaNameHint => 'Your area name';

  @override
  String get floorEditorAddAreaConfirm => 'Add area';

  @override
  String floorEditorAreaNameTaken(String name) {
    return '$name is already an area name';
  }

  @override
  String floorEditorAreasFull(int count) {
    return 'A floor plan can have up to $count areas';
  }

  @override
  String get floorEditorSaving => 'Saving…';

  @override
  String get floorEditorSaved => 'Floor plan saved';

  @override
  String get floorEditorDiscarded => 'Floor plan changes discarded';

  @override
  String get floorEditorSaveApprovalWhat => 'Save the floor plan';

  @override
  String get floorEditorSaveOffline =>
      'Saving the floor plan needs a connection.';

  @override
  String get floorEditorSaveChanged =>
      'The floor plan changed in Back Office. Your changes were not saved.';

  @override
  String floorEditorSaveTablesInUse(int count, String tables) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other:
          '$tables have open orders. Keep the tables, or move their orders first.',
      one:
          '$tables has an open order. Keep the table, or move its order first.',
    );
    return '$_temp0';
  }

  @override
  String get floorEditorSaveNotAllowed =>
      'A manager needs to approve saving the floor plan.';

  @override
  String floorEditorSaveNamesRefused(int count, String names) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other:
          'The floor plan wasn\'t saved: the table names $names can\'t be used. Rename them and save again.',
      one:
          'The floor plan wasn\'t saved: the table name $names can\'t be used. Rename it and save again.',
    );
    return '$_temp0';
  }

  @override
  String get floorEditorSaveInvalid =>
      'The floor plan wasn\'t saved: a name or a place isn\'t allowed. Check the tables and save again.';

  @override
  String get floorEditorSaveFailed =>
      'The floor plan wasn\'t saved. Try again.';

  @override
  String get splitEqually => 'Equally';

  @override
  String get splitByItem => 'By item';

  @override
  String get splitByAmount => 'By amount';

  @override
  String get splitFullBill => 'Back to full bill';

  @override
  String get splitOneItem =>
      'Only one item on this bill. Split it equally or by amount';

  @override
  String get splitGuests => 'Guests';

  @override
  String splitGuest(int n) {
    return 'Guest $n';
  }

  @override
  String splitCheck(int n) {
    return 'Check $n';
  }

  @override
  String splitTagGuests(int n) {
    return 'Split, $n guests';
  }

  @override
  String splitTagChecks(int n) {
    return 'Split, $n checks';
  }

  @override
  String get splitTagAmount => 'Split by amount';

  @override
  String get splitTagItem => 'Split by item';

  @override
  String get splitContinue => 'Continue to pay';

  @override
  String splitContinueGuests(int n) {
    return 'Continue to pay ($n guests)';
  }

  @override
  String splitContinueAmount(String amount) {
    return 'Continue to pay ($amount)';
  }

  @override
  String get splitRemaining => 'Remaining';

  @override
  String get splitPayRemaining => 'Pay remaining';

  @override
  String get splitTheRest => 'The rest';

  @override
  String get splitEnterAmount => 'Enter an amount first';

  @override
  String splitOverLeft(String amount, String left) {
    return '$amount is more than the $left left';
  }

  @override
  String splitTooSmall(String amount, int n) {
    return '$amount is too small to split between $n guests';
  }

  @override
  String get splitChange => 'Change split';

  @override
  String splitCashDueRounded(String part) {
    return '$part, cash due (rounded)';
  }

  @override
  String splitCashDue(String part) {
    return '$part, cash due';
  }

  @override
  String splitPartPaidTitle(String part) {
    return '$part paid';
  }

  @override
  String splitContinueTo(String part) {
    return 'Continue to $part';
  }

  @override
  String get splitPrinted => 'Printed';

  @override
  String get splitEmailed => 'Emailed';

  @override
  String get splitQrShown => 'QR shown';

  @override
  String splitPartPaid(String part, String amount) {
    return '$part paid, $amount';
  }

  @override
  String splitPartNow(String part, String amount) {
    return '$part, paying now, $amount';
  }

  @override
  String splitPartDue(String part, String amount) {
    return '$part, $amount';
  }

  @override
  String splitPayPartNow(String part, String amount) {
    return 'Pay $part now, $amount';
  }

  @override
  String get splitPartChanged =>
      'That part changed. Check the amount and try again.';

  @override
  String get splitRemoved =>
      'The order changed, so the split was removed. Split again if needed.';

  @override
  String get splitSettled => 'Everything is paid';

  @override
  String get splitSettledHint => 'Complete the order to finish.';

  @override
  String get splitComplete => 'Complete order';

  @override
  String get splitNotOnCheck => 'Not on a check';

  @override
  String splitItems(int n) {
    String _temp0 = intl.Intl.pluralLogic(
      n,
      locale: localeName,
      other: '$n items',
      one: '1 item',
    );
    return '$_temp0';
  }

  @override
  String get splitAllOnChecks => 'Every item is on a check';

  @override
  String splitSelected(int n) {
    return '$n selected';
  }

  @override
  String get splitNoneSelected => 'None selected';

  @override
  String get splitShare => 'Share between checks';

  @override
  String get splitHint => 'Tick items on the bill, then move them to a check';

  @override
  String get splitBillAmount => 'Bill';

  @override
  String get splitAddCheck => 'Add check';

  @override
  String splitRemoveCheck(int n) {
    return 'Remove Check $n';
  }

  @override
  String splitCheckMeta(String items) {
    return '$items, with SC & SST';
  }

  @override
  String splitCheckMetaSst(String items) {
    return '$items, with SST';
  }

  @override
  String splitCheckMetaCharge(String items) {
    return '$items, with SC';
  }

  @override
  String splitMoveHere(int n) {
    return 'Move $n here';
  }

  @override
  String splitMoveHereLabel(int n, String check) {
    return 'Move $n here, $check';
  }

  @override
  String splitTakeOff(String item, int n) {
    return 'Take $item off Check $n';
  }

  @override
  String get splitNoItems => 'No items yet';

  @override
  String get splitFree => 'Free';

  @override
  String splitItemsLeft(int n) {
    return 'Put every item on a check first ($n left)';
  }

  @override
  String get splitTwoChecks => 'Use 2 checks or more';

  @override
  String splitNothingToPay(int n) {
    return 'Check $n has nothing to pay. Add an item with a price to it.';
  }

  @override
  String splitCheckFull(int n, int max) {
    return 'Check $n has more than $max different items. Move some to another check.';
  }

  @override
  String splitTooFine(String item) {
    return '$item is shared in too many different ways. Share fewer of it.';
  }

  @override
  String splitContinueChecks(int n) {
    return 'Continue to pay ($n checks)';
  }

  @override
  String splitDone(int n) {
    return 'Split into $n checks';
  }

  @override
  String splitShareSubtitle(String items, String amount) {
    return '$items, $amount';
  }

  @override
  String get splitEachPays => 'Each check pays';

  @override
  String get splitPickChecks => 'Pick 2 or more checks';

  @override
  String get splitShareDone => 'Share';

  @override
  String get splitDiscardTitle => 'Discard these checks?';

  @override
  String get splitDiscardBody => 'The bill goes back to one payment.';

  @override
  String get splitKeepEditing => 'Keep editing';

  @override
  String get splitDiscard => 'Discard';

  @override
  String splitCheckTotal(int n) {
    return 'Check $n total';
  }

  @override
  String get splitDiscountsShare => 'Discounts share';

  @override
  String paidSubtitleChecks(String subtitle, int n) {
    return '$subtitle, $n checks';
  }

  @override
  String get splitMethod => 'Method';

  @override
  String get splitPaid => 'Paid';

  @override
  String get splitRounding => 'Rounding';

  @override
  String get splitChangeGiven => 'Change';

  @override
  String get splitRefund => 'Refund payment';

  @override
  String get splitRefundApprove => 'Approve refund';

  @override
  String splitRefundWhat(int n, String method, String amount) {
    return 'Refund payment $n, $method $amount';
  }

  @override
  String splitRefundDone(String amount) {
    return 'Payment refunded, $amount left to pay';
  }

  @override
  String get splitRefundGone => 'That payment was already refunded.';

  @override
  String get splitPayRest => 'Pay rest as one';

  @override
  String get splitBackToGuests => 'Back to guests';

  @override
  String get paidCopyPerPayer => 'Copy per payer';

  @override
  String paidCopiesPrinted(int n) {
    return 'Printed a receipt copy for each payer ($n)';
  }

  @override
  String get memberFind => 'Find member';

  @override
  String get memberFindSubtitle => 'Enter the customer\'s mobile number';

  @override
  String get memberMobile => 'Mobile number';

  @override
  String get memberFinding => 'Finding…';

  @override
  String get memberLink => 'Link member';

  @override
  String get memberCreate => 'Create and link member';

  @override
  String get memberRemove => 'Remove member';

  @override
  String get memberSwitch => 'Switch';

  @override
  String get memberTryAgain => 'Try again';

  @override
  String get memberSaveNumber => 'Save number';

  @override
  String get memberTooShort => 'Enter the full mobile number';

  @override
  String get memberNotMobile => 'That isn\'t a Malaysian mobile number';

  @override
  String get memberNotFound => 'No member found';

  @override
  String get memberNotFoundHint => 'Create one to earn points';

  @override
  String get memberUnavailable => 'Can\'t look up members now';

  @override
  String get memberUnavailableHint => 'Save the number to link it later';

  @override
  String get memberTooMany => 'Too many searches. Wait a moment.';

  @override
  String get memberOnOrder => 'Linked to this order';

  @override
  String get memberBack => 'Back';

  @override
  String get memberNew => 'New member';

  @override
  String get memberNewSubtitle => 'Name and email are optional';

  @override
  String get memberSaveSubtitle => 'The member is added once the order is paid';

  @override
  String get memberSaveToOrder => 'Save to order';

  @override
  String get memberFirstName => 'First name';

  @override
  String get memberEmail => 'Email';

  @override
  String get memberEmailRefused => 'Enter a full email address';

  @override
  String get memberSms => 'SMS';

  @override
  String get memberWhatsapp => 'WhatsApp';

  @override
  String get memberNotice =>
      'We use this number for offers and news. The customer can opt out at any time.';

  @override
  String get memberUnnamed => 'Member';

  @override
  String get memberLinked => 'Member linked';

  @override
  String get memberNumberSaved => 'Number saved';

  @override
  String get memberAddedOncePaid => 'Added once paid';

  @override
  String get memberChange => 'Change';

  @override
  String memberPoints(String points, String name) {
    return '$points $name';
  }

  @override
  String memberNameTier(String name, String tier) {
    return '$name ($tier)';
  }

  @override
  String memberCheckout(String order, String member) {
    return '$order, $member';
  }

  @override
  String memberNumberPoints(String number, String points) {
    return '$number, $points';
  }

  @override
  String memberAdded(String name) {
    return '$name added';
  }

  @override
  String memberAddedTier(String name, String tier) {
    return '$name added ($tier)';
  }

  @override
  String get memberAlready => 'Already a member, now linked';

  @override
  String get memberNumberSavedToast => 'Number saved on the order';

  @override
  String get memberRemoved => 'Member removed';

  @override
  String get memberNotOffered => 'Members aren\'t available here';

  @override
  String get availabilityTitle => 'Item availability';

  @override
  String availabilitySubtitle(String outlet) {
    return '$outlet, changes update right away';
  }

  @override
  String get availabilityCategory => 'Category';

  @override
  String get availabilitySearch => 'Search items';

  @override
  String get availabilityBackOffice =>
      'Manage GrabFood and Foodpanda stock in Back Office.';

  @override
  String get availabilityNeedsConnection =>
      'Changing availability needs a connection.';

  @override
  String get availabilityRefresh => 'Refresh menu';

  @override
  String get availabilityDone => 'Done';

  @override
  String get availabilityItem => 'Item';

  @override
  String get availabilityChannelPos => 'POS';

  @override
  String get availabilityChannelKiosk => 'Kiosk';

  @override
  String get availabilityChannelMiniProgram => 'Mini Program';

  @override
  String get availabilityChannelMobileApp => 'Mobile App';

  @override
  String get availabilityAllChannels =>
      'POS, Kiosk, Mini Program and Mobile App';

  @override
  String availabilitySwitch(String item, String channel) {
    return '$item on $channel';
  }

  @override
  String get availabilityMarkSoldOut => 'Mark sold out';

  @override
  String get availabilityMarkAvailable => 'Mark available';

  @override
  String availabilitySoldOutOn(String item, String channels) {
    return '$item sold out on $channels';
  }

  @override
  String availabilityAvailableOn(String item, String channels) {
    return '$item available on $channels';
  }

  @override
  String availabilityMenuUpdated(int count, int changes) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count items',
      one: '1 item',
    );
    String _temp1 = intl.Intl.pluralLogic(
      changes,
      locale: localeName,
      other: '$changes changes',
      one: '1 change',
    );
    return 'Menu updated ($_temp0, $_temp1)';
  }

  @override
  String get availabilityFailed => 'That change wasn\'t made. Try again.';

  @override
  String get availabilityOffline =>
      'No connection. Check the item once you\'re back online.';

  @override
  String get availabilityNoneSoldOut => 'Nothing is sold out';

  @override
  String get availabilityNoneSoldOutBody =>
      'Items marked sold out on any channel show here.';

  @override
  String get availabilityNoItems => 'No items in this category';

  @override
  String get availabilityNoItemsBody =>
      'Pick All categories to see every item.';

  @override
  String get availabilityShowAll => 'Show all';

  @override
  String get trainingOnToast => 'Training mode on';

  @override
  String get trainingOffToast => 'Training mode off';

  @override
  String get trainingClearedToast => 'Practice orders cleared';

  @override
  String get trainingEndTitle => 'End training';

  @override
  String trainingEndWho(String counter) {
    return 'Who is ending training on $counter?';
  }

  @override
  String get trainingEndButton => 'End training';

  @override
  String get trainingEndedTitle => 'Training mode has ended';

  @override
  String get trainingEndedBody => 'Orders from now on are real sales.';

  @override
  String get trainingResumedTitle => 'Training mode is still on';

  @override
  String get trainingResumedBody =>
      'It couldn\'t be ended. Ask someone else to end training before you sell.';

  @override
  String get trainingOk => 'OK';

  @override
  String get trainingPaidTag => 'Training mode (nothing charged)';

  @override
  String get trainingPaidOff =>
      'Receipts by email or QR and tax invoices are off in training';

  @override
  String get trainingPractice => 'Practice orders';

  @override
  String trainingPracticeCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count on this counter, kept 30 days',
      one: '1 on this counter, kept 30 days',
    );
    return '$_temp0';
  }

  @override
  String get trainingClear => 'Clear';

  @override
  String trainingClearWhat(int count, String counter) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Clear $count practice orders on $counter.',
      one: 'Clear 1 practice order on $counter.',
    );
    return '$_temp0';
  }

  @override
  String get trainingApproveClear => 'Approve clearing';

  @override
  String get trainingRefundNote => 'Practice refund. No money goes back.';

  @override
  String get trainingLast30Days => 'Last 30 days';

  @override
  String get trainingNotFinished => 'Not finished';

  @override
  String get trainingHistoryNone => 'No practice orders yet';

  @override
  String get trainingHistoryHint =>
      'Practice orders show here as they are paid.';

  @override
  String get trainingClearHint =>
      'Clear the filters to see every practice order.';

  @override
  String get trainingJustEnded => 'Training has just ended. Try again.';

  @override
  String get trainingOpenDayFirst => 'Open today\'s business day first.';

  @override
  String get taxInvoiceTitle => 'Full tax invoice';

  @override
  String taxInvoiceOrder(String number, String amount) {
    return 'Order $number ($amount)';
  }

  @override
  String taxInvoiceOrderWhole(String number, String amount) {
    return 'Order $number ($amount), the whole bill';
  }

  @override
  String get taxInvoiceName => 'Company or name';

  @override
  String get taxInvoiceNameHint => 'e.g. Your Company Sdn Bhd';

  @override
  String get taxInvoiceNameMissing => 'Enter the name';

  @override
  String get taxInvoiceIdType => 'Registration type';

  @override
  String get taxInvoiceTypeBusiness => 'Business';

  @override
  String get taxInvoiceTypeMyKad => 'MyKad';

  @override
  String get taxInvoiceTypePassport => 'Passport';

  @override
  String get taxInvoiceTypeMyTentera => 'MyTentera';

  @override
  String get taxInvoiceNumberBusiness => 'Registration number';

  @override
  String get taxInvoiceNumberMyKad => 'MyKad number';

  @override
  String get taxInvoiceNumberPassport => 'Passport number';

  @override
  String get taxInvoiceNumberMyTentera => 'MyTentera number';

  @override
  String get taxInvoiceNumberBusinessHint => 'e.g. 201901023456';

  @override
  String get taxInvoiceNumberMyKadHint => 'e.g. 900101145678';

  @override
  String get taxInvoiceNumberPassportHint => 'e.g. A12345678';

  @override
  String get taxInvoiceNumberMyTenteraHint => 'e.g. 1234567';

  @override
  String get taxInvoiceNumberMissing => 'Enter the number';

  @override
  String get taxInvoiceMyKadDigits => 'A MyKad number has 12 digits';

  @override
  String get taxInvoiceTin => 'Tax ID (TIN)';

  @override
  String get taxInvoiceTinHint => 'e.g. C20880012345';

  @override
  String get taxInvoiceTinWrong => 'One or two letters, then 8 to 12 digits';

  @override
  String get taxInvoiceSst => 'SST number (optional)';

  @override
  String get taxInvoiceSstHint => 'e.g. W10-1808-32000001';

  @override
  String get taxInvoiceTooLong => 'Too long';

  @override
  String get taxInvoicePhone => 'Phone';

  @override
  String get taxInvoicePhoneHint => 'e.g. 03-2282 3456';

  @override
  String get taxInvoicePhoneWrong => 'Enter a full phone number';

  @override
  String get taxInvoiceEmail => 'Email (optional)';

  @override
  String get taxInvoiceEmailHint => 'e.g. you@yourcompany.com';

  @override
  String get taxInvoiceEmailWrong => 'Enter a full email address';

  @override
  String get taxInvoiceAddress => 'Address';

  @override
  String get taxInvoiceAddressHint => 'e.g. 12 Jalan Ampang';

  @override
  String get taxInvoiceAddressMissing => 'Enter the address';

  @override
  String get taxInvoiceAddress2 => 'Address line 2 (optional)';

  @override
  String get taxInvoiceAddress2Hint => 'e.g. Level 3, Menara ABC';

  @override
  String get taxInvoicePostcode => 'Postcode';

  @override
  String get taxInvoicePostcodeHint => 'e.g. 50450';

  @override
  String get taxInvoicePostcodeWrong => 'Enter the 5-digit postcode';

  @override
  String get taxInvoiceCity => 'City';

  @override
  String get taxInvoiceCityHint => 'e.g. Kuala Lumpur';

  @override
  String get taxInvoiceCityMissing => 'Enter the city';

  @override
  String get taxInvoiceState => 'State';

  @override
  String get taxInvoiceStateChoose => 'Choose the state';

  @override
  String get taxInvoiceNoEmail =>
      'Without an email, the customer gets it only by scanning the code.';

  @override
  String get taxInvoiceFootLine => 'Sent to MyInvois once a manager approves';

  @override
  String get taxInvoiceIssue => 'Issue tax invoice';

  @override
  String taxInvoiceApprovalWhat(String number) {
    return 'Full tax invoice for Order $number';
  }

  @override
  String get taxInvoiceApprove => 'Approve tax invoice';

  @override
  String get taxInvoiceRequested => 'Tax invoice requested';

  @override
  String get taxInvoiceRequestedUnpaid =>
      'Tax invoice requested. It is issued once the order is paid.';

  @override
  String get taxInvoiceRequestedOffline =>
      'Tax invoice requested. Its number comes when this tablet is back online.';

  @override
  String taxInvoiceIssuedToast(String invoice) {
    return 'Tax invoice $invoice issued';
  }

  @override
  String taxInvoiceNotIssuedToast(String number) {
    return 'Order $number: tax invoice not issued';
  }

  @override
  String taxInvoiceInvalidToast(String number) {
    return 'Order $number: LHDN refused the tax invoice';
  }

  @override
  String taxInvoiceNotSentToast(String number) {
    return 'Order $number: tax invoice not sent';
  }

  @override
  String get taxInvoiceSheetTitle => 'Tax invoice';

  @override
  String get taxInvoiceStageRequested => 'Requested';

  @override
  String get taxInvoiceWaitingConnection => 'Waiting for the connection';

  @override
  String get taxInvoiceWaitingNumber => 'Waiting for its number';

  @override
  String get taxInvoiceUnpaid => 'Issued once the order is paid';

  @override
  String get taxInvoiceIssued => 'Issued';

  @override
  String get taxInvoiceChecking => 'LHDN is checking it';

  @override
  String get taxInvoiceStuck =>
      'Not with LHDN yet. Ask a manager to check it in the Back Office.';

  @override
  String get taxInvoiceValid => 'Valid';

  @override
  String get taxInvoiceInvalid => 'LHDN refused it';

  @override
  String taxInvoiceErrorCodes(String codes) {
    return 'LHDN\'s codes: $codes';
  }

  @override
  String get taxInvoiceCorrect => 'A manager corrects it in the Back Office';

  @override
  String get taxInvoiceNotIssued => 'Not issued';

  @override
  String get taxInvoiceCancelled => 'Cancelled';

  @override
  String get taxInvoiceCredited => 'Credited';

  @override
  String get taxInvoiceNotSent => 'Not sent';

  @override
  String get taxInvoiceAskAgain => 'Ask again';

  @override
  String get taxInvoiceCustomerScans => 'Customer scans to open their invoice';

  @override
  String get taxInvoiceLhdnScan => 'Scan to check it with LHDN';

  @override
  String get taxInvoiceRefundNote => 'Refund note';

  @override
  String get taxInvoiceCreditNote => 'Credit note';

  @override
  String get taxInvoiceReasonConsolidated =>
      'This sale is already in the month\'s e-invoice.';

  @override
  String get taxInvoiceReasonGeneralPublic =>
      'This sale already has a general e-invoice.';

  @override
  String get taxInvoiceReasonExists => 'This order already has a tax invoice.';

  @override
  String get taxInvoiceReasonCancelled => 'The order was cancelled.';

  @override
  String get taxInvoiceReasonNotOffered =>
      'This outlet doesn\'t issue tax invoices.';

  @override
  String get taxInvoiceReasonNothingLeft => 'Nothing is left to invoice.';

  @override
  String get taxInvoiceReasonGeneral =>
      'The server didn\'t take it. Ask a manager to check it in the Back Office.';

  @override
  String get taxInvoiceOfferAbove =>
      'Above RM 10,000: offer a full tax invoice';

  @override
  String taxInvoiceMergeRefused(String from, String to) {
    return '$from has a tax invoice requested, so it can\'t be merged into $to.';
  }
}
