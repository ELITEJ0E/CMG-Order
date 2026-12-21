// ignore: unused_import
import 'package:intl/intl.dart' as intl;

import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Chinese (`zh`).
class AppLocalizationsZh extends AppLocalizations {
  AppLocalizationsZh([String locale = 'zh']) : super(locale);

  @override
  String get appTitle => 'Genie POS';

  @override
  String get navTables => '餐桌';

  @override
  String get navTakeaway => '外带';

  @override
  String get navOrders => '订单';

  @override
  String get navCashSetup => '现金与设置';

  @override
  String get navCashSetupShort => '设置';

  @override
  String get navLock => '锁定';

  @override
  String get navPages => '页面';

  @override
  String navOrdersBadge(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count 笔新订单',
    );
    return '$_temp0';
  }

  @override
  String get statusOnline => '在线';

  @override
  String get statusOffline => '离线';

  @override
  String statusOfflinePending(int count) {
    return '离线 ($count)';
  }

  @override
  String get statusConnecting => '连接中';

  @override
  String get bannerTraining => '培训模式：练习订单不计入销售，也不会打开钱箱';

  @override
  String bannerOffline(int pending, String time) {
    String _temp0 = intl.Intl.pluralLogic(
      pending,
      locale: localeName,
      other: '自 $time 起离线。现金收款和厨房打印仍可使用，另有 $pending 笔订单等待同步。',
      zero: '自 $time 起离线。现金收款和厨房打印仍可使用。',
    );
    return '$_temp0';
  }

  @override
  String bannerTrainingOffline(int pending, String time) {
    String _temp0 = intl.Intl.pluralLogic(
      pending,
      locale: localeName,
      other: '培训模式，自 $time 起离线。$pending 笔订单等待同步。',
      zero: '培训模式，自 $time 起离线。',
    );
    return '$_temp0';
  }

  @override
  String get bannerEndTraining => '结束培训';

  @override
  String get toastUndo => '撤销';

  @override
  String get dialogClose => '关闭';

  @override
  String get settingsCounterModes => '收银台与模式';

  @override
  String get settingsLanguage => '语言';

  @override
  String get settingsLayout => '布局';

  @override
  String get settingsLayoutTopBar => '顶部导航栏';

  @override
  String get settingsLayoutSideRail => '侧边导航栏';

  @override
  String get actionCancel => '取消';

  @override
  String get pinClear => '清除';

  @override
  String get pinDelete => '删除';

  @override
  String pinDotsLabel(int filled, int length) {
    return '已输入 $filled/$length 位';
  }

  @override
  String pinWrong(int triesLeft) {
    String _temp0 = intl.Intl.pluralLogic(
      triesLeft,
      locale: localeName,
      other: 'PIN 错误，还剩 $triesLeft 次',
    );
    return '$_temp0';
  }

  @override
  String get pinLocked => '尝试次数过多。请经理为您登录。';

  @override
  String get roleCashier => '收银员';

  @override
  String get roleKitchenCrew => '厨房员工';

  @override
  String get roleAssistantManager => '副经理';

  @override
  String get roleOutletManager => '门店经理';

  @override
  String get lockDayOpen => '营业日已开始';

  @override
  String lockDayStillOpen(String weekday) {
    return '$weekday 仍未关闭';
  }

  @override
  String get lockDayClosed => '营业日已结束';

  @override
  String lockNextDay(String day) {
    return '下一个营业日：$day';
  }

  @override
  String get lockKpiTables => '已占用餐桌';

  @override
  String get lockKpiOnline => '待处理线上订单';

  @override
  String get lockKpiKitchen => '厨房排队中';

  @override
  String get lockKpiStaff => '在班员工';

  @override
  String get lockKpiNone => '–';

  @override
  String get lockSwitch => '切换';

  @override
  String lockSwitchLabel(String name) {
    return '以 $name 登录。点按选择其他人。';
  }

  @override
  String get lockNoStaff => '此平板尚无员工。平板联网后会载入员工名单。';

  @override
  String lockPreviousDayTitle(String weekday) {
    return '$weekday 仍未关闭';
  }

  @override
  String lockPreviousDayBody(String day) {
    return '登录前请经理关闭 $day。';
  }

  @override
  String lockPreviousDayClose(String weekday) {
    return '关闭$weekday';
  }

  @override
  String get lockSummaryReport => '汇总报告';

  @override
  String get lockEndOfDay => '日结';

  @override
  String closeDayWhat(String day) {
    return '关闭 $day 的营业日，以便员工登录。';
  }

  @override
  String get approveEndOfDay => '批准日结';

  @override
  String openDayWhat(String day) {
    return '开始营业日（$day）';
  }

  @override
  String get approveAndOpen => '批准并开始';

  @override
  String dayOpenedToast(String day) {
    return '营业日已开始：$day';
  }

  @override
  String dayClosedBody(String day) {
    return '$day 已结束。开始下一个营业日以接单。';
  }

  @override
  String get dayClosedFirst => '尚无营业日。开始一个营业日以接单。';

  @override
  String dayClosedOpen(String day) {
    return '开始营业日（$day）';
  }

  @override
  String get approvalTitle => '经理审批';

  @override
  String get approvalReason => '原因';

  @override
  String get approvalRequired => '必填';

  @override
  String get approvalSelected => '已选择';

  @override
  String get approvalManagerPin => '经理 PIN';

  @override
  String get approvalApprove => '批准';

  @override
  String get approvalLocked => '尝试次数过多。请选择其他经理。';

  @override
  String get approvalNoManagers => '此平板的员工名单中无人可批准此操作。';

  @override
  String get approveTraining => '批准培训模式';

  @override
  String trainingWhat(String counter) {
    return '在 $counter 开启培训模式。';
  }

  @override
  String get staffMenuChangePin => '更改我的 PIN';

  @override
  String get staffMenuClock => '上班 / 下班打卡';

  @override
  String get changePinCurrent => '当前 PIN';

  @override
  String get changePinNew => '新 PIN';

  @override
  String get changePinConfirm => '确认新 PIN';

  @override
  String get changePinNote => '6 位数字。忘记的 PIN 可在后台重设。';

  @override
  String get changePinOffline => '更改 PIN 需要联网。';

  @override
  String get changePinMismatch => '与新 PIN 不一致。';

  @override
  String get changePinSave => '保存新 PIN';

  @override
  String get changePinDone => 'PIN 已更改';

  @override
  String changePinWrongCurrent(int triesLeft) {
    String _temp0 = intl.Intl.pluralLogic(
      triesLeft,
      locale: localeName,
      other: '当前 PIN 错误，还剩 $triesLeft 次',
      zero: '当前 PIN 错误。更改 PIN 已锁定几分钟。',
    );
    return '$_temp0';
  }

  @override
  String changePinLocked(int minutes) {
    String _temp0 = intl.Intl.pluralLogic(
      minutes,
      locale: localeName,
      other: 'PIN 错误次数过多。请在 $minutes 分钟后重试。',
    );
    return '$_temp0';
  }

  @override
  String get changePinNotChanged => '您的 PIN 未更改。请重试。';

  @override
  String get changePinNoAnswer => '服务器无响应。您的 PIN 可能已更改：联网后再试。';

  @override
  String changePinFailed(String code) {
    return '无法更改 PIN（$code）。';
  }

  @override
  String get pinRuleSixDigits => 'PIN 为 6 位数字。';

  @override
  String get pinRuleSameDigit => '请使用不同数字，不要重复同一数字。';

  @override
  String get pinRuleSequential => '不能是 123456 或 654321 这样的连续数字。';

  @override
  String get pairingBrandTitle => '设置此平板';

  @override
  String get pairingStep1 => '在后台打开“设备”。';

  @override
  String get pairingStep2 => '选择此平板的收银台并生成配对码。';

  @override
  String get pairingStep3 => '在此输入配对码。配对码仅可使用一次，有效 10 分钟。';

  @override
  String get pairingBrandFoot => '平板只需配对一次。如要换到其他收银台，请在后台撤销后重新配对。';

  @override
  String get pairingTitle => '配对此平板';

  @override
  String get pairingBody => '输入后台显示的 8 位配对码。';

  @override
  String get pairingHint => '8 个字符';

  @override
  String get pairingPair => '配对平板';

  @override
  String get pairingBusy => '正在配对…';

  @override
  String get pairingDoneTitle => '平板已配对';

  @override
  String pairingDoneBody(String counter, String outlet) {
    return '此平板为 $outlet 的 $counter。';
  }

  @override
  String get pairingContinue => '继续';

  @override
  String get pairingErrorInvalid => '配对码无效。配对码仅可使用一次，有效 10 分钟：请在后台重新生成。';

  @override
  String get pairingErrorCounterHasDevice => '该收银台已有平板。请先在后台（设备）撤销旧平板，再生成新配对码。';

  @override
  String get pairingErrorNotEntitled => '此商家未开通 Genie POS。请联系管理员。';

  @override
  String get pairingErrorTooMany => '尝试次数过多。请稍等一分钟后重试。';

  @override
  String get pairingErrorOffline => '无法连接 Genie。请检查平板的 Wi-Fi 后重试。';

  @override
  String pairingErrorOther(String code) {
    return '配对失败（$code）。请重试。';
  }

  @override
  String syncBackOnline(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '已恢复在线，已同步 $count 张订单',
    );
    return '$_temp0';
  }

  @override
  String get bannerSyncBlocked => '订单未在同步。经理可在“设备”中查看。';

  @override
  String get bannerUpdateRequired => '请更新应用。销售仍会同步。';

  @override
  String dayOpenFailed(String code) {
    return '无法开启营业日（$code）。';
  }

  @override
  String get settingsMenuSync => '菜单同步';

  @override
  String settingsMenuSynced(String time) {
    return '已同步 $time';
  }

  @override
  String get settingsMenuNotSynced => '尚未同步';

  @override
  String get settingsSyncNow => '立即同步';

  @override
  String get syncNeedsConnection => '同步需要网络连接。恢复在线后再试。';

  @override
  String get syncFailed => '同步失败，请重试。';

  @override
  String menuUpdated(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '菜单已更新（$count 个品项）',
    );
    return '$_temp0';
  }

  @override
  String get menuUpToDate => '菜单已是最新';

  @override
  String get pairingUnsentTitle => '订单未同步';

  @override
  String pairingUnsentBody(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '此平板被撤销前有 $count 张订单尚未同步。在同一门店配对会发送这些订单；使用其他门店的配对码会将其丢弃。',
    );
    return '$_temp0';
  }

  @override
  String get pairingUnsentContinue => '配对平板';

  @override
  String stepperLess(String item) {
    return '减少一份$item';
  }

  @override
  String stepperMore(String item) {
    return '增加一份$item';
  }

  @override
  String orderTitle(String number) {
    return '订单 $number';
  }

  @override
  String get orderTakeaway => '外带';

  @override
  String get orderDineIn => '堂食';

  @override
  String get orderMoreActions => '更多操作';

  @override
  String get orderAddMember => '添加会员';

  @override
  String get orderMemberHint => '积分与优惠券';

  @override
  String get orderMemberFind => '查找';

  @override
  String get orderAddNote => '添加订单备注';

  @override
  String get orderNewNotSent => '新增，未送出';

  @override
  String orderItems(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count 件',
    );
    return '$_temp0';
  }

  @override
  String get orderEmptyTitle => '单据为空';

  @override
  String get orderEmptyBody => '点按商品即可添加。';

  @override
  String orderTaxChip(String rate) {
    return '+SST $rate';
  }

  @override
  String get orderSubtotal => '小计';

  @override
  String orderTax(String rate) {
    return 'SST $rate';
  }

  @override
  String orderServiceCharge(String rate) {
    return '服务费 $rate';
  }

  @override
  String get orderHold => '挂单';

  @override
  String get orderPay => '付款';

  @override
  String orderPayTotal(String total) {
    return '付款 $total';
  }

  @override
  String orderPayLeft(String amount) {
    return '付余款 $amount';
  }

  @override
  String get orderItemsFixed => '此订单已付部分款项，不能更改餐点';

  @override
  String get orderSearchClear => '清除搜索';

  @override
  String get orderSearchResults => '搜索结果';

  @override
  String orderFound(int count) {
    return '找到 $count 项';
  }

  @override
  String orderNoMatchTitle(String query) {
    return '没有与“$query”相符的商品';
  }

  @override
  String get orderNoMatchBody => '请尝试其他名称，或清除搜索。';

  @override
  String get orderSoldOut => '已售罄';

  @override
  String orderDaypart(String name, String hours) {
    return '$name，$hours';
  }

  @override
  String orderSoldOutTry(String item, String other) {
    return '$item已售罄，可改选$other。';
  }

  @override
  String orderSoldOutAlone(String item) {
    return '$item已售罄。';
  }

  @override
  String orderServedDuring(String item, String name, String hours) {
    return '$item仅在$name供应（$hours）';
  }

  @override
  String orderItemAdded(String item, String price) {
    return '已添加$item（$price）';
  }

  @override
  String get orderItemUpdated => '商品已更新';

  @override
  String orderRefused(String code) {
    return '该更改未生效（$code）';
  }

  @override
  String orderGone(String number) {
    return '订单 $number 已不在此单据上';
  }

  @override
  String get orderNoMenu => '菜单尚未加载，平板联网后会自动加载。';

  @override
  String orderHeld(String number) {
    return '订单 $number 已挂单，可在 ⋯ 菜单的“挂单”中找到';
  }

  @override
  String orderResumed(String number) {
    return '订单 $number 已回到单据';
  }

  @override
  String get orderCancelled => '订单已取消并存入记录';

  @override
  String orderMenuHeld(int count) {
    return '挂单（$count）';
  }

  @override
  String get orderMenuClearNew => '清除新增商品';

  @override
  String get orderMenuCancel => '取消订单';

  @override
  String get heldTitle => '挂单';

  @override
  String heldSubtitle(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count 张挂单',
    );
    return '$_temp0';
  }

  @override
  String heldRow(int count, String number, String total) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '订单 $number，$count 件，$total',
    );
    return '$_temp0';
  }

  @override
  String heldAt(String time) {
    return '$time 挂单';
  }

  @override
  String get cancelTitle => '取消此订单？';

  @override
  String cancelBody(String number) {
    return '订单 $number 尚未付款，将记录为已取消。';
  }

  @override
  String get cancelReason => '原因';

  @override
  String get cancelRequired => '必选';

  @override
  String get cancelSelected => '已选择';

  @override
  String get cancelKeep => '保留订单';

  @override
  String clearTitle(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '清除 $count 件新增商品？',
    );
    return '$_temp0';
  }

  @override
  String get clearKeep => '保留';

  @override
  String get clearConfirm => '清除';

  @override
  String get noteTitle => '订单备注';

  @override
  String get noteSubtitle => '打印在整张订单的厨房单上';

  @override
  String get notePlaceholder => '例如：酱料分开装、过敏提醒';

  @override
  String get noteRemove => '删除备注';

  @override
  String get noteCancel => '取消';

  @override
  String get noteSave => '保存备注';

  @override
  String get noteSaved => '订单备注已保存';

  @override
  String get noteRemoved => '订单备注已删除';

  @override
  String get diningTitle => '用餐方式';

  @override
  String get diningSubtitle => '堂食会为此订单安排桌位。';

  @override
  String get itemNote => '商品备注';

  @override
  String get itemNotePlaceholder => '例如：酱料另放';

  @override
  String get itemSelected => '已选选项';

  @override
  String get itemIncluded => '已含';

  @override
  String get itemQuantity => '数量';

  @override
  String itemAdd(String price) {
    return '加入订单，$price';
  }

  @override
  String itemUpdate(String price) {
    return '更新商品，$price';
  }

  @override
  String itemRemove(String item) {
    return '移除$item';
  }

  @override
  String itemComplete(int count) {
    return '已完成 $count/$count';
  }

  @override
  String itemRequiredCount(int have, int count) {
    return '必选，$have/$count';
  }

  @override
  String itemOptionalCount(int have, int count) {
    return '可选，$have/$count';
  }

  @override
  String itemChooseMore(String group, int count) {
    return '$group：再选 $count 项';
  }

  @override
  String get itemNoOptions => '此商品没有选项';

  @override
  String itemEdit(String item) {
    return '编辑$item';
  }

  @override
  String orderItemRemoved(String item) {
    return '已移除$item';
  }

  @override
  String get orderSearchMenu => '搜索菜单';

  @override
  String get orderAllCategories => '全部分类';

  @override
  String checkoutOrderTitle(String number) {
    return '订单 $number';
  }

  @override
  String get checkoutTakeaway => '外带';

  @override
  String get checkoutBack => '返回订单';

  @override
  String get checkoutSplitBill => '分单';

  @override
  String get checkoutDiscounts => '折扣与优惠券';

  @override
  String get checkoutTaxInvoice => '税务发票';

  @override
  String get checkoutTotal => '总计';

  @override
  String get checkoutPaidSoFar => '已付';

  @override
  String get checkoutLeftToPay => '待付';

  @override
  String get checkoutTabCash => '现金';

  @override
  String get checkoutTabCard => '银行卡';

  @override
  String get checkoutTabDuitNow => 'DuitNow QR';

  @override
  String get checkoutTabEWallet => '电子钱包';

  @override
  String get checkoutTabOffline => '离线';

  @override
  String get checkoutCardNeedsNetwork => '刷卡机已离线。请用“离线”记录签购单。';

  @override
  String get checkoutDuitNowNeedsNetwork => 'DuitNow QR 需要网络连接';

  @override
  String get checkoutEWalletNeedsNetwork => '电子钱包需要网络连接';

  @override
  String get checkoutCashDueRounded => '应收现金（已凑整）';

  @override
  String get checkoutCashDue => '应收现金';

  @override
  String get checkoutBalance => '余额';

  @override
  String get checkoutChange => '找零';

  @override
  String get checkoutShortBy => '还差';

  @override
  String get checkoutReceived => '已收';

  @override
  String checkoutRounding(String amount) {
    return '凑整 $amount';
  }

  @override
  String get checkoutNoRounding => '无凑整';

  @override
  String get checkoutExact => '刚好';

  @override
  String get checkoutDeleteDigit => '删除';

  @override
  String get checkoutConfirmCash => '确认现金付款';

  @override
  String get checkoutEnterCash => '请先输入收到的现金';

  @override
  String checkoutCashShort(String due) {
    return '收到的现金至少应为 $due';
  }

  @override
  String get checkoutCardHint => '请在刷卡机上收款，然后在此记录。';

  @override
  String get checkoutDuitNowHint => '请在 DuitNow QR 立牌或应用上核对付款，然后在此记录。';

  @override
  String get checkoutEWalletHint => '请在电子钱包应用上核对付款，然后在此记录。';

  @override
  String get checkoutSlipDetails => '签购单信息';

  @override
  String get checkoutOptional => '选填';

  @override
  String get checkoutCardType => '卡类型';

  @override
  String get checkoutEWalletProvider => '电子钱包服务商';

  @override
  String get checkoutApprovalCode => '授权码';

  @override
  String get checkoutApprovalCodeHint => '例如 A10422';

  @override
  String get checkoutTraceNumber => '流水号';

  @override
  String get checkoutTraceNumberHint => '例如 000318';

  @override
  String get checkoutReference => '参考号';

  @override
  String get checkoutReferenceHint => '例如 2026113000418';

  @override
  String checkoutRecordCard(String amount) {
    return '记录银行卡付款（$amount）';
  }

  @override
  String checkoutRecordDuitNow(String amount) {
    return '记录 DuitNow QR 付款（$amount）';
  }

  @override
  String checkoutRecordEWallet(String amount) {
    return '记录电子钱包付款（$amount）';
  }

  @override
  String checkoutRecordOffline(String amount) {
    return '记录离线付款（$amount）';
  }

  @override
  String get checkoutOfflineCard => '离线银行卡';

  @override
  String get checkoutOfflineEWallet => '离线电子钱包';

  @override
  String get checkoutOfflineReason => '离线付款原因';

  @override
  String get checkoutRequired => '必填';

  @override
  String get checkoutSelected => '已选';

  @override
  String get checkoutPickReason => '请选择原因';

  @override
  String get checkoutEnterApprovalCode => '请输入授权码';

  @override
  String get checkoutEnterReference => '请输入参考号';

  @override
  String get discountNoMember => '无会员';

  @override
  String get discountFindMemberHint => '查找会员以使用积分和优惠券';

  @override
  String get discountFindMember => '查找会员';

  @override
  String get discountTab => '折扣';

  @override
  String get discountPartnerTab => '合作伙伴';

  @override
  String get discountPartnerNotYet => '此收银台暂不支持合作伙伴礼券';

  @override
  String get discountBillHeading => '整单折扣';

  @override
  String get discountBillNote => '每单限一次，请在柜台核对证件';

  @override
  String get discountItemHeading => '单品折扣';

  @override
  String discountPercentOff(String percent) {
    return '整单减 $percent';
  }

  @override
  String discountPercentOffMax(String percent, String cap) {
    return '整单减 $percent，最多 $cap';
  }

  @override
  String discountAmountOff(String amount) {
    return '整单减 $amount';
  }

  @override
  String discountNeedsApproval(String terms) {
    return '$terms，需经理批准';
  }

  @override
  String discountOnlyOn(String days) {
    return '仅限$days';
  }

  @override
  String discountDaysAnd(String list, String last) {
    return '$list和$last';
  }

  @override
  String get discountMondays => '周一';

  @override
  String get discountTuesdays => '周二';

  @override
  String get discountWednesdays => '周三';

  @override
  String get discountThursdays => '周四';

  @override
  String get discountFridays => '周五';

  @override
  String get discountSaturdays => '周六';

  @override
  String get discountSundays => '周日';

  @override
  String discountNeedsItem(String category) {
    return '订单中需有$category类商品';
  }

  @override
  String get discountApply => '使用';

  @override
  String get discountRemove => '移除';

  @override
  String get discountLocked => '不可用';

  @override
  String discountRemoveNamed(String name) {
    return '移除$name';
  }

  @override
  String get discountTotalSavings => '共节省';

  @override
  String get discountMemberHelp => '会员优惠券和积分需先在订单上添加会员';

  @override
  String get discountDone => '完成';

  @override
  String get discountFixed => '收款后账单不可更改';

  @override
  String discountApprovalWhat(String name, String number) {
    return '订单 $number 的$name';
  }

  @override
  String get discountApprove => '批准折扣';

  @override
  String get paidTitle => '付款完成';

  @override
  String paidSubtitle(String number) {
    return '订单 $number，外带';
  }

  @override
  String get paidAmount => '已付金额';

  @override
  String get paidChangeDue => '应找零';

  @override
  String get paidMethod => '付款方式';

  @override
  String get paidReceived => '已收';

  @override
  String paidPaymentNumber(int n) {
    return '第 $n 笔付款';
  }

  @override
  String get paidMethodCash => '现金';

  @override
  String get paidMethodCard => '银行卡';

  @override
  String paidMethodCardOf(String provider) {
    return '银行卡 · $provider';
  }

  @override
  String get paidMethodDuitNow => 'DuitNow QR';

  @override
  String get paidMethodEWallet => '电子钱包';

  @override
  String paidMethodEWalletOf(String provider) {
    return '电子钱包 · $provider';
  }

  @override
  String get paidMethodOfflineCard => '离线银行卡';

  @override
  String get paidMethodOfflineEWallet => '离线电子钱包';

  @override
  String paidPaymentLine(String method, String amount) {
    return '$method $amount';
  }

  @override
  String paidPaymentLineChange(String method, String amount, String change) {
    return '$method $amount，找零 $change';
  }

  @override
  String get paidReceipt => '收据';

  @override
  String get paidPrint => '打印';

  @override
  String get paidEmail => '电子邮件';

  @override
  String get paidQr => '二维码电子收据';

  @override
  String get paidTaxInvoice => '税务发票';

  @override
  String get paidNoReceipt => '不要收据';

  @override
  String paidFinished(String said, String number) {
    return '$said。订单 $number 已就绪';
  }

  @override
  String get paidSaidPrinted => '收据已打印';

  @override
  String get paidSaidEmailed => '收据已发送';

  @override
  String get paidSaidQr => '电子收据码已扫描';

  @override
  String get paidSaidNone => '不要收据';

  @override
  String get receiptEmailTitle => '发送电子收据';

  @override
  String get receiptEmailSubtitle => '正式 PDF 电子收据';

  @override
  String get receiptEmailLabel => '顾客邮箱';

  @override
  String get receiptEmailHint => '例如 you@yourcompany.com';

  @override
  String get receiptEmailNote => '仅用于发送此收据，我们不会发送营销邮件。';

  @override
  String get receiptEmailHelp => '请输入电子邮箱以发送';

  @override
  String get receiptEmailSend => '发送收据';

  @override
  String get receiptQrTitle => '二维码电子收据';

  @override
  String get receiptQrSubtitle => '顾客扫码下载 PDF 电子收据';

  @override
  String get receiptQrDone => '完成';

  @override
  String get cashSetupGroupCash => '现金管理';

  @override
  String get cashSetupGroupManager => '经理设置';

  @override
  String get cashSetupDrawer => '当前钱箱';

  @override
  String get cashSetupHistory => '钱箱记录';

  @override
  String get cashSetupEndOfDay => '日结';

  @override
  String get cashSetupDevices => '设备';

  @override
  String get cashSetupSections => '现金与设置分区';

  @override
  String cashSetupBadgeOpen(int count) {
    return '$count 项未完成';
  }

  @override
  String get cashSetupBadgeClosed => '已结束';

  @override
  String cashSetupBadgeIssues(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count 个问题',
    );
    return '$_temp0';
  }

  @override
  String get drawerPillOpen => '钱箱已开';

  @override
  String get drawerPillClosed => '钱箱已关';

  @override
  String drawerSubtitleOpened(String counter, String time, String name) {
    return '$counter，$name 于 $time 开启';
  }

  @override
  String drawerSubtitleOpenedAt(String counter, String time) {
    return '$counter，于 $time 开启';
  }

  @override
  String drawerSubtitleDayClosed(String counter) {
    return '$counter，营业日已结束';
  }

  @override
  String get drawerOpeningFloat => '备用金';

  @override
  String get drawerCashSales => '现金销售';

  @override
  String get drawerCashRefunds => '现金退款';

  @override
  String get drawerCashPickups => '现金提取';

  @override
  String drawerCashPickupsOne(String time, String name) {
    return '现金提取（$time，$name）';
  }

  @override
  String drawerCashPickupsOneAt(String time) {
    return '现金提取（$time）';
  }

  @override
  String drawerCashPickupsSeveral(int count) {
    return '现金提取（$count）';
  }

  @override
  String get drawerExpected => '钱箱应有金额';

  @override
  String get drawerAddFloat => '添加备用金';

  @override
  String get drawerCashPickup => '提取现金';

  @override
  String get drawerOpenDrawer => '打开钱箱';

  @override
  String get drawerCountClose => '清点并关闭钱箱';

  @override
  String drawerHistorySubtitle(String counter, String date) {
    return '$counter，$date';
  }

  @override
  String get drawerHistoryFloatAdded => '已添加备用金';

  @override
  String get drawerHistoryOpened => '钱箱已打开';

  @override
  String get drawerHistoryClosed => '钱箱已关闭';

  @override
  String get drawerHistoryNoChange => '无变动';

  @override
  String drawerHistoryLine(String time, String name) {
    return '$time，$name';
  }

  @override
  String drawerHistoryReason(String reason) {
    return '（$reason）';
  }

  @override
  String get drawerHistoryCountedExact => '（已清点，无差额）';

  @override
  String get drawerHistoryEmpty => '暂无钱箱记录。';

  @override
  String drawerDialogInDrawer(String counter, String amount) {
    return '$counter，钱箱内 $amount';
  }

  @override
  String drawerDialogNoDrawer(String counter) {
    return '$counter，钱箱未开启';
  }

  @override
  String get drawerReason => '原因';

  @override
  String get drawerNoReasons => 'Back Office 尚未设置原因。';

  @override
  String get drawerAmount => '金额';

  @override
  String get drawerCountedCash => '清点现金';

  @override
  String drawerLeaves(String amount) {
    return '钱箱内将剩 $amount。';
  }

  @override
  String drawerPickupTooMuch(String amount) {
    return '超过钱箱内的 $amount';
  }

  @override
  String get drawerRecordPickup => '记录提取';

  @override
  String drawerRecordPickupAmount(String amount) {
    return '记录提取 $amount';
  }

  @override
  String drawerAddFloatAmount(String amount) {
    return '添加备用金 $amount';
  }

  @override
  String drawerDifferenceShort(String amount) {
    return '差额：短缺 $amount';
  }

  @override
  String drawerDifferenceOver(String amount) {
    return '差额：多出 $amount';
  }

  @override
  String get drawerCountMatches => '清点现金相符。';

  @override
  String drawerShortBy(String amount) {
    return '短缺 $amount。';
  }

  @override
  String drawerOverBy(String amount) {
    return '多出 $amount。';
  }

  @override
  String get drawerCloseDrawer => '关闭钱箱';

  @override
  String drawerWhatAddFloat(String amount, String reason) {
    return '添加备用金 $amount（$reason）';
  }

  @override
  String drawerWhatPickup(String amount, String reason) {
    return '提取现金 $amount（$reason）';
  }

  @override
  String drawerWhatOpen(String reason) {
    return '打开钱箱（$reason）';
  }

  @override
  String drawerWhatCount(String amount) {
    return '关闭钱箱，清点 $amount';
  }

  @override
  String drawerWhatCountShort(String amount, String difference, String reason) {
    return '关闭钱箱，清点 $amount（短缺 $difference，$reason）';
  }

  @override
  String drawerWhatCountOver(String amount, String difference, String reason) {
    return '关闭钱箱，清点 $amount（多出 $difference，$reason）';
  }

  @override
  String get drawerToastFloatAdded => '已添加备用金';

  @override
  String get drawerToastPickup => '已记录现金提取';

  @override
  String get drawerToastOpened => '钱箱已打开';

  @override
  String get drawerToastCounted => '钱箱已清点并关闭';

  @override
  String drawerToastShort(String amount) {
    return '钱箱已关闭，短缺 $amount';
  }

  @override
  String drawerToastOver(String amount) {
    return '钱箱已关闭，多出 $amount';
  }

  @override
  String drawerActionFailed(String code) {
    return '无法记录到钱箱（$code）。';
  }

  @override
  String endOfDaySubtitle(String date) {
    return '$date，所有收银台';
  }

  @override
  String endOfDayPillAttention(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count 项需处理',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayPillReady => '可以结束营业';

  @override
  String get endOfDayPreClose => '结束前检查';

  @override
  String get endOfDayAutomatic => '已就绪与自动';

  @override
  String get endOfDayKitchen => '厨房与取餐订单已清空';

  @override
  String endOfDayKitchenOpen(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '还有 $count 个订单待取餐',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayOrders => '所有桌台与账单已付款';

  @override
  String endOfDayOrdersOpen(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count 个订单未付款',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayDrawers => '钱箱已清点';

  @override
  String endOfDayDrawersOpen(String counters) {
    return '$counters 未清点';
  }

  @override
  String get endOfDayStaff => '员工已下班打卡';

  @override
  String endOfDayStaffOpen(int count, String names) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count 人仍在班：$names',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayPickups => '现金提取已核对';

  @override
  String endOfDayPickupsLine(int count, String amount) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count 次提取，$amount',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayPickupsNone => '今天没有';

  @override
  String get endOfDayCard => '刷卡机结算';

  @override
  String get endOfDayViewOrders => '查看订单';

  @override
  String get endOfDayCountDrawer => '清点钱箱';

  @override
  String get endOfDayClockOut => '下班打卡';

  @override
  String get endOfDayDone => '完成';

  @override
  String get endOfDayAuto => '自动';

  @override
  String get endOfDaySummary => '当日摘要';

  @override
  String get endOfDayOffline => '离线';

  @override
  String get endOfDayGross => '总销售额';

  @override
  String get endOfDayCashExpected => '预计现金';

  @override
  String get endOfDayNonCash => '刷卡与电子钱包';

  @override
  String get endOfDayOrdersCompleted => '已完成订单';

  @override
  String get endOfDayCloseWithPin => '用经理 PIN 结束';

  @override
  String get endOfDayCloseDay => '结束营业';

  @override
  String get endOfDayPrintSummary => '打印摘要';

  @override
  String get endOfDayNeedsConnection => '结束营业需要联网才能检查当日情况。';

  @override
  String get endOfDayCheckFailed => '无法检查当日情况，请重试。';

  @override
  String get endOfDayChecking => '正在检查当日情况…';

  @override
  String get endOfDayRetry => '重试';

  @override
  String endOfDayWhat(String day) {
    return '结束 $day';
  }

  @override
  String endOfDayWhatOpenChecks(String day) {
    return '在检查未完成时结束 $day';
  }

  @override
  String get endOfDayToastBlocked => '情况有变，请再次检查当日。';

  @override
  String get endOfDayToastOffline => '结束营业需要联网。';

  @override
  String get endOfDayToastNotOpen => '该营业日未开启。';

  @override
  String get endOfDayToastNotAllowed => '该经理无权结束营业。';

  @override
  String get endOfDayToastAlreadyClosed => '该营业日已结束。';

  @override
  String get endOfDayToastFailed => '无法结束营业，请重试。';

  @override
  String get dayClosedTitle => '营业日已结束';

  @override
  String dayClosedSettled(String date, String name, String time) {
    return '$date 由 $name 于 $time 结算';
  }

  @override
  String dayClosedSettledAt(String date, String time) {
    return '$date 于 $time 结算';
  }

  @override
  String get dayClosedZReport => 'Z 报表编号';

  @override
  String dayClosedGross(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '总销售额（$count 单）',
    );
    return '$_temp0';
  }

  @override
  String get dayClosedVariance => '现金差异';

  @override
  String dayClosedExact(String amount) {
    return '$amount（相符）';
  }

  @override
  String dayClosedOver(String amount) {
    return '+$amount（多出）';
  }

  @override
  String dayClosedShort(String amount) {
    return '−$amount（短缺）';
  }

  @override
  String get dayClosedBatch => '刷卡与二维码批次';

  @override
  String dayClosedBatchSettled(String amount) {
    return '已结算（$amount）';
  }

  @override
  String get dayClosedBatchOffline => '恢复联网后结算';

  @override
  String get dayClosedNoReport => '恢复联网后显示 Z 报表。';

  @override
  String get dayClosedPrint => '打印 Z 报表';

  @override
  String get dayClosedBack => '返回现金与设置';

  @override
  String get dayClosedLock => '锁定 POS 过夜';

  @override
  String get dayClosedReopen => '可在桌台或外带页面重新开启。';

  @override
  String dayClosedToastPrint(String number) {
    return '正在打印 Z 报表 $number';
  }

  @override
  String get dayClosedToastLocked => 'POS 已锁定，营业日保持结束。';

  @override
  String get summaryReportTitle => '摘要报表';

  @override
  String get summaryReportCounter => '收银台';

  @override
  String get summaryReportDay => '营业日';

  @override
  String get summaryReportAllCounters => '所有收银台';

  @override
  String get summaryReportNet => '净销售额';

  @override
  String get summaryReportBills => '账单';

  @override
  String get summaryReportCash => '现金';

  @override
  String get summaryReportCards => '刷卡与电子钱包';

  @override
  String get summaryReportDiscounts => '折扣';

  @override
  String get summaryReportVoids => '作废与退款';

  @override
  String summaryReportVoidsValue(int count, String amount) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count 单（$amount）',
    );
    return '$_temp0';
  }

  @override
  String get summaryReportOffline => '摘要需要联网。';

  @override
  String get summaryReportDone => '完成';

  @override
  String get summaryReportPrint => '打印';

  @override
  String summaryReportToastPrint(String counter, String date) {
    return '正在打印 $counter $date 的摘要';
  }

  @override
  String get devicesNone => '此柜台尚未设置设备。';

  @override
  String get devicesReady => '就绪';

  @override
  String get devicesNotConnected => '未连接';

  @override
  String get devicesTest => '测试';

  @override
  String get devicesReconnect => '重新连接';

  @override
  String devicesToastReconnect(String device) {
    return '正在查找$device';
  }

  @override
  String devicesToastTest(String device) {
    return '测试页已发送到$device';
  }

  @override
  String get settingsTrainingMode => '培训模式';

  @override
  String get settingsTrainingNote => '不记录销售';

  @override
  String get settingsOfflineTest => '离线模式测试';

  @override
  String get settingsNotAvailable => '暂不可用';

  @override
  String get settingsCounterAssignment => '柜台分配';

  @override
  String get clockTitle => '上班 / 下班打卡';

  @override
  String clockSubtitle(String name, String role) {
    return '$name，$role';
  }

  @override
  String get clockClockedIn => '已上班';

  @override
  String get clockNotClockedIn => '未上班';

  @override
  String get clockIn => '上班打卡';

  @override
  String get clockOut => '下班打卡';

  @override
  String get clockSwitchStaff => '切换员工';

  @override
  String clockToastIn(String time) {
    return '已于 $time 上班打卡';
  }

  @override
  String clockToastOut(String time) {
    return '已于 $time 下班打卡';
  }

  @override
  String clockFailed(String code) {
    return '无法记录该打卡（$code）。';
  }

  @override
  String get clockWho => '请选择您自己并输入 PIN。';

  @override
  String get clockYourPin => '您的 PIN';

  @override
  String get clockContinue => '继续';

  @override
  String get clockNoStaff => '此平板尚无员工。';

  @override
  String get clockOutStaffTitle => '员工下班打卡';

  @override
  String get clockOutStaffYou => '您';

  @override
  String clockInSince(String time) {
    return '$time 起上班';
  }

  @override
  String clockOutAt(String time) {
    return '$time 下班';
  }

  @override
  String get clockOutGone => '已下班';

  @override
  String get clockEveryoneOut => '所有人均已下班';

  @override
  String get clockDone => '完成';

  @override
  String get lockEndOfDayWhat => '打开日结';

  @override
  String get ordersHubIncoming => '待接单';

  @override
  String get ordersHubQueue => '制作队列';

  @override
  String get ordersHubHistory => '订单记录';

  @override
  String get ordersHubFindDelivery => '查找外卖订单';

  @override
  String get queueNew => '新订单';

  @override
  String get queuePreparing => '制作中';

  @override
  String get queueReady => '待取餐';

  @override
  String get queueNone => '没有订单';

  @override
  String queueSourceTable(String table) {
    return '堂食，$table';
  }

  @override
  String queueSourceRound(String source, int number) {
    return '$source，第 $number 轮';
  }

  @override
  String queueMinutes(int minutes) {
    return '$minutes 分钟';
  }

  @override
  String queueMinutesLate(int minutes) {
    return '已等 $minutes 分钟';
  }

  @override
  String queueReadyMinutes(int minutes) {
    return '已备好 $minutes 分钟';
  }

  @override
  String get queueStart => '开始';

  @override
  String get queueMarkReady => '做好了';

  @override
  String get queueCollect => '已取餐';

  @override
  String get queueClear => '清除';

  @override
  String queueToastReady(String number) {
    return '订单 $number 已备好';
  }

  @override
  String queueToastCollected(String number) {
    return '订单 $number 已取餐';
  }

  @override
  String queueToastCleared(String number) {
    return '订单 $number 已清除';
  }

  @override
  String queueToastGone(String number) {
    return '订单 $number 已不在厨房';
  }

  @override
  String get historySearchHint => '搜索订单号或品项';

  @override
  String get historyToday => '今天';

  @override
  String get historyLastHour => '最近一小时';

  @override
  String historyChannel(String value) {
    return '渠道：$value';
  }

  @override
  String historyStatus(String value) {
    return '状态：$value';
  }

  @override
  String get historyAll => '全部';

  @override
  String get historyChannelPos => 'POS';

  @override
  String get historyPaid => '已付款';

  @override
  String get historyVoided => '已作废';

  @override
  String get historyCancelled => '已取消';

  @override
  String get historyRefunded => '已退款';

  @override
  String get historyPartRefunded => '部分退款';

  @override
  String get historyClearFilters => '清除筛选';

  @override
  String get historyColOrder => '订单';

  @override
  String get historyColTime => '时间';

  @override
  String get historyColChannel => '渠道';

  @override
  String get historyColItems => '品项';

  @override
  String get historyColTotal => '总额';

  @override
  String get historyColStatus => '状态';

  @override
  String get historyColActions => '操作';

  @override
  String get historySortNewest => '按时间排序，最新在前';

  @override
  String get historySortOldest => '按时间排序，最早在前';

  @override
  String historyItem(int quantity, String name) {
    return '$quantity× $name';
  }

  @override
  String get historyReprint => '重新打印';

  @override
  String get historyDetails => '详情';

  @override
  String historyNoMatch(String query) {
    return '没有与“$query”匹配的订单';
  }

  @override
  String get historyNoMatchFilters => '没有符合这些筛选条件的订单';

  @override
  String get historyNoneYet => '今天还没有订单';

  @override
  String get historyClearHint => '清除筛选以查看今天的所有订单。';

  @override
  String get historyNoneHint => '订单付款后会显示在这里。';

  @override
  String get historyOffline => '订单记录需要网络连接。';

  @override
  String get historyOfflineHint => '平板恢复联网后，订单会显示在这里。';

  @override
  String get historyFailed => '订单记录加载失败。';

  @override
  String get historyRetry => '重试';

  @override
  String orderDetailTitle(String number) {
    return '订单 $number';
  }

  @override
  String orderDetailRefundTitle(String number) {
    return '退款订单 $number';
  }

  @override
  String orderDetailPaid(String tenders, String time, String type) {
    return '$time 以$tenders付款，$type';
  }

  @override
  String orderDetailRefunded(String tenders, String time, String type) {
    return '已退款，$time 以$tenders付款，$type';
  }

  @override
  String orderDetailPartRefunded(String tenders, String time, String type) {
    return '部分退款，$time 以$tenders付款，$type';
  }

  @override
  String orderDetailVoided(String time, String type) {
    return '已作废，下单于 $time，$type';
  }

  @override
  String orderDetailCancelled(String time, String type) {
    return '已取消，下单于 $time，$type';
  }

  @override
  String orderDetailAnd(String a, String b) {
    return '$a和$b';
  }

  @override
  String get orderDetailCash => '现金';

  @override
  String get orderDetailCard => '银行卡';

  @override
  String get orderDetailDuitNow => 'DuitNow QR';

  @override
  String get orderDetailEWallet => '电子钱包';

  @override
  String orderDetailDineInTable(String table) {
    return '堂食 $table';
  }

  @override
  String get orderDetailDineIn => '堂食';

  @override
  String get orderDetailTakeaway => '外带';

  @override
  String get orderDetailDelivery => '外卖';

  @override
  String get orderDetailSubtotal => '小计';

  @override
  String orderDetailServiceCharge(String rate) {
    return '服务费 $rate';
  }

  @override
  String orderDetailSst(String rate) {
    return 'SST $rate';
  }

  @override
  String get orderDetailRounding => '舍入';

  @override
  String get orderDetailTotal => '总额';

  @override
  String refundNoteCash(String counter) {
    return '退款从$counter钱箱支出。';
  }

  @override
  String get refundNoteCard => '退款将退回银行卡。';

  @override
  String get refundNoteDuitNow => '退款将退回付款账户。';

  @override
  String get refundNoteEWallet => '退款将退回电子钱包。';

  @override
  String refundNoteMixedCash(String counter) {
    return '每部分按原付款方式退回，现金从$counter钱箱支出。';
  }

  @override
  String get refundNoteMixed => '每部分按原付款方式退回。';

  @override
  String get refundDayClosed => '请先开始营业日再退款。';

  @override
  String refundButton(String amount) {
    return '退款 $amount';
  }

  @override
  String refundWhat(String number, String amount, String reason) {
    return '退款订单 $number，$amount（$reason）';
  }

  @override
  String refundDone(String number) {
    return '订单 $number 已退款';
  }

  @override
  String historyReprinting(String number) {
    return '正在重新打印 $number';
  }

  @override
  String get refundNothingLeft => '此订单已无可退金额。';

  @override
  String get refundNotPaid => '只有已付款的订单可以退款。';

  @override
  String get trainingEndFirst => '请先结束培训模式。';

  @override
  String refundFailed(String code) {
    return '退款未记录（$code）。';
  }

  @override
  String get tablesMoveTable => '换桌';

  @override
  String get tablesMerge => '并桌';

  @override
  String get tablesOptions => '餐桌选项';

  @override
  String tablesSeats(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count 座',
      one: '1 座',
    );
    return '$_temp0';
  }

  @override
  String get tablesBill => '账单';

  @override
  String get tablesLongStay => '1小时+';

  @override
  String tablesMinutes(int minutes) {
    return '$minutes分';
  }

  @override
  String tablesHours(int hours) {
    return '$hours小时';
  }

  @override
  String tablesHoursMinutes(int hours, int minutes) {
    return '$hours小时$minutes分';
  }

  @override
  String tablesGuestsOfSeats(int guests, int seats) {
    return '$guests/$seats';
  }

  @override
  String tablesTileFree(String name, String seats) {
    return '$name，空闲，$seats';
  }

  @override
  String tablesTileSeated(String name) {
    return '$name，用餐中';
  }

  @override
  String tablesTileBilled(String name) {
    return '$name，已打印账单';
  }

  @override
  String tablesTileValue(String said, String value) {
    return '$said，$value';
  }

  @override
  String tablesTileGuests(int guests, String seats) {
    return '$guests 位客人，共 $seats';
  }

  @override
  String get tablesZoom => '缩放';

  @override
  String get tablesZoomOut => '缩小';

  @override
  String get tablesZoomIn => '放大';

  @override
  String tablesZoomPercent(int percent) {
    return '$percent%';
  }

  @override
  String get tablesFit => '适应';

  @override
  String tablesAreaSemantics(String area, int count) {
    return '$area，$count 桌用餐中';
  }

  @override
  String get tablesKey => '图例';

  @override
  String get tablesKeyCard => '桌卡';

  @override
  String get tablesKeyTime => '时间';

  @override
  String tablesKeyFree(int count) {
    return '$count 空闲';
  }

  @override
  String tablesKeyBill(int count) {
    return '$count 账单';
  }

  @override
  String get tablesKeyUnder30 => '<30分';

  @override
  String get tablesKeyThirtyToSixty => '30–60分';

  @override
  String get tablesKeyNote => '桌卡大小对应 2、4、6 人座';

  @override
  String get tablesDisplayTitle => '桌卡显示';

  @override
  String get tablesDisplayMax => '最多 2 项';

  @override
  String get tablesDisplayAmount => '金额';

  @override
  String get tablesDisplayDiningTime => '用餐时间';

  @override
  String get tablesDisplayGuests => '人数';

  @override
  String get tablesEditFloorPlan => '编辑平面图';

  @override
  String get tablesManagerTag => '经理';

  @override
  String get tablesEditNeedsConnection => '编辑平面图需要网络连接。';

  @override
  String get tablesNoneTitle => '尚未设置餐桌。';

  @override
  String get tablesNoneBody => '经理可在编辑平面图中添加。';

  @override
  String tablesOccupiedOfTotal(int occupied, int total) {
    return '$occupied / $total';
  }

  @override
  String tableTicketTitle(String name) {
    return '餐桌 $name';
  }

  @override
  String get tableTicketTitleUnnamed => '餐桌';

  @override
  String get tableTicketBack => '返回餐桌';

  @override
  String get tableTicketSentBand => '已送厨房';

  @override
  String get tableTicketServedBand => '已上菜';

  @override
  String get tableTicketLinePreparing => '制作中';

  @override
  String get tableTicketLineServed => '已上菜';

  @override
  String tableTicketQuantity(int quantity) {
    return '$quantity×';
  }

  @override
  String tableTicketChargesChip(String rate) {
    return '+$rate 服务费和 SST';
  }

  @override
  String tableTicketServiceChargeDineIn(String rate) {
    return '服务费 $rate（堂食项目）';
  }

  @override
  String get tableTicketPayBill => '结账';

  @override
  String tableTicketSend(int count) {
    return '送出 $count 件新增';
  }

  @override
  String get tableTicketPrintBill => '打印账单';

  @override
  String tableTicketSent(String table) {
    return '$table 已送厨房';
  }

  @override
  String tableTicketDiningSubtitle(String table) {
    return '$table。外带会打包所有项目，账单仍在此桌。';
  }

  @override
  String get tableTicketAllTakeaway => '所有项目改为外带';

  @override
  String get tableTicketAllTakeawaySent => '所有项目改为外带，已通知厨房打包已送出的项目';

  @override
  String get tableTicketAllDineIn => '所有项目改回堂食';

  @override
  String get itemServingOption => '用餐方式';

  @override
  String get tablesPickTitle => '选择餐桌';

  @override
  String tablesPickItems(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '此单的 $count 件将转到您选择的餐桌。',
    );
    return '$_temp0';
  }

  @override
  String get tablesPickFree => '空闲餐桌';

  @override
  String get tablesPickNoneTitle => '没有空闲餐桌';

  @override
  String get tablesPickNoneBody => '有空桌时再安排客人入座，或改为外带点单。';

  @override
  String sentLineTitle(int quantity, String name) {
    return '$quantity× $name';
  }

  @override
  String sentLinePreparing(String time) {
    return '$time 已送厨房，准备中';
  }

  @override
  String sentLineServed(String time) {
    return '$time 已送厨房，已上菜';
  }

  @override
  String sentLineWithOptions(String status, String options) {
    return '$status。$options';
  }

  @override
  String get sentLineVoid => '作废项目';

  @override
  String get sentLineDone => '完成';

  @override
  String sentLineToTakeaway(String item) {
    return '已通知厨房打包 $item';
  }

  @override
  String sentLineToDineIn(String name) {
    return '$name 已改回堂食';
  }

  @override
  String voidLineWhat(String item) {
    return '作废 $item';
  }

  @override
  String voidLineDone(String name, String reason) {
    return '$name 已作废（$reason）';
  }

  @override
  String voidOrderWhat(String number, String table) {
    return '作废订单 $number，$table';
  }

  @override
  String voidOrderDone(String number, String table) {
    return '订单 $number 已作废。$table 已空出';
  }

  @override
  String get voidApprove => '批准作废';

  @override
  String get orderMenuMove => '换桌';

  @override
  String get orderMenuVoid => '作废订单';

  @override
  String tableTicketBillPrinted(String table) {
    return '已打印$table的账单';
  }

  @override
  String get moveTableNewItems => '换桌前请先送出或清除新项目';

  @override
  String moveTableNoOrder(String table) {
    return '$table 还没有订单，无需换桌';
  }

  @override
  String checkoutGuests(int count) {
    return '$count 位客人';
  }

  @override
  String checkoutBackToTable(String table) {
    return '返回$table';
  }

  @override
  String paidSubtitleTable(String number, String table) {
    return '订单 $number，$table';
  }

  @override
  String paidFinishedTable(String said, String table) {
    return '$said。$table 已空出';
  }

  @override
  String get tablesMoveStepFirst => '第 1 步，共 2 步：点选要换的餐桌';

  @override
  String get tablesMoveStepSecond => '第 2 步，共 2 步：点选空闲餐桌';

  @override
  String tablesMoveStepSecondSeats(int guests) {
    return '第 2 步，共 2 步：点选 $guests 座或以上的空闲餐桌';
  }

  @override
  String tablesMoveReady(String from, String to) {
    return '就绪：$from 的订单和客人将换到 $to';
  }

  @override
  String tablesMoveConfirm(String from, String to) {
    return '$from 换到 $to';
  }

  @override
  String tablesMoveDone(String from, String to) {
    return '$from 已换到 $to';
  }

  @override
  String get tablesMergeTitle => '并桌';

  @override
  String get tablesMergeStepFirst => '第 1 步，共 2 步：点选要合并的第一张餐桌';

  @override
  String tablesMergeStepSecond(String from) {
    return '第 2 步，共 2 步：点选要与 $from 合并的餐桌';
  }

  @override
  String tablesMergeReady(String from, String to) {
    return '就绪：$from 将并入 $to，合为一张账单';
  }

  @override
  String tablesMergeConfirm(String from, String to) {
    return '合并 $from 和 $to';
  }

  @override
  String tablesMergeDone(String from, String to) {
    return '$from 已并入 $to';
  }

  @override
  String tablesMergeDiscounts(String from, String to) {
    return '请先移除 $from 或 $to 的整单折扣。';
  }

  @override
  String tablesMergeSameDiscount(String from, String to) {
    return '$from 和 $to 有相同的折扣。请先从其中一桌移除。';
  }

  @override
  String get tablesMoveMergeChanged => '餐桌已有变动，请重新选择';

  @override
  String tablesUndoPick(String table) {
    return '取消选择 $table';
  }

  @override
  String get floorEditorApprove => '批准编辑楼面图';

  @override
  String get floorEditorAreas => '区域';

  @override
  String get floorEditorAddArea => '区域';

  @override
  String get floorEditorUndo => '撤销';

  @override
  String get floorEditorDiscard => '放弃';

  @override
  String get floorEditorSave => '保存布局';

  @override
  String get floorEditorTool => '工具';

  @override
  String get floorEditorSelect => '选择';

  @override
  String get floorEditorHand => '抓手';

  @override
  String get floorEditorAddTable => '添加餐桌';

  @override
  String get floorEditorSquare => '方形';

  @override
  String get floorEditorCircle => '圆形';

  @override
  String get floorEditorLong => '长形';

  @override
  String floorEditorAddShape(String shape) {
    return '添加$shape餐桌';
  }

  @override
  String get floorEditorNoneTitle => '未选择餐桌';

  @override
  String get floorEditorNoneSelect => '点按餐桌进行编辑，或在楼面上拖动以选择多张。';

  @override
  String get floorEditorNoneHand => '点按餐桌进行编辑。';

  @override
  String get floorEditorSelectedOne => '已选餐桌';

  @override
  String get floorEditorSelectedMany => '已选餐桌';

  @override
  String get floorEditorDoneOne => '完成此餐桌';

  @override
  String get floorEditorDoneMany => '完成这些餐桌';

  @override
  String get floorEditorName => '餐桌名称';

  @override
  String get floorEditorSeats => '座位';

  @override
  String get floorEditorSeat => '座位';

  @override
  String get floorEditorShape => '形状';

  @override
  String get floorEditorRotate => '旋转 90 度';

  @override
  String get floorEditorDuplicate => '复制';

  @override
  String get floorEditorDelete => '删除';

  @override
  String floorEditorNamesMore(String names, int count) {
    return '$names 及另外 $count 张';
  }

  @override
  String get floorEditorDragTogether => '拖动其中一张可一起移动。';

  @override
  String get floorEditorOccupied => '使用中';

  @override
  String floorEditorToastAdded(String name) {
    return '已添加 $name';
  }

  @override
  String get floorEditorToastNoRoom => '这里没有空位了，请先移动或删除一张餐桌';

  @override
  String get floorEditorToastNoArea => '请先添加区域，再添加餐桌';

  @override
  String get floorEditorToastDropOverlaps => '餐桌不能重叠，请放在空位上';

  @override
  String floorEditorToastOverlapsOne(String name) {
    return '$name 会与其他餐桌重叠';
  }

  @override
  String get floorEditorToastOverlapsMany => '这些餐桌会与其他餐桌重叠';

  @override
  String floorEditorToastLocked(String name) {
    return '$name 正在使用中，空闲后再编辑';
  }

  @override
  String floorEditorToastDuplicated(String from, String to) {
    return '$from 已复制为 $to';
  }

  @override
  String floorEditorToastDuplicatedMany(int count) {
    return '已复制 $count 张餐桌';
  }

  @override
  String floorEditorToastDeleted(String name) {
    return '已删除 $name';
  }

  @override
  String floorEditorToastDeletedMany(int count) {
    return '已删除 $count 张餐桌';
  }

  @override
  String get floorEditorToastNoShapeRoom => '这里放不下该形状';

  @override
  String floorEditorToastNoTurnRoom(String name) {
    return '这里没有空间旋转 $name';
  }

  @override
  String get floorEditorToastNameInvalid => '餐桌名称须为 1 至 4 个字母或数字';

  @override
  String floorEditorToastNameTaken(String name) {
    return '$name 已是餐桌名称';
  }

  @override
  String floorEditorToastSavedNameReused(String table, String name) {
    return '其他餐桌正在使用 $table 的旧名称 $name，无法删除';
  }

  @override
  String get floorEditorToastNothingToUndo => '没有可撤销的更改';

  @override
  String get floorEditorAddAreaTitle => '添加区域';

  @override
  String get floorEditorAreaNameLabel => '区域名称';

  @override
  String get floorEditorAreaNameHint => '您的区域名称';

  @override
  String get floorEditorAddAreaConfirm => '添加区域';

  @override
  String floorEditorAreaNameTaken(String name) {
    return '$name 已是区域名称';
  }

  @override
  String floorEditorAreasFull(int count) {
    return '平面图最多可有 $count 个区域';
  }

  @override
  String get floorEditorSaving => '正在保存…';

  @override
  String get floorEditorSaved => '平面图已保存';

  @override
  String get floorEditorDiscarded => '已放弃平面图更改';

  @override
  String get floorEditorSaveApprovalWhat => '保存平面图';

  @override
  String get floorEditorSaveOffline => '保存平面图需要网络连接。';

  @override
  String get floorEditorSaveChanged => '平面图已在 Back Office 中更改。您的更改未保存。';

  @override
  String floorEditorSaveTablesInUse(int count, String tables) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$tables 有未结订单。请保留餐桌，或先移走订单。',
    );
    return '$_temp0';
  }

  @override
  String get floorEditorSaveNotAllowed => '保存平面图需要经理批准。';

  @override
  String floorEditorSaveNamesRefused(int count, String names) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '平面图未保存：餐桌名称 $names 不能使用。请改名后再保存。',
    );
    return '$_temp0';
  }

  @override
  String get floorEditorSaveInvalid => '平面图未保存：有名称或位置不被允许。请检查餐桌后再保存。';

  @override
  String get floorEditorSaveFailed => '平面图未保存。请重试。';

  @override
  String get splitEqually => '平分';

  @override
  String get splitByItem => '按餐点';

  @override
  String get splitByAmount => '按金额';

  @override
  String get splitFullBill => '返回整单';

  @override
  String get splitOneItem => '此账单只有一项，请平分或按金额分';

  @override
  String get splitGuests => '客人';

  @override
  String splitGuest(int n) {
    return '客人 $n';
  }

  @override
  String splitCheck(int n) {
    return '分单 $n';
  }

  @override
  String splitTagGuests(int n) {
    return '已分，$n 位客人';
  }

  @override
  String splitTagChecks(int n) {
    return '已分，$n 张分单';
  }

  @override
  String get splitTagAmount => '按金额分单';

  @override
  String get splitTagItem => '按餐点分单';

  @override
  String get splitContinue => '继续付款';

  @override
  String splitContinueGuests(int n) {
    return '继续付款（$n 位客人）';
  }

  @override
  String splitContinueAmount(String amount) {
    return '继续付款（$amount）';
  }

  @override
  String get splitRemaining => '剩余';

  @override
  String get splitPayRemaining => '付清余款';

  @override
  String get splitTheRest => '其余';

  @override
  String get splitEnterAmount => '请先输入金额';

  @override
  String splitOverLeft(String amount, String left) {
    return '$amount 超过剩余的 $left';
  }

  @override
  String splitTooSmall(String amount, int n) {
    return '$amount 太少，无法由 $n 位客人平分';
  }

  @override
  String get splitChange => '更改分单';

  @override
  String splitCashDueRounded(String part) {
    return '$part，应收现金（已凑整）';
  }

  @override
  String splitCashDue(String part) {
    return '$part，应收现金';
  }

  @override
  String splitPartPaidTitle(String part) {
    return '$part已付款';
  }

  @override
  String splitContinueTo(String part) {
    return '继续：$part';
  }

  @override
  String get splitPrinted => '已打印';

  @override
  String get splitEmailed => '已发送';

  @override
  String get splitQrShown => '已显示二维码';

  @override
  String splitPartPaid(String part, String amount) {
    return '$part已付，$amount';
  }

  @override
  String splitPartNow(String part, String amount) {
    return '$part，正在付款，$amount';
  }

  @override
  String splitPartDue(String part, String amount) {
    return '$part，$amount';
  }

  @override
  String splitPayPartNow(String part, String amount) {
    return '现在付$part，$amount';
  }

  @override
  String get splitPartChanged => '该部分已变更，请核对金额后重试。';

  @override
  String get splitRemoved => '订单已变更，分单已取消，如有需要请重新分单。';

  @override
  String get splitSettled => '已全部付清';

  @override
  String get splitSettledHint => '请完成订单。';

  @override
  String get splitComplete => '完成订单';

  @override
  String get splitNotOnCheck => '未分配';

  @override
  String splitItems(int n) {
    return '$n 项';
  }

  @override
  String get splitAllOnChecks => '所有餐点已分配';

  @override
  String splitSelected(int n) {
    return '已选 $n 项';
  }

  @override
  String get splitNoneSelected => '未选择';

  @override
  String get splitShare => '多张分单共享';

  @override
  String get splitHint => '在账单上勾选餐点，再移到分单';

  @override
  String get splitBillAmount => '账单';

  @override
  String get splitAddCheck => '添加分单';

  @override
  String splitRemoveCheck(int n) {
    return '移除分单 $n';
  }

  @override
  String splitCheckMeta(String items) {
    return '$items，含服务费和 SST';
  }

  @override
  String splitCheckMetaSst(String items) {
    return '$items，含 SST';
  }

  @override
  String splitCheckMetaCharge(String items) {
    return '$items，含服务费';
  }

  @override
  String splitMoveHere(int n) {
    return '移 $n 项到这里';
  }

  @override
  String splitMoveHereLabel(int n, String check) {
    return '移 $n 项到这里，$check';
  }

  @override
  String splitTakeOff(String item, int n) {
    return '从分单 $n 移除 $item';
  }

  @override
  String get splitNoItems => '暂无餐点';

  @override
  String get splitFree => '免费';

  @override
  String splitItemsLeft(int n) {
    return '请先分配所有餐点（还剩 $n 项）';
  }

  @override
  String get splitTwoChecks => '请使用至少 2 张分单';

  @override
  String splitNothingToPay(int n) {
    return '分单 $n 无需付款，请加入有价格的餐点。';
  }

  @override
  String splitCheckFull(int n, int max) {
    return '分单 $n 有超过 $max 种餐点，请移一些到其他分单。';
  }

  @override
  String splitTooFine(String item) {
    return '$item 的分摊方式太多，请减少分摊的份数。';
  }

  @override
  String splitContinueChecks(int n) {
    return '继续付款（$n 张分单）';
  }

  @override
  String splitDone(int n) {
    return '已分成 $n 张';
  }

  @override
  String splitShareSubtitle(String items, String amount) {
    return '$items，$amount';
  }

  @override
  String get splitEachPays => '每张分单付';

  @override
  String get splitPickChecks => '请选至少 2 张分单';

  @override
  String get splitShareDone => '共享';

  @override
  String get splitDiscardTitle => '放弃这些分单？';

  @override
  String get splitDiscardBody => '账单将恢复为一次付款。';

  @override
  String get splitKeepEditing => '继续编辑';

  @override
  String get splitDiscard => '放弃';

  @override
  String splitCheckTotal(int n) {
    return '分单 $n 合计';
  }

  @override
  String get splitDiscountsShare => '折扣分摊';

  @override
  String paidSubtitleChecks(String subtitle, int n) {
    return '$subtitle，$n 张分单';
  }

  @override
  String get splitMethod => '方式';

  @override
  String get splitPaid => '已付';

  @override
  String get splitRounding => '凑整';

  @override
  String get splitChangeGiven => '找零';

  @override
  String get splitRefund => '退还付款';

  @override
  String get splitRefundApprove => '批准退款';

  @override
  String splitRefundWhat(int n, String method, String amount) {
    return '退还第 $n 笔付款，$method $amount';
  }

  @override
  String splitRefundDone(String amount) {
    return '已退款，待付 $amount';
  }

  @override
  String get splitRefundGone => '该笔付款已退还。';

  @override
  String get splitPayRest => '余款一次付清';

  @override
  String get splitBackToGuests => '返回各位客人';

  @override
  String get paidCopyPerPayer => '每位付款人一份';

  @override
  String paidCopiesPrinted(int n) {
    return '已为每位付款人打印收据（$n）';
  }

  @override
  String get memberFind => '查找会员';

  @override
  String get memberFindSubtitle => '请输入顾客的手机号码';

  @override
  String get memberMobile => '手机号码';

  @override
  String get memberFinding => '正在查找…';

  @override
  String get memberLink => '关联会员';

  @override
  String get memberCreate => '创建并关联会员';

  @override
  String get memberRemove => '移除会员';

  @override
  String get memberSwitch => '更换';

  @override
  String get memberTryAgain => '重试';

  @override
  String get memberSaveNumber => '保存号码';

  @override
  String get memberTooShort => '请输入完整的手机号码';

  @override
  String get memberNotMobile => '这不是马来西亚手机号码';

  @override
  String get memberNotFound => '未找到会员';

  @override
  String get memberNotFoundHint => '创建会员即可赚取积分';

  @override
  String get memberUnavailable => '目前无法查找会员';

  @override
  String get memberUnavailableHint => '保存号码以便稍后关联';

  @override
  String get memberTooMany => '查找过于频繁，请稍候。';

  @override
  String get memberOnOrder => '已关联到此订单';

  @override
  String get memberBack => '返回';

  @override
  String get memberNew => '新会员';

  @override
  String get memberNewSubtitle => '姓名和电子邮箱可不填';

  @override
  String get memberSaveSubtitle => '订单付款后添加会员';

  @override
  String get memberSaveToOrder => '保存到订单';

  @override
  String get memberFirstName => '名字';

  @override
  String get memberEmail => '电子邮箱';

  @override
  String get memberEmailRefused => '请输入完整的电子邮箱地址';

  @override
  String get memberSms => '短信';

  @override
  String get memberWhatsapp => 'WhatsApp';

  @override
  String get memberNotice => '我们会使用此号码发送优惠和资讯。顾客可随时选择退出。';

  @override
  String get memberUnnamed => '会员';

  @override
  String get memberLinked => '已关联会员';

  @override
  String get memberNumberSaved => '号码已保存';

  @override
  String get memberAddedOncePaid => '付款后添加';

  @override
  String get memberChange => '更改';

  @override
  String memberPoints(String points, String name) {
    return '$points $name';
  }

  @override
  String memberNameTier(String name, String tier) {
    return '$name（$tier）';
  }

  @override
  String memberCheckout(String order, String member) {
    return '$order，$member';
  }

  @override
  String memberNumberPoints(String number, String points) {
    return '$number，$points';
  }

  @override
  String memberAdded(String name) {
    return '已添加 $name';
  }

  @override
  String memberAddedTier(String name, String tier) {
    return '已添加 $name（$tier）';
  }

  @override
  String get memberAlready => '已是会员，现已关联';

  @override
  String get memberNumberSavedToast => '号码已保存到订单';

  @override
  String get memberRemoved => '已移除会员';

  @override
  String get memberNotOffered => '此处无法使用会员功能';

  @override
  String get availabilityTitle => '商品供应';

  @override
  String availabilitySubtitle(String outlet) {
    return '$outlet，更改即时生效';
  }

  @override
  String get availabilityCategory => '分类';

  @override
  String get availabilitySearch => '搜索商品';

  @override
  String get availabilityBackOffice =>
      'GrabFood 和 Foodpanda 的库存请在 Back Office 管理。';

  @override
  String get availabilityNeedsConnection => '更改供应状态需要网络连接。';

  @override
  String get availabilityRefresh => '刷新菜单';

  @override
  String get availabilityDone => '完成';

  @override
  String get availabilityItem => '商品';

  @override
  String get availabilityChannelPos => 'POS';

  @override
  String get availabilityChannelKiosk => '自助点餐机';

  @override
  String get availabilityChannelMiniProgram => '小程序';

  @override
  String get availabilityChannelMobileApp => '手机应用';

  @override
  String get availabilityAllChannels => 'POS、自助点餐机、小程序和手机应用';

  @override
  String availabilitySwitch(String item, String channel) {
    return '$item，$channel';
  }

  @override
  String get availabilityMarkSoldOut => '标记售罄';

  @override
  String get availabilityMarkAvailable => '恢复供应';

  @override
  String availabilitySoldOutOn(String item, String channels) {
    return '$item已在$channels标记售罄';
  }

  @override
  String availabilityAvailableOn(String item, String channels) {
    return '$item已在$channels恢复供应';
  }

  @override
  String availabilityMenuUpdated(int count, int changes) {
    return '菜单已更新（$count 个品项，$changes 处更改）';
  }

  @override
  String get availabilityFailed => '该更改未生效。请重试。';

  @override
  String get availabilityOffline => '网络未连接。恢复在线后请检查该商品。';

  @override
  String get availabilityNoneSoldOut => '没有售罄的商品';

  @override
  String get availabilityNoneSoldOutBody => '在任一渠道标记售罄的商品会显示在这里。';

  @override
  String get availabilityNoItems => '此分类没有商品';

  @override
  String get availabilityNoItemsBody => '选择“全部分类”查看所有商品。';

  @override
  String get availabilityShowAll => '显示全部';

  @override
  String get trainingOnToast => '培训模式已开启';

  @override
  String get trainingOffToast => '培训模式已关闭';

  @override
  String get trainingClearedToast => '练习订单已清除';

  @override
  String get trainingEndTitle => '结束培训';

  @override
  String trainingEndWho(String counter) {
    return '谁在$counter结束培训？';
  }

  @override
  String get trainingEndButton => '结束培训';

  @override
  String get trainingEndedTitle => '培训模式已结束';

  @override
  String get trainingEndedBody => '从现在起的订单都是真实销售。';

  @override
  String get trainingResumedTitle => '培训模式仍在进行';

  @override
  String get trainingResumedBody => '无法结束培训。请在销售前让其他人结束培训。';

  @override
  String get trainingOk => '好';

  @override
  String get trainingPaidTag => '培训模式（未收费）';

  @override
  String get trainingPaidOff => '培训中不提供电子邮件或二维码收据和税务发票';

  @override
  String get trainingPractice => '练习订单';

  @override
  String trainingPracticeCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '此柜台 $count 张，保留 30 天',
      one: '此柜台 1 张，保留 30 天',
    );
    return '$_temp0';
  }

  @override
  String get trainingClear => '清除';

  @override
  String trainingClearWhat(int count, String counter) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '清除$counter的 $count 张练习订单。',
      one: '清除$counter的 1 张练习订单。',
    );
    return '$_temp0';
  }

  @override
  String get trainingApproveClear => '批准清除';

  @override
  String get trainingRefundNote => '练习退款，不退还任何款项。';

  @override
  String get trainingLast30Days => '最近 30 天';

  @override
  String get trainingNotFinished => '未完成';

  @override
  String get trainingHistoryNone => '还没有练习订单';

  @override
  String get trainingHistoryHint => '练习订单付款后会显示在这里。';

  @override
  String get trainingClearHint => '清除筛选条件以查看所有练习订单。';

  @override
  String get trainingJustEnded => '培训刚刚结束，请重试。';

  @override
  String get trainingOpenDayFirst => '请先开启今天的营业日。';

  @override
  String get taxInvoiceTitle => '完整税务发票';

  @override
  String taxInvoiceOrder(String number, String amount) {
    return '订单 $number（$amount）';
  }

  @override
  String taxInvoiceOrderWhole(String number, String amount) {
    return '订单 $number（$amount），整张账单';
  }

  @override
  String get taxInvoiceName => '公司或姓名';

  @override
  String get taxInvoiceNameHint => '例如 Your Company Sdn Bhd';

  @override
  String get taxInvoiceNameMissing => '请输入名称';

  @override
  String get taxInvoiceIdType => '登记类型';

  @override
  String get taxInvoiceTypeBusiness => '企业';

  @override
  String get taxInvoiceTypeMyKad => 'MyKad';

  @override
  String get taxInvoiceTypePassport => '护照';

  @override
  String get taxInvoiceTypeMyTentera => 'MyTentera';

  @override
  String get taxInvoiceNumberBusiness => '登记号码';

  @override
  String get taxInvoiceNumberMyKad => 'MyKad 号码';

  @override
  String get taxInvoiceNumberPassport => '护照号码';

  @override
  String get taxInvoiceNumberMyTentera => 'MyTentera 号码';

  @override
  String get taxInvoiceNumberBusinessHint => '例如 201901023456';

  @override
  String get taxInvoiceNumberMyKadHint => '例如 900101145678';

  @override
  String get taxInvoiceNumberPassportHint => '例如 A12345678';

  @override
  String get taxInvoiceNumberMyTenteraHint => '例如 1234567';

  @override
  String get taxInvoiceNumberMissing => '请输入号码';

  @override
  String get taxInvoiceMyKadDigits => 'MyKad 号码为 12 位数字';

  @override
  String get taxInvoiceTin => '税号（TIN）';

  @override
  String get taxInvoiceTinHint => '例如 C20880012345';

  @override
  String get taxInvoiceTinWrong => '一至两个字母，然后 8 至 12 位数字';

  @override
  String get taxInvoiceSst => 'SST 号码（可选）';

  @override
  String get taxInvoiceSstHint => '例如 W10-1808-32000001';

  @override
  String get taxInvoiceTooLong => '太长';

  @override
  String get taxInvoicePhone => '电话';

  @override
  String get taxInvoicePhoneHint => '例如 03-2282 3456';

  @override
  String get taxInvoicePhoneWrong => '请输入完整电话号码';

  @override
  String get taxInvoiceEmail => '电邮（可选）';

  @override
  String get taxInvoiceEmailHint => '例如 you@yourcompany.com';

  @override
  String get taxInvoiceEmailWrong => '请输入完整电邮地址';

  @override
  String get taxInvoiceAddress => '地址';

  @override
  String get taxInvoiceAddressHint => '例如 12 Jalan Ampang';

  @override
  String get taxInvoiceAddressMissing => '请输入地址';

  @override
  String get taxInvoiceAddress2 => '地址第 2 行（可选）';

  @override
  String get taxInvoiceAddress2Hint => '例如 Level 3, Menara ABC';

  @override
  String get taxInvoicePostcode => '邮编';

  @override
  String get taxInvoicePostcodeHint => '例如 50450';

  @override
  String get taxInvoicePostcodeWrong => '请输入 5 位邮编';

  @override
  String get taxInvoiceCity => '城市';

  @override
  String get taxInvoiceCityHint => '例如 Kuala Lumpur';

  @override
  String get taxInvoiceCityMissing => '请输入城市';

  @override
  String get taxInvoiceState => '州属';

  @override
  String get taxInvoiceStateChoose => '请选择州属';

  @override
  String get taxInvoiceNoEmail => '没有电邮，顾客只能扫描二维码取得发票。';

  @override
  String get taxInvoiceFootLine => '经理批准后发送至 MyInvois';

  @override
  String get taxInvoiceIssue => '开具税务发票';

  @override
  String taxInvoiceApprovalWhat(String number) {
    return '订单 $number 的完整税务发票';
  }

  @override
  String get taxInvoiceApprove => '批准税务发票';

  @override
  String get taxInvoiceRequested => '已申请税务发票';

  @override
  String get taxInvoiceRequestedUnpaid => '已申请税务发票。订单付款后开具。';

  @override
  String get taxInvoiceRequestedOffline => '已申请税务发票。本平板恢复联网后会收到发票号码。';

  @override
  String taxInvoiceIssuedToast(String invoice) {
    return '税务发票 $invoice 已开具';
  }

  @override
  String taxInvoiceNotIssuedToast(String number) {
    return '订单 $number：未开具税务发票';
  }

  @override
  String taxInvoiceInvalidToast(String number) {
    return '订单 $number：LHDN 拒绝了税务发票';
  }

  @override
  String taxInvoiceNotSentToast(String number) {
    return '订单 $number：税务发票未发送';
  }

  @override
  String get taxInvoiceSheetTitle => '税务发票';

  @override
  String get taxInvoiceStageRequested => '已申请';

  @override
  String get taxInvoiceWaitingConnection => '等待网络连接';

  @override
  String get taxInvoiceWaitingNumber => '等待发票号码';

  @override
  String get taxInvoiceUnpaid => '订单付款后开具';

  @override
  String get taxInvoiceIssued => '已开具';

  @override
  String get taxInvoiceChecking => 'LHDN 正在核查';

  @override
  String get taxInvoiceStuck => '尚未送达 LHDN。请经理在后台检查。';

  @override
  String get taxInvoiceValid => '有效';

  @override
  String get taxInvoiceInvalid => 'LHDN 已拒绝';

  @override
  String taxInvoiceErrorCodes(String codes) {
    return 'LHDN 代码：$codes';
  }

  @override
  String get taxInvoiceCorrect => '由经理在后台更正';

  @override
  String get taxInvoiceNotIssued => '未开具';

  @override
  String get taxInvoiceCancelled => '已取消';

  @override
  String get taxInvoiceCredited => '已开贷记单';

  @override
  String get taxInvoiceNotSent => '未发送';

  @override
  String get taxInvoiceAskAgain => '重新申请';

  @override
  String get taxInvoiceCustomerScans => '顾客扫码打开发票';

  @override
  String get taxInvoiceLhdnScan => '扫码向 LHDN 核实';

  @override
  String get taxInvoiceRefundNote => '退款单';

  @override
  String get taxInvoiceCreditNote => '贷记单';

  @override
  String get taxInvoiceReasonConsolidated => '此销售已在本月的电子发票中。';

  @override
  String get taxInvoiceReasonGeneralPublic => '此销售已有一般电子发票。';

  @override
  String get taxInvoiceReasonExists => '此订单已有税务发票。';

  @override
  String get taxInvoiceReasonCancelled => '订单已取消。';

  @override
  String get taxInvoiceReasonNotOffered => '本门店不开具税务发票。';

  @override
  String get taxInvoiceReasonNothingLeft => '没有可开票的金额。';

  @override
  String get taxInvoiceReasonGeneral => '服务器未接受。请经理在后台检查。';

  @override
  String get taxInvoiceOfferAbove => '超过 RM 10,000：请提供完整税务发票';

  @override
  String taxInvoiceMergeRefused(String from, String to) {
    return '$from 已申请税务发票，因此不能合并到 $to。';
  }
}
