<?php

use App\Analytics\Http\ContributionController;
use App\Analytics\Http\HabitsController;
use App\Analytics\Http\LifecycleController;
use App\Analytics\Http\LoyaltyController;
use App\Analytics\Http\ReachController;
use App\Analytics\Http\RecencyBandController;
use App\Analytics\LoyaltyMeasures;
use App\Automations\Http\AutomationBuilderController;
use App\Automations\Http\AutomationsController;
use App\Broadcasting\Http\WhatsappTemplatesController;
use App\Campaigns\Http\CampaignBuilderController;
use App\Campaigns\Http\CampaignPerformanceController;
use App\Campaigns\Http\CampaignsController;
use App\Campaigns\Http\CampaignStateController;
use App\Campaigns\Http\OldLinksController;
use App\Customer\Changes\Http\ChangeLogController;
use App\Customer\Content\Http\ContentController;
use App\Customer\Loyalty\Http\CashUsesController;
use App\Customer\Loyalty\Http\LoyaltySettingsController;
use App\Customer\Loyalty\Http\MemberPointsController;
use App\Customer\Members\Http\AddMemberController;
use App\Customer\Members\Http\MembersController;
use App\Customer\Members\Http\ReplacePhoneController;
use App\Customer\Members\Imports\Http\MemberImportsController;
use App\Customer\Messaging\Http\FakePhoneController;
use App\Customer\Messaging\Http\MessagingSettingsController;
use App\Customer\Orders\Http\TransactionsController;
use App\Customer\Referrals\Http\AllReferralsController;
use App\Customer\Referrals\Http\ReferralPerformanceController;
use App\Customer\Referrals\Http\ReferralRulesController;
use App\Customer\Referrals\Http\SaveReferralRulesRequest;
use App\Customer\Referrals\ReferralPerformance;
use App\Customer\Rewards\Http\RewardsController;
use App\Customer\Vouchers\Http\VoucherCodesController;
use App\Customer\Vouchers\Http\VoucherPerformanceController;
use App\Customer\Vouchers\Http\VouchersController;
use App\Customer\Vouchers\Http\VoucherSettingsController;
use App\Customer\Vouchers\Http\VoucherTestsController;
use App\Export\Http\WorkbookExportController;
use App\Home\Http\HomeController;
use App\Home\Http\NotificationsController;
use App\Home\Http\RecordOpening;
use App\Home\Http\SearchController;
use App\Home\Http\SetupController;
use App\Http\Middleware\LocaleCookie;
use App\Segments\Http\CompareController;
use App\Segments\Http\SegmentsController;
use App\Settings\Http\ProductsController;
use App\Warehouse\Http\SyncController;
use Illuminate\Routing\RedirectController;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

Route::post('/locale', [LocaleCookie::class, 'update'])->name('locale.update');

Route::middleware('auth')->group(function (): void {
    Route::middleware('can:cdp.view')->group(function (): void {
        Route::get('/', [HomeController::class, 'index'])->name('home');
        Route::get('/calendar', [HomeController::class, 'calendar'])->name('calendar');
        // Settings ▸ Products (HITL 3 group D, D1): read-only, for all staff.
        Route::get('/settings/products', [ProductsController::class, 'show'])->name('settings.products');
        Route::get('/members', [MembersController::class, 'index'])->name('members.index');
        // Who a Campaign can reach (CDP v1.1 gaps W6): All Members' Reachable drawer and the page it opens. Totals only.
        Route::get('/members/reachable', [ReachController::class, 'show'])->name('members.reachable');
        Route::get('/members/reachable/channels', [ReachController::class, 'channels'])->name('members.reachable.channels');
        // The top bar's data status (prototype v1.1 `wireSync`): Sync Now queues the CDP's build, or follows the one
        // queued or running already, for anyone signed in to the CDP.
        Route::post('/sync', [SyncController::class, 'store'])->name('sync.store');
        Route::get('/sync/runs/{run}', [SyncController::class, 'show'])->whereNumber('run')->name('sync.show');
        // The top bar's search and notifications (prototype v1.1 `wireSearch`, `wireBell`).
        Route::get('/search', SearchController::class)->name('search');
        Route::get('/notifications', [NotificationsController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/read', [NotificationsController::class, 'read'])->name('notifications.read');
        // The top bar's Export as Excel (prototype v1.1 `wireExport`): the cards as the page shows them, written on the
        // exports queue; the page polls the export, then downloads it. For anyone signed in to the CDP, but a page that
        // lists Members' personal details, which needs Export Members (HITL 110, App\Export\PageExportAccess).
        Route::post('/export/workbook', [WorkbookExportController::class, 'store'])->name('export.workbook');
        Route::get('/export/workbook/{export}', [WorkbookExportController::class, 'show'])->whereUuid('export')->name('export.workbook.show');
        Route::get('/export/workbook/{export}/file', [WorkbookExportController::class, 'download'])->whereUuid('export')->name('export.workbook.download');

        Route::middleware(['can:members.view_personal', 'can:members.edit'])->group(function (): void {
            Route::post('/members/{member}/do-not-market', [MembersController::class, 'doNotMarket'])->whereUuid('member')->name('members.do_not_market');
            Route::post('/members/{member}/allow-marketing', [MembersController::class, 'allowMarketing'])->whereUuid('member')->name('members.allow_marketing');
            // Replace Mobile Number (CDP v1.1 gaps W6): a code to the new number, which changes only once it is confirmed.
            Route::post('/members/{member}/phone/code', [ReplacePhoneController::class, 'start'])->whereUuid('member')->name('members.phone.start');
            Route::put('/members/{member}/phone', [ReplacePhoneController::class, 'confirm'])->whereUuid('member')->name('members.phone.confirm');
            // Add Member (HITL 61): send the code, then confirm it and add.
            Route::post('/members/add/code', [AddMemberController::class, 'start'])->name('members.add.start');
            Route::post('/members/add', [AddMemberController::class, 'confirm'])->name('members.add.confirm');
        });

        Route::middleware('can:members.view_personal')->group(function (): void {
            Route::get('/members/export', [MembersController::class, 'exportList'])->middleware('can:members.export')->name('members.export_list');
            // An anonymised Member's profile opens too, with their orders only (HITL 10b).
            Route::get('/members/{member}', [MembersController::class, 'show'])->whereUuid('member')->withTrashed()->name('members.show');
            Route::post('/members/{member}/export', [MembersController::class, 'export'])->whereUuid('member')->middleware('can:members.export')->name('members.export');
            Route::post('/members/{member}/anonymise', [MembersController::class, 'anonymise'])->whereUuid('member')->middleware('can:members.delete')->name('members.anonymise');
            Route::post('/members/{member}/points', [MemberPointsController::class, 'store'])->whereUuid('member')->middleware('can:points.adjust')->name('members.points.store');
            Route::put('/members/{member}/tier', [MemberPointsController::class, 'tier'])->whereUuid('member')->middleware('can:points.adjust')->name('members.tier.update');
        });

        // Import Members (HITL 60): Admins only.
        Route::middleware('can:importMembers')->group(function (): void {
            Route::get('/members/imports', [MemberImportsController::class, 'index'])->name('members.imports.index');
            Route::get('/members/imports/create', [MemberImportsController::class, 'create'])->name('members.imports.create');
            Route::post('/members/imports', [MemberImportsController::class, 'store'])->name('members.imports.store');
            Route::get('/members/imports/{import}/edit', [MemberImportsController::class, 'edit'])->whereNumber('import')->name('members.imports.edit');
            Route::put('/members/imports/{import}', [MemberImportsController::class, 'update'])->whereNumber('import')->name('members.imports.update');
            Route::delete('/members/imports/{import}', [MemberImportsController::class, 'destroy'])->whereNumber('import')->name('members.imports.destroy');
            Route::get('/members/imports/{import}/held', [MemberImportsController::class, 'held'])->whereNumber('import')->name('members.imports.held');
        });

        Route::middleware('can:loyalty.configure')->group(function (): void {
            // The Setup Guide (HITL 3 group A, A5): for staff who may take every step.
            Route::get('/setup', [SetupController::class, 'show'])->name('setup.show');
            Route::post('/setup/skip', [SetupController::class, 'skip'])->name('setup.skip');
            Route::post('/setup/{step}', [SetupController::class, 'toggle'])->name('setup.toggle');
            Route::get('/loyalty', [LoyaltySettingsController::class, 'show'])->name('loyalty.show');
            Route::get('/loyalty/edit/{part}', [LoyaltySettingsController::class, 'edit'])->whereIn('part', ['points', 'tiers'])->name('loyalty.edit');
            Route::put('/loyalty', [LoyaltySettingsController::class, 'update'])->name('loyalty.update');
            Route::post('/loyalty/edit/tiers/preview', [LoyaltySettingsController::class, 'preview'])->name('loyalty.preview');
            Route::delete('/loyalty/waiting', [LoyaltySettingsController::class, 'cancel'])->name('loyalty.cancel');
            // The Change Log (HITL 64): read-only, for Admins and Marketers.
            Route::get('/change-log', [ChangeLogController::class, 'index'])->name('change-log.index');
        });

        Route::get('/segments', [CompareController::class, 'index'])->name('segments.compare');
        Route::get('/segments/compare', [CompareController::class, 'sideBySide'])->name('segments.side-by-side');

        Route::middleware('can:segments.build')->group(function (): void {
            Route::get('/segments/library', [SegmentsController::class, 'index'])->name('segments.library');
            Route::get('/segments/create', [SegmentsController::class, 'create'])->name('segments.create');
            Route::post('/segments', [SegmentsController::class, 'store'])->name('segments.store');
            Route::post('/segments/preview', [SegmentsController::class, 'preview'])->name('segments.preview');
            Route::get('/segments/{segment}', [SegmentsController::class, 'show'])->whereNumber('segment')->middleware(RecordOpening::class.':segment')->name('segments.show');
            Route::get('/segments/{segment}/edit', [SegmentsController::class, 'edit'])->whereNumber('segment')->name('segments.edit');
            Route::put('/segments/{segment}', [SegmentsController::class, 'update'])->whereNumber('segment')->name('segments.update');
            Route::post('/segments/{segment}/archive', [SegmentsController::class, 'archive'])->whereNumber('segment')->name('segments.archive');
            Route::post('/segments/{segment}/restore', [SegmentsController::class, 'restore'])->whereNumber('segment')->name('segments.restore');
        });

        Route::middleware(['can:mobile_app', 'can:vouchers_rewards.manage'])->group(function (): void {
            Route::get('/vouchers', [VouchersController::class, 'index'])->name('vouchers.index');
            Route::get('/vouchers/create', [VouchersController::class, 'create'])->name('vouchers.create');
            Route::post('/vouchers', [VouchersController::class, 'store'])->name('vouchers.store');
            Route::get('/vouchers/{voucher}/edit', [VouchersController::class, 'edit'])->whereNumber('voucher')->name('vouchers.edit');
            Route::put('/vouchers/{voucher}', [VouchersController::class, 'update'])->whereNumber('voucher')->name('vouchers.update');
            Route::post('/vouchers/{voucher}/copy', [VouchersController::class, 'copy'])->whereNumber('voucher')->name('vouchers.copy');
            Route::post('/vouchers/{voucher}/pause', [VouchersController::class, 'pause'])->whereNumber('voucher')->name('vouchers.pause');
            Route::post('/vouchers/{voucher}/resume', [VouchersController::class, 'resume'])->whereNumber('voucher')->name('vouchers.resume');
            Route::post('/vouchers/{voucher}/end', [VouchersController::class, 'end'])->whereNumber('voucher')->name('vouchers.end');
            // Save as Draft (ADR-041 §3): a new Voucher, or a draft, as it is so far.
            Route::post('/vouchers/drafts', [VouchersController::class, 'saveDraft'])->name('vouchers.drafts.store');
            Route::put('/vouchers/{voucher}/draft', [VouchersController::class, 'saveDraft'])->whereNumber('voucher')->name('vouchers.drafts.update');
            Route::delete('/vouchers/{voucher}/draft', [VouchersController::class, 'destroy'])->whereNumber('voucher')->name('vouchers.drafts.destroy');
            Route::post('/vouchers/{voucher}/test', [VoucherTestsController::class, 'store'])->whereNumber('voucher')->name('vouchers.test');
            // A promo Voucher's code batches (ADR-050): Add Voucher Codes, and a batch's codes to hand out.
            Route::get('/vouchers/{voucher}/codes/create', [VoucherCodesController::class, 'create'])->whereNumber('voucher')->name('vouchers.codes.create');
            Route::post('/vouchers/{voucher}/codes', [VoucherCodesController::class, 'store'])->whereNumber('voucher')->name('vouchers.codes.store');
            Route::get('/vouchers/{voucher}/codes/{batch}/download', [VoucherCodesController::class, 'download'])->whereNumber(['voucher', 'batch'])->name('vouchers.codes.download');
            Route::get('/vouchers/settings', [VoucherSettingsController::class, 'show'])->name('vouchers.settings');
            Route::put('/vouchers/settings', [VoucherSettingsController::class, 'update'])->name('vouchers.settings.update');
            Route::get('/rewards', [RewardsController::class, 'index'])->name('rewards.index');
            Route::get('/rewards/create', [RewardsController::class, 'create'])->name('rewards.create');
            Route::post('/rewards', [RewardsController::class, 'store'])->name('rewards.store');
            Route::get('/rewards/{reward}', [RewardsController::class, 'edit'])->whereNumber('reward')->name('rewards.edit');
            Route::put('/rewards/{reward}', [RewardsController::class, 'update'])->whereNumber('reward')->name('rewards.update');
        });

        Route::middleware('can:broadcasts.send')->group(function (): void {
            // Dev only, while the fake gateway stands in (D14): a 404 otherwise.
            Route::get('/dev/fake-phone', [FakePhoneController::class, 'index'])->name('dev.fake-phone');
            Route::post('/dev/fake-phone/reject', [FakePhoneController::class, 'reject'])->name('dev.fake-phone.reject');
        });

        // Referrals (D5), a Mobile App product: Referral Performance and the rules for everyone, the rules edited by
        // staff who configure loyalty, and All Referrals, which names Members, for staff who see their personal data.
        Route::middleware('can:mobile_app')->group(function (): void {
            Route::get('/referrals', [ReferralPerformanceController::class, 'index'])->name('referrals.performance');
            Route::get('/referrals/performance/{measure}', [ReferralPerformanceController::class, 'show'])->whereIn('measure', array_keys(ReferralPerformance::MEASURES))->name('referrals.performance.measure');
            Route::get('/referrals/rules', [ReferralRulesController::class, 'show'])->name('referrals.rules');
            // The one-page form is retired (v1.1 `referral-rules.html`): an old link lands on the rules, where the programme's
            // switch acts at once and each section saves from its own dialog, with Undo.
            Route::redirect('/referrals/rules/edit', '/referrals/rules');
            Route::middleware('can:loyalty.configure')->group(function (): void {
                Route::put('/referrals/rules/programme', [ReferralRulesController::class, 'programme'])->name('referrals.rules.programme');
                Route::put('/referrals/rules/{section}', [ReferralRulesController::class, 'update'])->whereIn('section', array_keys(SaveReferralRulesRequest::SECTIONS))->name('referrals.rules.update');
                Route::post('/referrals/rules/undo/{entry}', [ReferralRulesController::class, 'undo'])->whereNumber('entry')->name('referrals.rules.undo');
            });
            Route::get('/referrals/all', [AllReferralsController::class, 'index'])->middleware('can:members.view_personal')->name('referrals.index');
        });

        // All Transactions (slice 12d): every order, live, for everyone (D3).
        Route::get('/transactions', [TransactionsController::class, 'index'])->name('transactions.index');
        Route::get('/transactions/export', [TransactionsController::class, 'export'])->name('transactions.export');
        Route::get('/transactions/{order}', [TransactionsController::class, 'show'])->whereNumber('order')->name('transactions.show');

        // Customer analytics (slice 12): totals only, read-only for everyone (D11).
        Route::get('/lifecycle', [LifecycleController::class, 'index'])->name('lifecycle.index');
        Route::get('/lifecycle/recency', [LifecycleController::class, 'recency'])->name('lifecycle.recency');
        Route::get('/lifecycle/acquisition-funnel', [LifecycleController::class, 'funnel'])->name('lifecycle.funnel');
        // A Recency band's drawer (CDP v1.1 gaps W20), read when a band row on Member Trends or Recency opens it.
        Route::get('/lifecycle/recency/bands/{stage}', RecencyBandController::class)->whereIn('stage', ['active', 'lapsing', 'at_risk', 'dormant'])->name('lifecycle.recency.band');
        Route::get('/lifecycle/{measure}', [LifecycleController::class, 'measure'])->name('lifecycle.measure');
        Route::get('/orders/contribution', [ContributionController::class, 'index'])->name('orders.contribution');
        Route::get('/orders/contribution/{measure}', [ContributionController::class, 'measure'])->whereIn('measure', ContributionController::MEASURES)->name('orders.contribution.measure');
        Route::get('/orders/habits', [HabitsController::class, 'index'])->name('orders.habits');
        // Member Orders is Member Contribution's figure: its page reads that reading, and goes back to Ordering Habits.
        Route::get('/orders/habits/member-orders', [ContributionController::class, 'measure'])->defaults('measure', 'member-orders')->name('orders.habits.member-orders');
        Route::get('/orders/habits/{measure}', [HabitsController::class, 'measure'])->whereIn('measure', HabitsController::MEASURES)->name('orders.habits.measure');
        Route::get('/loyalty/analytics', [LoyaltyController::class, 'index'])->name('loyalty.analytics');
        // Its figure pages (CDP v1.1 gaps W10), and Points Used's Cash Uses drawer, read when it opens.
        Route::get('/loyalty/performance/points-used/cash-uses', CashUsesController::class)->name('loyalty.performance.cash-uses');
        Route::get('/loyalty/performance/{measure}', [LoyaltyController::class, 'measure'])->whereIn('measure', array_keys(LoyaltyMeasures::MEASURES))->name('loyalty.performance.measure');
        // A tier's page (HITL 3 group C, C1), opened from Loyalty Performance's tier rows.
        Route::get('/loyalty/tiers/{tier}', [LoyaltyController::class, 'tier'])->where('tier', '[A-Z][A-Z0-9_]{0,29}')->name('loyalty.tier');
        Route::get('/vouchers/performance', [VoucherPerformanceController::class, 'index'])->middleware('can:mobile_app')->name('vouchers.performance');
        Route::get('/vouchers/performance/{measure}', [VoucherPerformanceController::class, 'show'])->middleware('can:mobile_app')->whereIn('measure', array_keys(VoucherPerformanceController::MEASURES))->name('vouchers.performance.measure');
        // A Voucher's page opens from Voucher Performance for everyone who sees it (HITL 53); its actions stay with staff who manage Vouchers.
        Route::get('/vouchers/{voucher}', [VouchersController::class, 'show'])->middleware(['can:mobile_app', RecordOpening::class.':voucher'])->whereNumber('voucher')->name('vouchers.show');

        // Campaigns and Automations (prototype v1.1): the one way to reach Members. Their lists and pages, with their
        // results, are read-only for everyone (slice 11, D10).
        Route::get('/campaigns', [CampaignsController::class, 'index'])->name('campaigns.index');
        // Campaign Performance and its five figure pages (prototype v1.1, K9): analytics, read-only for everyone.
        Route::get('/campaigns/performance', [CampaignPerformanceController::class, 'index'])->name('campaigns.performance');
        Route::get('/campaigns/performance/{measure}', [CampaignPerformanceController::class, 'show'])->name('campaigns.performance.measure');
        Route::get('/campaigns/{campaign}', [CampaignsController::class, 'show'])->whereNumber('campaign')->middleware(RecordOpening::class.':campaign')->name('campaigns.show');
        Route::get('/automations', [AutomationsController::class, 'index'])->name('automations.index');
        Route::get('/automations/{automation}', [AutomationsController::class, 'show'])->whereNumber('automation')->middleware(RecordOpening::class.':automation')->name('automations.show');
        // Old links to the midfi pages (K10): each to the v1.1 page nearest it, for GET only, so a form posted to a
        // retired page is refused, not redirected. A send has no page of its own: its Campaign's page has it in its
        // Breakdown, an Automation's run is on the Automation's.
        $oldLink = fn (string $from, string $to): RoutingRoute => Route::get($from, RedirectController::class)->defaults('destination', $to)->defaults('status', 302);
        $oldLink('/broadcasts', '/campaigns');
        Route::get('/broadcasts/{broadcast}', [OldLinksController::class, 'broadcast'])->whereNumber('broadcast');
        $oldLink('/campaigns/{campaign}/broadcasts/{rest}', '/campaigns/{campaign}')->whereNumber('campaign')->where('rest', '[0-9]+(/edit)?|create');
        $oldLink('/campaigns/{campaign}/edit', '/campaigns/{campaign}')->whereNumber('campaign');
        $oldLink('/automations/create', '/automations/build');
        $oldLink('/automations/{automation}/edit', '/automations/{automation}/build')->whereNumber('automation');
        $oldLink('/sms-templates/{rest?}', '/messaging/templates')->where('rest', 'create|[0-9]+');
        // Results Settings is retired (HITL 103): its Food Cost % fed only the Broadcast page's gross profit.
        $oldLink('/results-settings', '/campaigns/performance');

        Route::middleware('can:campaigns.manage')->group(function (): void {
            // Add Campaign and the builder (K5).
            Route::get('/campaigns/create', [CampaignBuilderController::class, 'goals'])->name('campaigns.create');
            Route::get('/campaigns/build', [CampaignBuilderController::class, 'build'])->name('campaigns.build');
            Route::get('/campaigns/{campaign}/build', [CampaignBuilderController::class, 'resume'])->whereNumber('campaign')->name('campaigns.drafts.edit');
            Route::post('/campaigns/drafts', [CampaignBuilderController::class, 'saveDraft'])->name('campaigns.drafts.store');
            Route::put('/campaigns/{campaign}/draft', [CampaignBuilderController::class, 'saveDraft'])->whereNumber('campaign')->name('campaigns.drafts.update');
            Route::delete('/campaigns/{campaign}/draft', [CampaignBuilderController::class, 'destroy'])->whereNumber('campaign')->name('campaigns.drafts.destroy');
            Route::put('/campaigns/{campaign}/plan', [CampaignBuilderController::class, 'saveChanges'])->whereNumber('campaign')->name('campaigns.plan.update');
            Route::post('/campaigns/launch', [CampaignBuilderController::class, 'launch'])->name('campaigns.launch');
            Route::post('/campaigns/{campaign}/launch', [CampaignBuilderController::class, 'launch'])->whereNumber('campaign')->name('campaigns.drafts.launch');
            Route::post('/campaigns/reach', [CampaignBuilderController::class, 'reach'])->name('campaigns.reach');
            Route::post('/campaigns/build/test', [CampaignBuilderController::class, 'test'])->name('campaigns.build.test');
            // A Campaign's state (prototype v1.1, K1).
            Route::post('/campaigns/{campaign}/pause', [CampaignStateController::class, 'pause'])->whereNumber('campaign')->name('campaigns.pause');
            Route::post('/campaigns/{campaign}/resume', [CampaignStateController::class, 'resume'])->whereNumber('campaign')->name('campaigns.resume');
            Route::post('/campaigns/{campaign}/end', [CampaignStateController::class, 'end'])->whereNumber('campaign')->name('campaigns.end');
            Route::post('/campaigns/{campaign}/cancel', [CampaignStateController::class, 'cancel'])->whereNumber('campaign')->name('campaigns.cancel');
            Route::post('/campaigns/{campaign}/follow-up', [CampaignStateController::class, 'followUp'])->whereNumber('campaign')->name('campaigns.follow_up');
            Route::put('/campaigns/{campaign}/promotion-spend', [CampaignStateController::class, 'promotionSpend'])->whereNumber('campaign')->name('campaigns.promotion_spend');

            // The builder's automation mode (K8b).
            Route::get('/automations/build', [AutomationBuilderController::class, 'build'])->name('automations.build');
            Route::get('/automations/{automation}/build', [AutomationBuilderController::class, 'edit'])->whereNumber('automation')->name('automations.edit');
            Route::post('/automations', [AutomationBuilderController::class, 'store'])->name('automations.store');
            Route::put('/automations/{automation}', [AutomationBuilderController::class, 'update'])->whereNumber('automation')->name('automations.update');
            Route::post('/automations/reach', [AutomationBuilderController::class, 'reach'])->name('automations.reach');
            Route::post('/automations/{automation}/pause', [AutomationsController::class, 'pause'])->whereNumber('automation')->name('automations.pause');
            Route::post('/automations/{automation}/resume', [AutomationsController::class, 'resume'])->whereNumber('automation')->name('automations.resume');

            // Messaging Setup (K4): four tabs, each its own page; the sidebar's item opens the first.
            Route::redirect('/messaging', '/messaging/templates')->name('messaging.show');
            Route::get('/messaging/templates', [WhatsappTemplatesController::class, 'index'])->name('messaging.templates');
            Route::get('/messaging/templates/create', [WhatsappTemplatesController::class, 'create'])->name('messaging.templates.create');
            Route::post('/messaging/templates', [WhatsappTemplatesController::class, 'store'])->name('messaging.templates.store');
            Route::get('/messaging/templates/{template}', [WhatsappTemplatesController::class, 'edit'])->whereNumber('template')->name('messaging.templates.edit');
            Route::put('/messaging/templates/{template}', [WhatsappTemplatesController::class, 'update'])->whereNumber('template')->name('messaging.templates.update');
            Route::get('/messaging/rules', [MessagingSettingsController::class, 'rules'])->name('messaging.rules');
            Route::put('/messaging/rules', [MessagingSettingsController::class, 'update'])->name('messaging.update');
            Route::get('/messaging/credits', [MessagingSettingsController::class, 'credits'])->name('messaging.credits');
            Route::get('/messaging/test-phones', [MessagingSettingsController::class, 'testPhones'])->name('messaging.test-phones');
            Route::post('/messaging/test-phones', [MessagingSettingsController::class, 'addTestPhone'])->name('messaging.test-phones.store');
            Route::patch('/messaging/test-phones/{phone}', [MessagingSettingsController::class, 'preselectTestPhone'])->whereNumber('phone')->name('messaging.test-phones.update');
            Route::delete('/messaging/test-phones/{phone}', [MessagingSettingsController::class, 'removeTestPhone'])->whereNumber('phone')->name('messaging.test-phones.destroy');
            Route::post('/messaging/test-phones/{phone}/restore', [MessagingSettingsController::class, 'restoreTestPhone'])->whereNumber('phone')->name('messaging.test-phones.restore');

            // Banners and Pop-ups (D6): what Members see when they open the Mobile App or the Mini Program. No record
            // page: a row opens the editor.
            Route::get('/content', [ContentController::class, 'index'])->name('content.index');
            Route::get('/content/create', [ContentController::class, 'create'])->name('content.create');
            Route::post('/content', [ContentController::class, 'store'])->name('content.store');
            Route::whereNumber('item')->group(function (): void {
                Route::get('/content/{item}/edit', [ContentController::class, 'edit'])->name('content.edit');
                Route::put('/content/{item}', [ContentController::class, 'update'])->name('content.update');
                Route::put('/content/{item}/shown', [ContentController::class, 'shown'])->name('content.shown');
                Route::post('/content/{item}/move', [ContentController::class, 'move'])->name('content.move');
                Route::delete('/content/{item}', [ContentController::class, 'destroy'])->name('content.destroy');
            });
        });
    });
});
