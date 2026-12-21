<?php

/**
 * The UI tests' databases: a fixed Hungry House (Tenant 3), the same at the start of every run.
 *
 * The data is built once into three template databases (`<name>_template`), then each run's databases are copied from
 * them, which takes well under a second. The templates are built again when a migration, a seeder, the warehouse's
 * contract or this file changes, and on a new day, since the seeders date their data back from today.
 *
 * The data: MemberSeeder's 200 Members and their orders, a loyalty programme in force since before the first order
 * with every order's points settled as POS would have and some taken off bills, VoucherSeeder's and RewardSeeder's
 * vouchers and rewards with a few exchanges (W10), a year of one Voucher's uses (W9), the
 * Members' rhythms, a few referrals (D5), two banners and a pop-up (D6), and the warehouse's CDP marts made from all of it, as dbt would build them
 * tonight.
 *
 * Playwright's global setup runs it with the UI server's environment (tests/ui/server.ts):
 *
 *     php tests/ui/database.php
 */

use App\Automations\AutomationRun;
use App\Automations\AutomationSwitch;
use App\Automations\AutomationTiming;
use App\Automations\AutomationTrigger;
use App\Automations\Builder\AutomationBuilder;
use App\Automations\Builder\AutomationPlan;
use App\Automations\RunAutomation;
use App\Broadcasting\BroadcastStatus;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Campaigns\Builder\CampaignBuilder;
use App\Campaigns\Builder\CampaignPlan;
use App\Campaigns\Builder\PlanMessage;
use App\Campaigns\Campaign;
use App\Campaigns\CampaignGoal;
use App\Campaigns\CampaignLifecycle;
use App\Campaigns\CampaignStatus;
use App\Campaigns\CampaignTiming;
use App\Campaigns\Repeat;
use App\Customer\BusinessDay;
use App\Customer\Content\Content;
use App\Customer\Content\ContentButton;
use App\Customer\Content\ContentDraft;
use App\Customer\Content\ContentKind;
use App\Customer\Content\ContentPlatform;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\MemberPoints;
use App\Customer\Loyalty\PointsLedger;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Members\Channel;
use App\Customer\Members\ConsentRequestVia;
use App\Customer\Members\ConsentSource;
use App\Customer\Members\DoNotDirectMarket;
use App\Customer\Members\Member;
use App\Customer\Members\MemberConsent;
use App\Customer\Moments\MomentKind;
use App\Customer\Moments\Moments;
use App\Customer\Moments\StageRule;
use App\Customer\Offers\IssueSource;
use App\Customer\Orders\PosOrder;
use App\Customer\Referrals\Referral;
use App\Customer\Referrals\ReferralCheck;
use App\Customer\Referrals\ReferralReward;
use App\Customer\Referrals\Referrals;
use App\Customer\Referrals\ReferralTerms;
use App\Customer\Reservations\Reservation;
use App\Customer\Rewards\ExchangeReward;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\MemberVoucherStatus;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherWallets;
use App\Customer\Whatsapp\WhatsappDelivery;
use App\Customer\Whatsapp\WhatsappDeliveryStatus;
use App\Customer\Whatsapp\WhatsappMessage;
use App\Messaging\Fill;
use App\Messaging\FillSource;
use App\Messaging\MessageChannel;
use App\Messaging\Whatsapp\HeaderType;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;
use App\Models\User;
use App\Segments\Segment;
use App\Tenancy\CurrentTenant;
use App\Warehouse\WarehouseDatabase;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\MemberSeeder;
use Database\Seeders\RewardSeeder;
use Database\Seeders\VoucherSeeder;
use Database\Seeders\WhatsappTemplateSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Finder\Finder;
use Tests\Support\WarehouseMarts;

const TENANT_ID = 3;
const TIMEZONE = 'Asia/Kuala_Lumpur';
// Two Vouchers nothing gives yet, Ready and Scheduled (stagedVouchers).
const READY_VOUCHER = 'Tea Time RM8 Off';
const SCHEDULED_VOUCHER = 'Year End RM15 Off';
// Two drafts saved with terms the builder no longer offers, which it keeps (storedTermsVouchers).
const DAYS_45_VOUCHER = 'Forty-Five Days RM3 Off';
const BONUS_MIN_SPEND_VOUCHER = 'Double Points over RM30';
// Given out and used week by week for the last year (voucherUses).
const USED_VOUCHER = 'Lunch RM4 Off';
/** The points a seeded cash use takes off a bill (W10): RM2 at the programme's default rate. */
const CASH_POINTS = 200;

$app = dirname(__DIR__, 2);
require $app.'/vendor/autoload.php';

/** The run's database for each setting, as the UI server's environment names them. */
$databases = [];
foreach (['DB_DATABASE', 'DB_CUSTOMER_DATABASE', 'WAREHOUSE_DATABASE'] as $setting) {
    $name = getenv($setting);
    if (! is_string($name) || ! str_ends_with($name, '_ui')) {
        fwrite(STDERR, "{$setting} must name a UI test database (…_ui); run this through `pnpm test:ui`.\n");
        exit(1);
    }
    $databases[$setting] = $name;
    // The app is booted on the templates: only they are migrated and seeded.
    putenv("{$setting}={$name}_template");
    $_ENV[$setting] = $_SERVER[$setting] = "{$name}_template";
}

$laravel = require $app.'/bootstrap/app.php';
$laravel->make(Kernel::class)->bootstrap();

$server = config('database.connections.'.config('database.default'));
$postgres = new PDO(
    sprintf('pgsql:host=%s;port=%s;dbname=postgres', $server['host'], $server['port']),
    $server['username'],
    $server['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$fingerprint = fingerprint($app);
$stale = collect($databases)->contains(fn (string $name): bool => comment($postgres, "{$name}_template") !== $fingerprint);

if ($stale) {
    $started = microtime(true);
    foreach ($databases as $name) {
        $postgres->exec("drop database if exists \"{$name}_template\" with (force)");
        $postgres->exec("create database \"{$name}_template\"");
    }
    build();
    DB::purge();
    foreach (array_keys(config('database.connections')) as $connection) {
        DB::purge($connection);
    }
    foreach ($databases as $name) {
        $postgres->exec("comment on database \"{$name}_template\" is ".$postgres->quote($fingerprint));
    }
    fwrite(STDOUT, sprintf("UI test data built in %.1f s.\n", microtime(true) - $started));
}

foreach ($databases as $name) {
    $postgres->exec("drop database if exists \"{$name}\" with (force)");
    $postgres->exec("create database \"{$name}\" template \"{$name}_template\"");
}

// The records the pages about one record open, on the last line for the global setup: the same in the copies.
fwrite(STDOUT, json_encode(CurrentTenant::run(TENANT_ID, fn (): array => samples()))."\n");

/**
 * What the data is made from, and today: the templates are built again when any of it changes.
 */
function fingerprint(string $app): string
{
    // The seeders' data, and what else writes data as the seed runs: Genie's Prebuilt Segments (their rules and names)
    // and the Beely starter templates' text.
    $files = Finder::create()->files()->in([$app.'/database/migrations', $app.'/database/seeders', $app.'/database/factories', $app.'/resources/segments'])->sortByName();
    $hash = hash_init('sha256');
    foreach ($files as $file) {
        hash_update($hash, $file->getRelativePathname()."\0".$file->getContents());
    }
    $runnerMigrations = glob(dirname($app, 2).'/data-pipeline/runner/migrations/*.sql') ?: [];
    sort($runnerMigrations);
    $data = [$app.'/app/Segments/PrebuiltSegments.php', $app.'/app/Broadcasting/Whatsapp/StarterTemplate.php'];
    foreach ([__FILE__, $app.'/tests/Support/WarehouseMarts.php', dirname($app, 2).'/'.WarehouseMarts::CONTRACT, ...$data, ...$runnerMigrations] as $path) {
        hash_update($hash, $path."\0".file_get_contents($path));
    }
    hash_update($hash, CarbonImmutable::now(TIMEZONE)->toDateString());

    return hash_final($hash);
}

function comment(PDO $postgres, string $database): ?string
{
    $statement = $postgres->prepare("select shobj_description(oid, 'pg_database') from pg_database where datname = ?");
    $statement->execute([$database]);
    $comment = $statement->fetchColumn();

    return is_string($comment) ? $comment : null;
}

/**
 * @return array<string, string>
 */
function samples(): array
{
    $customer = DB::connection(CustomerDatabase::CONNECTION);
    $member = $customer->table('pos_orders')->where('tenant_id', TENANT_ID)->whereNotNull('member_id')
        ->groupBy('member_id')->orderByRaw('count(*) desc, member_id')->value('member_id');

    $consented = $customer->table('member_current_consents')->where('tenant_id', TENANT_ID)->where('granted', true)
        ->where('member_id', '!=', $member)->orderBy('member_id')->value('member_id');

    return array_map('strval', [
        'member' => $member,
        // Its Member ID, which the Change Log names it by (HITL 64).
        'memberCode' => $customer->table('members')->where('id', $member)->value('code'),
        'order' => $customer->table('pos_orders')->where('member_id', $member)->where('points_earned', '>', 0)->orderByDesc('completed_at')->value('id'),
        'segment' => DB::table('segments')->where('tenant_id', TENANT_ID)->orderBy('id')->value('id'),
        // The Segment the Birthday Treat Automation reaches, for its Used In (F3).
        'segmentAutomated' => DB::table('segments')->where('tenant_id', TENANT_ID)->where('prebuilt_key', 'birthday_this_month')->value('id'),
        'voucher' => $customer->table('vouchers')->where('tenant_id', TENANT_ID)->orderBy('id')->value('id'),
        'reward' => $customer->table('rewards')->where('tenant_id', TENANT_ID)->orderBy('id')->value('id'),
        // Ready: started, never issued, nothing gives it; Scheduled: its first day two weeks out (HITL 104, F5).
        'voucherReady' => $customer->table('vouchers')->where('tenant_id', TENANT_ID)->where('name', READY_VOUCHER)->value('id'),
        'voucherScheduled' => $customer->table('vouchers')->where('tenant_id', TENANT_ID)->where('name', SCHEDULED_VOUCHER)->value('id'),
        // Drafts the builder keeps a stored term of: 45 days from issue; a Bonus Points Minimum Spend and Copies per Member.
        'voucher45Days' => $customer->table('vouchers')->where('tenant_id', TENANT_ID)->where('name', DAYS_45_VOUCHER)->value('id'),
        'voucherBonusMinSpend' => $customer->table('vouchers')->where('tenant_id', TENANT_ID)->where('name', BONUS_MIN_SPEND_VOUCHER)->value('id'),
        // Birthday RM10 Off, which the Birthday Treat Automation gives, for the Voucher page's links and Campaigns tab.
        'voucherAutomated' => $customer->table('vouchers')->where('tenant_id', TENANT_ID)->where('name', 'Birthday RM10 Off')->value('id'),
        // An open Voucher no other journey pauses and no Automation gives, for Send to Test Members (HITL 63).
        'testable' => $customer->table('vouchers')->where('tenant_id', TENANT_ID)->where('status', 'active')->whereNull('ended_at')
            ->whereNotIn('name', [READY_VOUCHER, SCHEDULED_VOUCHER])
            ->whereNotIn('id', DB::table('automations')->where('tenant_id', TENANT_ID)->whereNotNull('voucher_id')->pluck('voucher_id'))
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', CarbonImmutable::now(TIMEZONE)->toDateString()))
            ->orderByDesc('id')->value('id'),
        // Another Member with consent, for a journey that withdraws it (HITL 10a).
        'consented' => $consented,
        // A regular with more than one delivery address (HITL 11).
        'addressed' => $customer->table('member_addresses')->where('tenant_id', TENANT_ID)->groupBy('member_id')
            ->havingRaw('count(*) > 1')->orderBy('member_id')->value('member_id'),
        // A third Member with orders, for the journey that anonymises them (HITL 10b).
        'anonymisable' => $customer->table('pos_orders')->where('tenant_id', TENANT_ID)->whereNotNull('member_id')
            ->whereNotIn('member_id', [$member, $consented])->orderBy('member_id')->value('member_id'),
        // An order of a Guest's, for the order page's Customer link (v1.1 `entityLinks`).
        'guestOrder' => $customer->table('pos_orders')->where('tenant_id', TENANT_ID)->whereNull('member_id')->orderByDesc('completed_at')->orderByDesc('id')->value('id'),
        // A Member with orders who referred no one, for the Referrals tab's empty card (v1.1 `refPanel`).
        'unreferred' => $customer->table('members')->where('tenant_id', TENANT_ID)->whereNull('deleted_at')
            ->whereNotIn('id', $customer->table('referrals')->where('tenant_id', TENANT_ID)->select('referrer_id'))
            ->whereIn('id', $customer->table('pos_orders')->where('tenant_id', TENANT_ID)->whereNotNull('member_id')->select('member_id'))
            ->whereNotIn('id', [$member, $consented])->orderBy('id')->value('id'),
        // The referrer with the most friends, for the Referrals tab (D5).
        'referrer' => $customer->table('referrals')->where('tenant_id', TENANT_ID)->groupBy('referrer_id')
            ->orderByRaw('count(*) desc, referrer_id')->value('referrer_id'),
        // The first banner, for its editor (D6).
        'banner' => $customer->table('content_items')->where('tenant_id', TENANT_ID)->where('kind', 'banner')->orderBy('position')->value('id'),
        // A Win Back draft by SMS, half done, for the Campaign page (K6).
        'campaignDraft' => DB::table('campaigns')->where('tenant_id', TENANT_ID)->where('status', 'draft')->orderBy('id')->value('id'),
        // Weekend Win Back, scheduled a week out, for Edit (K6c).
        'campaignScheduled' => DB::table('campaigns')->where('tenant_id', TENANT_ID)->where('status', 'scheduled')->orderBy('id')->value('id'),
        // Win Back This Week, its one send out 3 days ago, for Make It Automatic (K8b).
        'campaignSent' => DB::table('campaigns')->where('tenant_id', TENANT_ID)->where('status', 'running')->orderBy('id')->value('id'),
        // A Campaign in each state the page draws its own way (W12): an announcement sending now, one paused mid-send,
        // one ended, and a self-promote one.
        'campaignSending' => DB::table('campaigns')->where('tenant_id', TENANT_ID)->where('name', 'New Menu Launch')->value('id'),
        'campaignPaused' => DB::table('campaigns')->where('tenant_id', TENANT_ID)->where('name', 'Come Back Treat')->value('id'),
        'campaignEnded' => DB::table('campaigns')->where('tenant_id', TENANT_ID)->where('name', 'October Comeback')->value('id'),
        'campaignSelfPromote' => DB::table('campaigns')->where('tenant_id', TENANT_ID)->where('name', 'Sign-up Code Drop')->value('id'),
        'campaignWhatsapp' => DB::table('campaigns')->where('tenant_id', TENANT_ID)->where('name', 'Lunch Rush Reminder')->value('id'),
        // Welcome New Members, on, for Edit Automation (K8b).
        'automation' => DB::table('automations')->where('tenant_id', TENANT_ID)->where('trigger', 'welcome')->value('id'),
        // Welcome to Your New Tier, off, for the Automation page's Off state (K8c).
        'automationOff' => DB::table('automations')->where('tenant_id', TENANT_ID)->where('trigger', 'tier_up')->value('id'),
        // Birthday Treat, on and sending for 75 days, for the Automation page's results (K8c).
        'automationSent' => DB::table('automations')->where('tenant_id', TENANT_ID)->where('trigger', 'birthday')->value('id'),
        // The first WhatsApp template, Tea-time offer, for its editor (K4).
        'whatsappTemplate' => DB::table('whatsapp_templates')->where('tenant_id', TENANT_ID)->orderBy('id')->value('id'),
    ]);
}

function build(): void
{
    foreach ([
        ['schemas:prepare', []],
        ['migrate:fresh', ['--force' => true]],
        ['schemas:prepare', ['--database' => CustomerDatabase::CONNECTION]],
        ['migrate:fresh', ['--database' => CustomerDatabase::CONNECTION, '--path' => 'database/migrations/customer', '--force' => true]],
        ['db:seed', ['--class' => MemberSeeder::class, '--force' => true]],
    ] as [$command, $options]) {
        artisan($command, $options);
    }

    CurrentTenant::run(TENANT_ID, function (): void {
        loyalty();
    });

    artisan('db:seed', ['--class' => VoucherSeeder::class, '--force' => true]);
    artisan('db:seed', ['--class' => RewardSeeder::class, '--force' => true]);
    artisan('db:seed', ['--class' => WhatsappTemplateSeeder::class, '--force' => true]);

    CurrentTenant::run(TENANT_ID, function (): void {
        rewardExchanges();
        referrals();
        appPush();
        doNotMarket();
        noConsent();
        content();
        campaigns();
        stagedVouchers();
        storedTermsVouchers();
        voucherUses();
        campaignStates();
        whatsappFailures();
    });

    artisan('rhythms:rebuild', []);

    CurrentTenant::run(TENANT_ID, function (): void {
        warehouse(CarbonImmutable::now(TIMEZONE)->startOfDay());
    });
}

/**
 * A Win Back draft by SMS to the first Segment, saved before its When: the Campaign page's Set So Far (K6); Weekend
 * Win Back, scheduled; Win Back This Week, sent 3 days ago, so running; the Welcome Automation by SMS, on (K8b), and
 * the New Tier one, off (K8c), the Lapsed member one left to set up.
 */
function campaigns(): void
{
    $staff = User::query()->where('tenant_id', TENANT_ID)->orderBy('id')->firstOrFail();
    $plan = new CampaignPlan(
        name: 'Win Back Lapsing Members',
        goal: CampaignGoal::WinBack,
        segmentId: Segment::query()->orderBy('id')->value('id'),
        channels: [MessageChannel::Sms],
        smsBody: 'We miss you. Come back this week for your favourites!',
        step: 4,
    );

    Campaign::query()->create(['name' => $plan->name, 'goal' => $plan->goal, 'status' => CampaignStatus::Draft, 'draft' => $plan->toArray(), 'created_by' => $staff->id]);

    // Scheduled a week out, for its page and Edit (K6c).
    app(CampaignBuilder::class)->launch($staff->id, new CampaignPlan(
        name: 'Weekend Win Back',
        goal: CampaignGoal::WinBack,
        segmentId: Segment::query()->orderBy('id')->value('id'),
        channels: [MessageChannel::Sms],
        smsBody: 'We miss you. Come back this weekend for your favourites!',
        when: 'later',
        sendOn: BusinessDay::today()->addDays(7)->toDateString(),
        sendTime: '11:30',
        step: 5,
    ), null);

    // Scheduled, then its send recorded as gone out 3 days ago: a Win Back with a send out, whose page has Next Step
    // and Make It Automatic (K8b). No messages are delivered, so its results are empty.
    [$sent, $send] = app(CampaignBuilder::class)->launch($staff->id, new CampaignPlan(
        name: 'Win Back This Week',
        goal: CampaignGoal::WinBack,
        segmentId: Segment::query()->orderBy('id')->value('id'),
        channels: [MessageChannel::Sms],
        smsBody: 'We miss you. Come back this week for 10% off your favourites!',
        when: 'later',
        sendOn: BusinessDay::today()->addDays(7)->toDateString(),
        sendTime: '11:30',
        step: 5,
    ), null);
    $sentAt = CarbonImmutable::now()->subDays(3);
    $send?->forceFill([
        'status' => BroadcastStatus::Sent, 'recipients' => 0, 'send_at' => $sentAt, 'started_at' => $sentAt, 'sent_at' => $sentAt, 'finished_at' => $sentAt,
    ])->save();
    CampaignLifecycle::settle($sent->id);

    welcomeNewMembers($staff);

    // Turned off: the Automation page's Off state and All Automations' Off tab (K8c).
    $tierUp = app(AutomationBuilder::class)->turnOn($staff->id, new AutomationPlan(
        name: 'Welcome to Your New Tier',
        trigger: AutomationTrigger::TierUp,
        timing: AutomationTiming::RightAway,
        message: new PlanMessage(channels: [MessageChannel::Sms], smsBody: 'You have reached a new tier. Enjoy its perks on your next visit!'),
        smsOwn: true,
        step: 4,
    ));
    app(AutomationSwitch::class)->turnOff($staff->id, $tierUp);

    birthdayTreat($staff);
    alerts($staff);
}

/**
 * The top bar's notifications (W3b) beyond what the other data raises (a scheduled send, Members slipping, the
 * WhatsApp templates waiting and rejected): Weekday Lunch Club, weekly, ending in 5 days; and Birthday RM10 Off near
 * its total cap, which is set just above the copies its Automation has given.
 */
function alerts(User $staff): void
{
    Campaign::query()->create([
        'name' => 'Weekday Lunch Club',
        'goal' => CampaignGoal::WinBack,
        'status' => CampaignStatus::Scheduled,
        'timing' => CampaignTiming::Repeating,
        'repeat' => Repeat::Weekly,
        'starts_on' => BusinessDay::today()->addDay()->toDateString(),
        'ends_on' => BusinessDay::today()->addDays(5)->toDateString(),
        'created_by' => $staff->id,
    ]);

    $voucher = Voucher::query()->where('name', 'Birthday RM10 Off')->firstOrFail();
    $copies = $voucher->copies()->count();

    if ($copies > 0) {
        $voucher->forceFill(['cap_total' => (int) ceil($copies / 0.95)])->save();
    }
}

/**
 * Welcome New Members, by SMS, on since 125 days ago (K8b; K9 reads its runs): run by the engine as four Members
 * joined, about 120, 20, 12 and 5 days ago, so Campaign Performance's comparison has a run in the 91 days before.
 * Members who joined in its time, with SMS consent, not the one most other pages open.
 */
function welcomeNewMembers(User $staff): void
{
    $customer = DB::connection(CustomerDatabase::CONNECTION);
    $today = BusinessDay::today();
    $mostOrders = $customer->table('pos_orders')->where('tenant_id', TENANT_ID)->whereNotNull('member_id')
        ->groupBy('member_id')->orderByRaw('count(*) desc, member_id')->value('member_id');
    $joiners = $customer->table('members')->where('tenant_id', TENANT_ID)->whereNull('deleted_at')->where('id', '!=', $mostOrders)
        ->whereBetween('created_at', [$today->subDays(124)->startOfDay(), $today->subDays(2)->startOfDay()])
        ->whereExists(fn ($consent) => $consent->from('member_current_consents')->whereColumn('member_current_consents.member_id', 'members.id')
            ->where('channel', 'sms')->where('granted', true))
        ->orderBy('created_at')->get(['id', 'created_at'])
        ->map(fn (object $member): array => ['id' => $member->id, 'daysAgo' => (int) BusinessDay::on(CarbonImmutable::parse($member->created_at))->diffInDays($today)]);
    // Those who joined nearest 120, 20, 12 and 5 days ago.
    $joiners = collect([120, 20, 12, 5])->map(fn (int $target): array => $joiners->sortBy(fn (array $joiner): int => abs($joiner['daysAgo'] - $target))->first())
        ->unique('id')->values();

    clockAt($today, 125, '09:00');
    $welcome = app(AutomationBuilder::class)->turnOn($staff->id, new AutomationPlan(
        name: 'Welcome New Members',
        trigger: AutomationTrigger::Welcome,
        timing: AutomationTiming::RightAway,
        message: new PlanMessage(channels: [MessageChannel::Sms], smsBody: 'Welcome to Hungry House! Show this at the counter for a free drink.'),
        smsOwn: true,
        step: 4,
    ));

    foreach ($joiners as $joiner) {
        clockAt($today, $joiner['daysAgo'], '12:00');
        app(Moments::class)->record(TENANT_ID, $joiner['id'], MomentKind::Joined, $today->subDays($joiner['daysAgo']));
        clockAt($today, $joiner['daysAgo'], '12:05');
        app()->call([new RunAutomation(TENANT_ID, $welcome->id), 'handle']);
    }

    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
}

/**
 * Sets the clock to a time some days before today, in business time, as the engine saw it then.
 */
function clockAt(CarbonImmutable $today, int $daysAgo, string $time): void
{
    $now = CarbonImmutable::parse($today->subDays($daysAgo)->toDateString().' '.$time, BusinessDay::TIMEZONE);
    CarbonImmutable::setTestNow($now);
    Carbon::setTestNow($now);
}

/**
 * A Campaign in each state the Campaign page draws its own way (W12): New Menu Launch, an announcement whose send
 * started 20 minutes ago and is still going out; Come Back Treat, its send going out since yesterday, paused; October
 * Comeback, sent 10 days ago and ended; Sign-up Code Drop, self-promote with Lunch RM4 Off on Instagram since 5 days
 * ago. Their sends deliver nothing, so their figures are empty. None is named with "win", which the search's journey
 * counts.
 */
function campaignStates(): void
{
    $staff = User::query()->where('tenant_id', TENANT_ID)->orderBy('id')->firstOrFail();
    $segmentId = Segment::query()->orderBy('id')->value('id');
    $today = BusinessDay::today();

    $launch = function (string $name, CampaignGoal $goal, CarbonImmutable $at, BroadcastStatus $status) use ($staff, $segmentId, $today): Campaign {
        [$campaign, $send] = app(CampaignBuilder::class)->launch($staff->id, new CampaignPlan(
            name: $name,
            goal: $goal,
            segmentId: $segmentId,
            channels: [MessageChannel::Sms],
            smsBody: 'Something new is waiting for you at Hungry House this week!',
            when: 'later',
            sendOn: $today->addDays(7)->toDateString(),
            sendTime: '11:30',
            step: 5,
        ), null);
        $sent = $status === BroadcastStatus::Sent ? $at : null;
        $send?->forceFill(['status' => $status, 'recipients' => 0, 'send_at' => $at, 'started_at' => $at, 'sent_at' => $sent, 'finished_at' => $sent])->save();
        CampaignLifecycle::settle($campaign->id);

        return $campaign->refresh();
    };

    $launch('New Menu Launch', CampaignGoal::Announcement, CarbonImmutable::now()->subMinutes(20), BroadcastStatus::Sending);
    app(CampaignLifecycle::class)->pause($staff->id, $launch('Come Back Treat', CampaignGoal::WinBack, CarbonImmutable::now()->subDay(), BroadcastStatus::Sending));
    app(CampaignLifecycle::class)->end($staff->id, $launch('October Comeback', CampaignGoal::WinBack, CarbonImmutable::now()->subDays(10), BroadcastStatus::Sent));

    app(CampaignBuilder::class)->launch($staff->id, new CampaignPlan(
        name: 'Sign-up Code Drop',
        goal: CampaignGoal::SignUps,
        voucherId: Voucher::query()->where('name', USED_VOUCHER)->value('id'),
        places: ['instagram'],
        startsOn: $today->subDays(5)->toDateString(),
        endsOn: $today->addDays(30)->toDateString(),
        promotionSpend: '300',
        step: 5,
    ), null);
}

/**
 * Lunch Rush Reminder (CP-27): a Win Back by WhatsApp, then SMS, sent 70 days ago, so the Campaign Performance pages'
 * periods (28 days, and the 28 before) are as they were. Its WhatsApp reached four Members and failed for four, for
 * three reasons, as the app's own Deliveries: its page's By Broadcast Channel opens why, and View N Failed Members
 * lists those four. `campaignMarts` builds its figures from these Deliveries.
 */
function whatsappFailures(): void
{
    $staff = User::query()->where('tenant_id', TENANT_ID)->orderBy('id')->firstOrFail();
    $today = BusinessDay::today();

    [$campaign, $send] = app(CampaignBuilder::class)->launch($staff->id, new CampaignPlan(
        name: 'Lunch Rush Reminder',
        goal: CampaignGoal::WinBack,
        segmentId: Segment::query()->orderBy('id')->value('id'),
        voucherId: Voucher::query()->where('name', USED_VOUCHER)->value('id'),
        channels: [MessageChannel::Whatsapp, MessageChannel::Sms],
        whatsappTemplateId: WhatsappTemplate::query()->where('name', 'We miss you')->value('id'),
        fills: [
            'first_name' => new Fill(FillSource::FirstName, 'there'),
            'last_outlet' => new Fill(FillSource::LastOutlet, 'Hungry House'),
            'voucher_name' => new Fill(FillSource::VoucherName, 'your treat'),
        ],
        smsBody: 'We miss you. Your lunch treat is waiting in the Hungry House app!',
        when: 'later',
        sendOn: $today->addDays(7)->toDateString(),
        sendTime: '11:30',
        step: 5,
    ), null);
    $at = CarbonImmutable::now()->subDays(70);
    $send->forceFill(['status' => BroadcastStatus::Sent, 'recipients' => 8, 'send_at' => $at, 'started_at' => $at, 'sent_at' => $at, 'finished_at' => $at])->save();
    CampaignLifecycle::settle($campaign->id);

    $members = Member::query()->whereNull('deleted_at')->orderBy('code')->limit(8)->pluck('id')->all();
    $message = WhatsappMessage::query()->create([
        'broadcast_id' => $send->id, 'template_version_id' => 1, 'template_name' => 'we_miss_you', 'language' => 'en',
        'content' => (new TemplateContent(TemplateCategory::Marketing, 'Hi {{first_name}}, here is *{{voucher_name}}* to welcome you back.', HeaderType::Text, 'We miss you!'))->toArray(),
        'fills' => [], 'next_channel' => MessageChannel::Sms, 'created_at' => $at,
    ]);
    $reasons = [null, null, null, null, 'not_on_whatsapp', 'not_on_whatsapp', 'wrong_number', 'marketing_limit'];

    foreach ($members as $i => $memberId) {
        $failed = $reasons[$i] !== null;
        WhatsappDelivery::query()->create([
            'whatsapp_message_id' => $message->id, 'member_id' => $memberId, 'status' => $failed ? 'failed' : 'delivered',
            'failure_reason' => $reasons[$i], 'handed_on' => $reasons[$i] === 'not_on_whatsapp', 'rate' => $failed ? null : '38',
            'queued_at' => $at, 'sent_at' => $at, 'delivered_at' => $failed ? null : $at->addMinutes(2), 'failed_at' => $failed ? $at->addMinutes(1) : null,
        ]);
    }
}

/**
 * Two Vouchers nothing gives yet (HITL 104, F5): Tea Time RM8 Off, started ten days ago and never issued, so Ready;
 * Year End RM15 Off, its first day two weeks out, so Scheduled.
 */
function stagedVouchers(): void
{
    $staff = User::query()->where('tenant_id', TENANT_ID)->orderBy('id')->firstOrFail();
    $today = BusinessDay::today();

    foreach ([[READY_VOUCHER, 800, -10, 80], [SCHEDULED_VOUCHER, 1500, 14, 45]] as [$name, $amount, $from, $until]) {
        Voucher::query()->create([
            'name' => $name,
            'discount_type' => 'amount',
            'amount' => $amount,
            'min_spend' => 4000,
            'valid_from' => $today->addDays($from)->toDateString(),
            'valid_until' => $today->addDays($until)->toDateString(),
            'status' => 'active',
            'created_by' => $staff->id,
        ]);
    }
}

/**
 * Two drafts saved before the builder followed v1.1, whose terms it keeps (voucher builder V1, V8): one valid 45 days
 * from issue, a count Valid For's tabs don't offer; and a Bonus Points Voucher with a Minimum Spend and Copies per
 * Member, which a new one has neither of.
 */
function storedTermsVouchers(): void
{
    $staff = User::query()->where('tenant_id', TENANT_ID)->orderBy('id')->firstOrFail();
    $today = BusinessDay::today();
    $dates = ['valid_from' => $today->toDateString(), 'valid_until' => $today->addDays(90)->toDateString(), 'created_by' => $staff->id];

    Voucher::query()->create(['name' => DAYS_45_VOUCHER, 'discount_type' => 'amount', 'amount' => 300, 'min_spend' => 0, 'validity' => 'days', 'validity_days' => 45, ...$dates]);
    Voucher::query()->create([
        'name' => BONUS_MIN_SPEND_VOUCHER, 'kind' => 'bonus_points', 'discount_type' => null, 'points_multiplier' => 200, 'min_spend' => 3000, 'cap_per_member' => 2, ...$dates,
    ]);
}

/**
 * Voucher uses for Voucher Performance, its figure pages and each Voucher's page (W9), which had none: Lunch RM4 Off,
 * given out each week of the last year, the evening before the week, to the Members who order that week, and used on
 * one of their orders in four, as POS would have held and confirmed it; a third of the others leave theirs unused, so
 * the use rate is under 100%. (Referral Vouchers are issued as referrals() settles them, today, so none is used yet.)
 */
function voucherUses(): void
{
    $staff = User::query()->where('tenant_id', TENANT_ID)->orderBy('id')->firstOrFail();
    $customer = DB::connection(CustomerDatabase::CONNECTION);
    $wallets = app(VoucherWallets::class);
    $today = BusinessDay::today();
    $start = $today->subDays(364);

    $voucher = Voucher::query()->create([
        'name' => USED_VOUCHER,
        'description' => 'RM4 off a bill of RM20 or more.',
        'discount_type' => 'amount',
        'amount' => 400,
        'min_spend' => 2000,
        'valid_from' => $start->subDay()->toDateString(),
        'valid_until' => $today->addDays(60)->toDateString(),
        'status' => 'active',
        'created_by' => $staff->id,
    ]);

    $use = function (MemberVoucher $copy, object $order, int $discount) use ($customer): void {
        $reservation = Reservation::query()->create([
            'kind' => 'voucher', 'member_id' => $order->member_id, 'member_voucher_id' => $copy->id, 'pos_order_id' => $order->pos_order_id,
            'outlet_id' => $order->outlet_id, 'discount' => $discount, 'currency' => 'MYR', 'status' => 'confirmed',
            'expires_at' => $order->completed_at, 'confirmed_at' => $order->completed_at,
        ]);
        $copy->forceFill(['status' => MemberVoucherStatus::Used, 'used_at' => $order->completed_at, 'reservation_id' => $reservation->id])->save();
        $customer->table('pos_orders')->where('id', $order->id)->update(['voucher_discount' => $discount]);
    };

    $orders = $customer->table('pos_orders')->where('tenant_id', TENANT_ID)->whereNotNull('member_id')->whereNull('voided_at')
        ->where('collected', '>=', 2000)->whereBetween('business_date', [$start->toDateString(), $today->subDay()->toDateString()])
        ->orderBy('completed_at')->orderBy('id')->get(['id', 'pos_order_id', 'member_id', 'outlet_id', 'business_date', 'completed_at']);

    foreach ($orders->groupBy(fn (object $order): int => intdiv((int) $start->diffInDays(CarbonImmutable::parse($order->business_date, TIMEZONE)), 7)) as $week => $weekOrders) {
        $used = $weekOrders->values()->filter(fn (object $order, int $index): bool => $index % 4 === 0)->unique('member_id');
        $members = $weekOrders->pluck('member_id')->unique()->values();
        $unused = $members->diff($used->pluck('member_id'))->values()->filter(fn (string $member, int $index): bool => $index % 3 === 0);

        clockAt($start, -7 * $week + 1, '18:00:00');
        $wallets->issue($voucher->id, [...$used->pluck('member_id'), ...$unused], IssueSource::seeded('Members ordering this week (seeded)', $staff->id));

        foreach ($used as $order) {
            $copy = MemberVoucher::query()->where('voucher_id', $voucher->id)->where('member_id', $order->member_id)
                ->where('status', MemberVoucherStatus::Unused)->first();

            if ($copy !== null) {
                $use($copy, $order, 400);
            }
        }
    }

    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
}

/**
 * Birthday Treat, on since 75 days ago, the Automation page with results (K8c): RM10 off by WhatsApp, else SMS, at
 * 10am on the birthday, run by the engine day by day as the scheduler would have. Its Members are given birthdays on
 * the days it ran, two or three a day, from the month two before the last Closed Day's to that day, so the page's
 * month always has a run; one day's run was missed, so the next found those birthdays stale, and one
 * Member's birthday was changed after its Moment was written. A WhatsApp to a number ending in 0 fails (not on
 * WhatsApp) and goes by SMS. The birthdays of the next 60 days are written as the daily job writes them, so its
 * schedule has a month to count. The warehouse's figures come from these runs (`automationMarts`).
 */
function birthdayTreat(User $staff): void
{
    $customer = DB::connection(CustomerDatabase::CONNECTION);
    $today = BusinessDay::today();
    $at = fn (int $daysAgo, string $time) => clockAt($today, $daysAgo, $time);

    // The days ago its Members' birthdays fell, and how many on each. The last is the last Closed Day.
    $birthdays = [72 => 2, 66 => 3, 61 => 2, 55 => 3, 47 => 2, 43 => 3, 37 => 2, 31 => 3, 26 => 2, 22 => 3, 17 => 2, 13 => 3, 9 => 2, 6 => 3, 4 => 2, 2 => 2, 1 => 3];
    // Only those from the first of the month two before the last Closed Day's, so By Trigger Month has three months
    // on any day of the month: early in a month, 72 days ago is four months back.
    $since = $today->subDay()->startOfMonth()->subMonths(2);
    $birthdays = array_filter($birthdays, fn (int $daysAgo): bool => $today->subDays($daysAgo)->gte($since), ARRAY_FILTER_USE_KEY);
    // The run of 47 days ago was missed: the next, 43 days ago, finds its birthdays stale.
    $missed = [47];
    $changedOn = 22;

    // Members with no birthday on file who can be messaged, not the one most other pages open.
    $mostOrders = $customer->table('pos_orders')->where('tenant_id', TENANT_ID)->whereNotNull('member_id')
        ->groupBy('member_id')->orderByRaw('count(*) desc, member_id')->value('member_id');
    $messageable = fn (array $channels) => $customer->table('members')->where('tenant_id', TENANT_ID)->whereNull('deleted_at')->whereNull('birthday')
        ->where('id', '!=', $mostOrders)
        ->whereExists(fn ($consent) => $consent->from('member_current_consents')->whereColumn('member_current_consents.member_id', 'members.id')
            ->whereIn('channel', $channels)->where('granted', true))
        ->orderBy('code');
    // The last Closed Day's run, which alone is this month's on the 2nd, reaches one Member by WhatsApp and fails
    // another's (a number ending in 0 is not on WhatsApp), so the month's By Channel has both.
    $lastDay = [
        $messageable(['whatsapp'])->where('phone', 'like', '%0')->value('id'),
        $messageable(['whatsapp'])->where('phone', 'not like', '%0')->where('phone', 'not like', '%98')->where('phone', 'not like', '%99')->value('id'),
    ];
    $others = $messageable(['whatsapp', 'sms'])->whereNotIn('id', $lastDay)->limit(array_sum($birthdays) - count($lastDay) + 1)->pluck('id')->all();
    $before = array_sum($birthdays) - $birthdays[1];
    $members = [...array_slice($others, 0, $before), ...$lastDay, ...array_slice($others, $before)];

    $at(100, '09:00');
    $voucher = Voucher::query()->create([
        'name' => 'Birthday RM10 Off',
        'description' => 'RM10 off a bill of RM30 or more in your birthday month, at any Hungry House outlet.',
        'discount_type' => 'amount',
        'amount' => 1000,
        'min_spend' => 3000,
        'valid_from' => $today->subDays(100)->toDateString(),
        'valid_until' => $today->addDays(265)->toDateString(),
        'status' => 'active',
        'created_by' => $staff->id,
    ]);

    // The birthdays, each Moment written ahead of its day as the daily job writes them.
    $moments = app(Moments::class);
    $next = 0;
    foreach ($birthdays as $daysAgo => $count) {
        $day = $today->subDays($daysAgo);
        foreach (array_slice($members, $next, $count) as $memberId) {
            $customer->table('members')->where('id', $memberId)->update(['birthday' => $day->setYear(1990 + $next % 15)->toDateString()]);
            $moments->record(TENANT_ID, $memberId, MomentKind::Birthday, $day);
            $next++;
        }
    }
    // Written for a birthday on file then, which was changed before it came round: it no longer holds.
    $changed = $members[$next];
    $moments->record(TENANT_ID, $changed, MomentKind::Birthday, $today->subDays($changedOn));
    $customer->table('members')->where('id', $changed)->update(['birthday' => $today->subDays($changedOn)->addMonths(5)->setYear(1988)->toDateString()]);

    $at(75, '09:30');
    $automation = app(AutomationBuilder::class)->turnOn($staff->id, new AutomationPlan(
        name: 'Birthday Treat',
        trigger: AutomationTrigger::Birthday,
        timing: AutomationTiming::OnTheDay,
        sendSet: true,
        sendAt: '10:00',
        message: new PlanMessage(
            voucherId: $voucher->id,
            channels: [MessageChannel::Whatsapp, MessageChannel::Sms],
            whatsappTemplateId: WhatsappTemplate::query()->where('name', 'Birthday treat')->value('id'),
            fills: ['first_name' => new Fill(FillSource::FirstName, 'there'), 'voucher_name' => new Fill(FillSource::VoucherName, 'your treat')],
            smsBody: 'Happy birthday! Enjoy RM10 off any order this month, in the Hungry House app.',
            noAppBody: 'Happy birthday from all of us! Treat yourself to your favourites this month.',
        ),
        smsOwn: true,
        step: 5,
    ));

    foreach (array_diff(array_keys($birthdays), $missed) as $daysAgo) {
        $at($daysAgo, '10:05');
        app()->call([new RunAutomation(TENANT_ID, $automation->id), 'handle']);
    }

    $at(0, '00:01');
    for ($day = $today; $day->lte($today->addDays(Moments::AHEAD_DAYS)); $day = $day->addDay()) {
        foreach ($customer->table('members')->where('tenant_id', TENANT_ID)->whereNull('deleted_at')
            ->whereMonth('birthday', $day->month)->whereDay('birthday', $day->day)->pluck('id') as $memberId) {
            $moments->record(TENANT_ID, $memberId, MomentKind::Birthday, $day);
        }
    }

    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
}

/**
 * What Campaign Performance reads (K9) for Win Back This Week: its one send 3 days ago by SMS to eight Members, three
 * of whom ordered (RM 184 in all) and one opted out. Its page reads them too. The Automations' are `automationMarts`.
 *
 * @param  list<string>  $memberIds
 */
function campaignMarts(CarbonImmutable $today, array $memberIds): void
{
    $campaign = (int) DB::table('campaigns')->where('tenant_id', TENANT_ID)->where('status', 'running')->orderBy('id')->value('id');
    $send = (int) DB::table('broadcasts')->where('campaign_id', $campaign)->value('id');
    $day = fn (int $daysAgo): string => $today->subDays($daysAgo)->toDateString();

    WarehouseMarts::campaignResult([
        'tenant_id' => TENANT_ID, 'campaign_id' => $campaign, 'broadcast_id' => $send, 'sent_on' => $day(3),
        'orders' => 3, 'sales' => 18400, 'messaging_cost' => 64, 'members_reached' => 8,
    ]);
    WarehouseMarts::campaignDelivery(['tenant_id' => TENANT_ID, 'campaign_id' => $campaign, 'broadcast_id' => $send, 'day' => $day(3), 'deliveries' => 8, 'cost' => 64]);

    foreach (array_slice($memberIds, 0, 8) as $i => $memberId) {
        WarehouseMarts::campaignMember([
            'tenant_id' => TENANT_ID, 'campaign_id' => $campaign, 'member_id' => $memberId, 'broadcast_id' => $send, 'messaged_on' => $day(3),
            'first_ordered_on' => $i < 3 ? $day(2) : null, 'ordered_after' => $i < 3, 'opted_out' => $i === 7,
        ]);

        if ($i < 3) {
            WarehouseMarts::campaignOrder([
                'tenant_id' => TENANT_ID, 'campaign_id' => $campaign, 'broadcast_id' => $send, 'pos_order_id' => "ui-campaign-{$i}",
                'business_date' => $day(2), 'gross' => [8200, 6000, 4200][$i], 'sales' => [8200, 6000, 4200][$i],
            ]);
        }
    }
}

/**
 * Lunch Rush Reminder's figures (CP-27), as dbt would build them from its WhatsApp Deliveries (`whatsappFailures`):
 * each Delivery by status and reason, with its cost, and each Member it reached, by WhatsApp. No one has ordered.
 */
function whatsappFailureMarts(): void
{
    $campaign = (int) DB::table('campaigns')->where('tenant_id', TENANT_ID)->where('name', 'Lunch Rush Reminder')->value('id');
    $send = (int) DB::table('broadcasts')->where('campaign_id', $campaign)->value('id');
    $deliveries = WhatsappDelivery::query()->whereHas('message', fn ($message) => $message->where('broadcast_id', $send))->orderBy('id')->get();
    $day = BusinessDay::on(CarbonImmutable::instance($deliveries->first()->queued_at))->toDateString();
    $reached = $deliveries->where('status', WhatsappDeliveryStatus::Delivered);

    WarehouseMarts::campaignResult([
        'tenant_id' => TENANT_ID, 'campaign_id' => $campaign, 'broadcast_id' => $send, 'sent_on' => $day,
        'messaging_cost' => $reached->sum(fn (WhatsappDelivery $delivery): float => (float) $delivery->rate), 'members_reached' => $reached->count(),
    ]);
    $deliveries->groupBy(fn (WhatsappDelivery $delivery): string => $delivery->status->value.'|'.$delivery->failure_reason?->value)
        ->each(fn ($group) => WarehouseMarts::campaignDelivery([
            'tenant_id' => TENANT_ID, 'campaign_id' => $campaign, 'broadcast_id' => $send, 'day' => $day, 'channel' => 'whatsapp',
            'status' => $group->first()->status->value, 'reason' => $group->first()->failure_reason?->value, 'deliveries' => $group->count(),
            'cost' => $group->sum(fn (WhatsappDelivery $delivery): float => $delivery->status === WhatsappDeliveryStatus::Delivered ? (float) $delivery->rate : 0.0),
        ]));

    foreach ($reached as $delivery) {
        WarehouseMarts::campaignMember([
            'tenant_id' => TENANT_ID, 'campaign_id' => $campaign, 'member_id' => $delivery->member_id, 'broadcast_id' => $send,
            'channel' => 'whatsapp', 'messaged_on' => $day,
        ]);
    }
}

/**
 * An Automation's figures (K8c, K9) as dbt would build them from its runs: each Delivery of its messages, by day,
 * channel, status and reason, with its cost; each Member it messaged, once, by the channel and day of the first
 * message that went out; and the orders credited to it. Of the Members messaged, three in seven ordered within five
 * days of it (none after the as-of date), and the first messaged on the as-of date that day, RM30 to RM69; with a
 * Voucher, two in three of them used it, RM10 off. Each run's results are its own Deliveries' cost and its own Members' orders, so every figure adds up.
 */
function automationMarts(CarbonImmutable $today, int $automation): void
{
    $customer = DB::connection(CustomerDatabase::CONNECTION);
    $asOf = $today->subDay()->toDateString();
    $voucher = DB::table('automations')->where('id', $automation)->value('voucher_id') !== null;
    $runs = AutomationRun::query()->where('automation_id', $automation)->with('broadcast')->orderBy('id')->get()
        ->filter(fn (AutomationRun $run): bool => $run->broadcast !== null)->keyBy(fn (AutomationRun $run): int => $run->broadcast->id);
    $day = fn (?string $at): ?string => $at === null ? null : BusinessDay::on(CarbonImmutable::parse($at))->toDateString();

    $deliveries = collect();
    foreach (['sms' => 'sms', 'whatsapp' => 'whatsapp'] as $channel => $prefix) {
        $customer->table("{$prefix}_deliveries as deliveries")
            ->join("{$prefix}_messages as messages", 'messages.id', '=', "deliveries.{$prefix}_message_id")
            ->whereIn('messages.broadcast_id', $runs->keys())->whereNull('messages.test_by')
            ->select('messages.broadcast_id', 'deliveries.*')->orderBy('deliveries.id')->get()
            ->each(function (object $delivery) use ($deliveries, $channel, $day): void {
                $deliveries->push([
                    'broadcast_id' => (int) $delivery->broadcast_id,
                    'member_id' => $delivery->member_id,
                    'channel' => $channel,
                    'status' => $delivery->status,
                    'reason' => match ($delivery->status) {
                        'failed' => $channel === 'whatsapp' ? ($delivery->failure_reason ?? 'other') : 'other',
                        'skipped' => $delivery->skip_reason,
                        default => null,
                    },
                    'went_out_on' => in_array($delivery->status, ['sent', 'delivered'], true) ? $day($delivery->sent_at) : null,
                    'day' => $day($delivery->sent_at ?? $delivery->queued_at),
                    'cost' => $channel === 'sms'
                        ? (float) ($delivery->parts ?? 0) * (float) ($delivery->rate ?? 0)
                        : ($delivery->status === 'delivered' ? (float) ($delivery->rate ?? 0) : 0.0),
                ]);
            });
    }

    $deliveries->groupBy(fn (array $d): string => implode('|', [$d['broadcast_id'], $d['day'], $d['channel'], $d['status'], $d['reason']]))
        ->each(function ($group) use ($automation, $runs): void {
            $first = $group->first();
            WarehouseMarts::campaignDelivery([
                'tenant_id' => TENANT_ID, 'automation_id' => $automation, 'automation_run_id' => $runs[$first['broadcast_id']]->id,
                'broadcast_id' => $first['broadcast_id'], 'day' => $first['day'], 'channel' => $first['channel'], 'status' => $first['status'],
                'reason' => $first['reason'], 'deliveries' => $group->count(), 'cost' => $group->sum('cost'),
            ]);
        });

    // Each Member once, by their first message that went out.
    $messaged = $deliveries->whereNotNull('went_out_on')->sortBy([['went_out_on', 'asc'], ['broadcast_id', 'asc']])->unique('member_id')->values();
    // The first Member messaged on the as-of date orders that afternoon, so the month to it has a credited order even
    // when the as-of date is its first day.
    $sameDay = $messaged->firstWhere('went_out_on', $asOf)['member_id'] ?? null;
    $orders = collect();
    foreach ($messaged as $i => $member) {
        $orderedOn = match (true) {
            $member['member_id'] === $sameDay => $asOf,
            in_array($i % 7, [0, 2, 4], true) => CarbonImmutable::parse($member['went_out_on'])->addDays(1 + $i % 5)->toDateString(),
            default => null,
        };
        $ordered = $orderedOn !== null && $orderedOn <= $asOf;
        $used = $voucher && $ordered && $i % 3 !== 2;
        WarehouseMarts::campaignMember([
            'tenant_id' => TENANT_ID, 'automation_id' => $automation, 'member_id' => $member['member_id'], 'broadcast_id' => $member['broadcast_id'],
            'channel' => $member['channel'], 'messaged_on' => $member['went_out_on'],
            'first_ordered_on' => $ordered ? $orderedOn : null, 'ordered_after' => $ordered, 'used_voucher' => $used,
        ]);

        if ($ordered) {
            $gross = 3000 + ($i * 1370) % 3900;
            $order = [
                'tenant_id' => TENANT_ID, 'automation_id' => $automation, 'automation_run_id' => $runs[$member['broadcast_id']]->id,
                'broadcast_id' => $member['broadcast_id'], 'pos_order_id' => "ui-automation-{$automation}-{$i}", 'business_date' => $orderedOn,
                'channel' => $member['channel'], 'used_voucher' => $used, 'gross' => $gross, 'voucher_discount' => $used ? 1000 : 0, 'sales' => $gross,
            ];
            WarehouseMarts::campaignOrder($order);
            $orders->push($order);
        }
    }

    foreach ($runs as $broadcastId => $run) {
        $credited = $orders->where('broadcast_id', $broadcastId);
        WarehouseMarts::campaignResult([
            'tenant_id' => TENANT_ID, 'automation_id' => $automation, 'automation_run_id' => $run->id, 'broadcast_id' => $broadcastId,
            'sent_on' => BusinessDay::on($run->created_at)->toDateString(), 'offer' => $voucher ? 'voucher' : null,
            'vouchers_issued' => $voucher ? $run->members : 0, 'members_reached' => $run->members,
            'orders' => $credited->count(), 'sales' => (int) $credited->sum('sales'), 'voucher_discount' => (int) $credited->sum('voucher_discount'),
            'messaging_cost' => $deliveries->where('broadcast_id', $broadcastId)->sum('cost'),
        ]);
    }
}

/**
 * @param  array<string, mixed>  $options
 */
function artisan(string $command, array $options): void
{
    if (Artisan::call($command, [...$options, '--no-interaction' => true]) !== 0) {
        fwrite(STDERR, Artisan::output());
        throw new RuntimeException("`{$command}` failed.");
    }
}

/**
 * Hungry House's programme, on since before its first order, with points on what Members spend; then each order's
 * points settled in the order they were completed, as POS would have, and the tiers reviewed and lots expired today.
 */
function loyalty(): void
{
    $staff = User::query()->where('tenant_id', TENANT_ID)->orderBy('id')->firstOrFail();
    $since = CarbonImmutable::parse(PosOrder::query()->min('completed_at'))->subDay();

    $programme = new ProgrammeVersion;
    $programme->forceFill([
        ...ProgrammeVersion::DEFAULTS,
        'enabled' => true,
        'points_to_cash' => true,
        'version' => 1,
        'user_id' => $staff->id,
        'created_at' => $since,
    ])->save();

    $ledger = app(PointsLedger::class);
    $orders = PosOrder::query()->whereNotNull('member_id')->orderBy('completed_at')->orderBy('id')->get(['id', 'business_date']);
    // Points taken off bills (W10's Cash Uses): every fifth Member order of the last 90 days, when its Member has the
    // points, each moved to the mini program or the app, where points are spent as cash (HITL 37; never at the till).
    $cashFrom = BusinessDay::today()->subDays(90)->toDateString();
    $day = null;

    foreach ($orders as $index => $row) {
        // Each morning, the points that reached their expiry, as the daily job would (W10's Points Expired).
        if ($row->business_date->toDateString() !== $day) {
            $day = $row->business_date->toDateString();
            clockAt(CarbonImmutable::parse($day, TIMEZONE), 0, '00:05:00');
            artisan('loyalty:expire-points', []);
        }

        CustomerDatabase::transaction(function () use ($row, $ledger, $index, $cashFrom): void {
            $order = PosOrder::query()->lockForUpdate()->findOrFail($row->id);
            Carbon::setTestNow($order->completed_at);
            CarbonImmutable::setTestNow($order->completed_at);

            if ($index % 5 === 0 && $order->voided_at === null && $order->business_date->toDateString() >= $cashFrom) {
                $order->channel = $index % 10 === 0 ? 'app' : 'mini_program';
                spendCash($ledger, $order, CASH_POINTS);
            }

            $ledger->settleOrder($order);
            $ledger->tally($order);
            $order->save();
        });
    }

    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
    artisan('loyalty:review-tiers', []);
    artisan('loyalty:expire-points', []);
}

/**
 * A points-to-cash use on the order, as POS would confirm it: a points reservation, then its `redeem` entry, when the
 * Member has the points.
 */
function spendCash(PointsLedger $ledger, PosOrder $order, int $points): void
{
    $account = MemberPoints::lockFor($order->member_id);

    if ($ledger->available($account) < $points) {
        return;
    }

    $reservation = Reservation::query()->create([
        'kind' => 'points', 'member_id' => $order->member_id, 'pos_order_id' => $order->pos_order_id, 'outlet_id' => $order->outlet_id,
        'points' => $points, 'discount' => $points, 'currency' => 'MYR', 'status' => 'confirmed',
        'expires_at' => $order->completed_at, 'confirmed_at' => $order->completed_at,
    ]);
    $ledger->redeem($account, $reservation);
}

/**
 * Reward exchanges (W10's Points to voucher): the Members with the most points each exchange RewardSeeder's Reward for
 * every Member once, on a day of the last four weeks.
 */
function rewardExchanges(): void
{
    $reward = Reward::query()->whereNull('tiers')->orderBy('id')->firstOrFail();
    $exchange = app(ExchangeReward::class);
    $members = MemberPoints::query()->where('balance', '>=', $reward->points)->orderByDesc('balance')->orderBy('member_id')->limit(6)->pluck('member_id');

    foreach ($members as $index => $memberId) {
        clockAt(BusinessDay::today(), 2 + 4 * $index, '15:00:00');
        $exchange->handle(Member::query()->findOrFail($memberId), $reward->id);
    }

    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
}

/**
 * Banners and Pop-ups (D6) as staff would have left them: two banners on the Mobile App's homepage, the second hidden,
 * and a pop-up on both platforms. Colours only: the images' disk is not the test's.
 */
function content(): void
{
    $staff = User::query()->where('tenant_id', TENANT_ID)->orderBy('id')->firstOrFail();
    $content = app(Content::class);
    $draft = fn (ContentKind $kind, array $platforms, string $message, string $colour, ContentButton $button, bool $shown): ContentDraft => new ContentDraft($kind, $platforms, $message, $colour, null, false, $button, null, $shown);

    $content->create($draft(ContentKind::Banner, [ContentPlatform::App], 'Weekend Special: 20% off all mains', '#4f46e5', ContentButton::Menu, true), $staff->id);
    $content->create($draft(ContentKind::Banner, [ContentPlatform::App], 'Double points every Tuesday', '#0f766e', ContentButton::Membership, false), $staff->id);
    $content->create($draft(ContentKind::Popup, [ContentPlatform::App, ContentPlatform::Mini], 'Free delivery this weekend', '#b45309', ContentButton::Menu, true), $staff->id);
}

/**
 * Referrals (D5) as the Mobile App would have left them: the rules on, three regulars who sent invites, and friends
 * whose first orders came in the last few weeks joining with their codes on the day of that order; one on a phone
 * another referral joined on (blocked), and, if a Member has no orders, one still waiting for a first order. Each is
 * then settled today, as the job does after an order, so the rewards are given while the seeded Vouchers are open.
 */
function referrals(): void
{
    $staff = User::query()->where('tenant_id', TENANT_ID)->orderBy('id')->firstOrFail();
    $engine = app(Referrals::class);
    $voucher = Voucher::query()->live()->orderBy('id')->get()->first(fn (Voucher $voucher): bool => $voucher->isOpen());
    $engine->save(new ReferralTerms(
        true,
        null,
        2000,
        30,
        ReferralReward::points(200),
        $voucher === null ? ReferralReward::points(100) : ReferralReward::voucher($voucher->id),
        10,
        [ReferralCheck::Phone, ReferralCheck::Device],
    ), $staff->id);

    $today = CarbonImmutable::now(TIMEZONE)->startOfDay();
    $orders = DB::connection(CustomerDatabase::CONNECTION)->table('pos_orders')->where('tenant_id', TENANT_ID)
        ->whereNotNull('member_id')->whereNull('voided_at');
    $friends = (clone $orders)->groupBy('member_id')->selectRaw('member_id, min(business_date) as first_day')
        ->havingRaw('min(business_date) >= ?', [$today->subDays(25)->toDateString()])
        ->orderBy('first_day')->orderBy('member_id')->limit(7)->get();
    $referrers = (clone $orders)->whereNotIn('member_id', $friends->pluck('member_id'))->groupBy('member_id')
        ->orderByRaw('count(*) desc, member_id')->limit(3)->pluck('member_id')->values();

    if ($friends->isEmpty() || $referrers->count() < 3) {
        throw new RuntimeException('The seed has no recent first orders to refer.');
    }

    $joining = $friends->map(fn ($friend, int $index): array => [
        'member' => $friend->member_id,
        'day' => CarbonImmutable::parse($friend->first_day, TIMEZONE),
        'referrer' => $referrers[$index % 3],
        // The last one joins on the phone the first one did.
        'device' => $index === $friends->count() - 1 && $index > 0 ? 'ui-phone-0' : "ui-phone-{$index}",
    ]);
    $waiting = Member::query()->whereNotIn('id', (clone $orders)->select('member_id'))->orderBy('id')->value('id');

    if ($waiting !== null) {
        $joining->push(['member' => $waiting, 'day' => $today->subDays(3), 'referrer' => $referrers[0], 'device' => 'ui-phone-waiting']);
    }

    foreach ($joining as $friend) {
        foreach ([2, 1] as $daysBefore) {
            CarbonImmutable::setTestNow($friend['day']->subDays($daysBefore)->setTime(19, 0));
            Carbon::setTestNow(CarbonImmutable::getTestNow());
            $engine->recordInvite(Member::query()->findOrFail($friend['referrer']), 'whatsapp');
        }

        CarbonImmutable::setTestNow($friend['day']->setTime(8, 0));
        Carbon::setTestNow(CarbonImmutable::getTestNow());
        $engine->accept(Member::query()->findOrFail($friend['member']), $engine->codeFor(Member::query()->findOrFail($friend['referrer'])), $friend['device']);
    }

    Carbon::setTestNow();
    CarbonImmutable::setTestNow();

    foreach (Referral::query()->orderBy('id')->pluck('id') as $id) {
        $engine->settle($id);
    }
}

/**
 * Push consent given in the Mobile App over the last 60 days (W6 MB-2, MB-25), so the Reachable drawer and page have
 * each combination of broadcast channels: every fourth Member, most of them on SMS too, a few on push only.
 */
function appPush(): void
{
    $members = Member::query()->orderBy('id')->pluck('id')->filter(fn (string $id, int $index): bool => $index % 4 === 1)->values();
    $smsless = DB::connection(CustomerDatabase::CONNECTION)->table('member_current_consents as current')
        ->join('member_consents as consent', 'consent.id', '=', 'current.consent_id')
        ->where('current.tenant_id', TENANT_ID)->where('current.channel', 'sms')->where('consent.granted', false)->pluck('current.member_id');
    $today = CarbonImmutable::now(TIMEZONE)->startOfDay();

    foreach ($members->merge($smsless->take(6))->unique()->values() as $index => $id) {
        MemberConsent::query()->create([
            'member_id' => $id, 'channel' => Channel::Push, 'granted' => true, 'source' => ConsentSource::App,
            'recorded_at' => $today->subDays(60 - ($index * 7) % 59)->setTime(20, 0),
        ]);
    }
}

/**
 * Three Members marked Do Not Direct Market by staff ten days ago (HITL 10a), for All Members' Reachable drawer and its
 * filter (W6 MB-2): the last Members with consent, clear of the ones the journeys and the record pages open.
 */
function doNotMarket(): void
{
    $staff = User::query()->where('tenant_id', TENANT_ID)->orderBy('id')->firstOrFail();
    $members = DB::connection(CustomerDatabase::CONNECTION)->table('member_current_consents')->where('tenant_id', TENANT_ID)
        ->where('granted', true)->groupBy('member_id')->orderByDesc('member_id')->limit(3)->pluck('member_id');

    CarbonImmutable::setTestNow(CarbonImmutable::now(TIMEZONE)->subDays(10)->setTime(15, 0));
    Carbon::setTestNow(CarbonImmutable::getTestNow());

    foreach ($members as $id) {
        app(DoNotDirectMarket::class)->handle(Member::query()->findOrFail($id), ConsentRequestVia::OutletCall, $staff);
    }

    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
}

/**
 * Two Members who took back every channel in their account twenty days ago, so All Members' No consent tab and the
 * Reachable drawer's "who cannot be reached" always have someone (W6 MB-2), whatever MemberSeeder's draws give: the
 * last Members with consent after the three marked Do Not Direct Market, clear of the ones the journeys open.
 */
function noConsent(): void
{
    $customer = DB::connection(CustomerDatabase::CONNECTION);
    // Those marked Do Not Direct Market have no channel granted now, so the last with one are the next.
    $members = $customer->table('member_current_consents')->where('tenant_id', TENANT_ID)->where('granted', true)
        ->groupBy('member_id')->orderByDesc('member_id')->limit(2)->pluck('member_id');
    $at = CarbonImmutable::now(TIMEZONE)->subDays(20)->setTime(11, 0);

    foreach ($members as $id) {
        $granted = $customer->table('member_current_consents')->where('member_id', $id)->where('granted', true)->pluck('channel');

        foreach ($granted as $channel) {
            MemberConsent::query()->create([
                'member_id' => $id, 'channel' => $channel, 'granted' => false, 'source' => ConsentSource::MiniProgram, 'recorded_at' => $at,
            ]);
        }
    }
}

/**
 * The warehouse's CDP marts as dbt would build them tonight from the Customer API's data (`cdp_*` models): the same
 * columns and the same day parts and stage rule, but worked out here, so a page reads plausible numbers that agree with
 * its Members. Not a test of dbt.
 */
function warehouse(CarbonImmutable $today): void
{
    WarehouseMarts::fresh();
    // The runner's queue, empty, for Sync Now (the top bar's data status).
    WarehouseMarts::pipeline();
    $warehouse = DB::connection(WarehouseMarts::FIXTURES);
    $customer = DB::connection(CustomerDatabase::CONNECTION);
    $asOf = $today->subDay();

    $members = $customer->table('members')->where('tenant_id', TENANT_ID)->whereNull('deleted_at')->get()->keyBy('id');
    $orders = $customer->table('pos_orders')->where('tenant_id', TENANT_ID)->whereNull('voided_at')
        ->where('business_date', '<=', $asOf->toDateString())->orderBy('completed_at')->get();
    $rhythms = $customer->table('member_rhythms')->where('tenant_id', TENANT_ID)->get()->keyBy('member_id');
    $accounts = $customer->table('member_points')->where('tenant_id', TENANT_ID)->get()->keyBy('member_id');
    $consents = $customer->table('member_consents')->where('tenant_id', TENANT_ID)->orderBy('recorded_at')->get()
        ->groupBy('member_id')->map(fn ($rows) => $rows->keyBy('channel')->map(fn ($row): bool => (bool) $row->granted));
    $pushDevices = $customer->table('push_devices')->where('tenant_id', TENANT_ID)->whereNull('inactive_at')->pluck('member_id')->flip();
    // Each Visit's main payment, as the mart has it: the method that paid most of it, the first position on a tie.
    $mainPayments = $customer->table('pos_order_payments as payments')
        ->join('pos_orders as orders', fn ($join) => $join->on('orders.tenant_id', '=', 'payments.tenant_id')
            ->on('orders.pos_order_id', '=', 'payments.pos_order_id')->on('orders.order_version', '=', 'payments.order_version'))
        ->where('payments.tenant_id', TENANT_ID)->orderBy('payments.position')->get(['orders.pos_order_id', 'payments.method', 'payments.amount'])
        ->groupBy('pos_order_id')
        ->map(fn ($rows): string => $rows->groupBy('method')->map(fn ($paid): int => (int) $paid->sum('amount'))
            ->reduce(fn (?array $top, int $amount, string $method): array => $top === null || $amount > $top[1] ? [$method, $amount] : $top)[0]);

    $insert = function (string $table, iterable $rows) use ($warehouse): void {
        foreach (collect($rows)->chunk(500) as $chunk) {
            $warehouse->table($table)->insert($chunk->values()->all());
        }
    };
    $dayPart = function (string $completedAt): string {
        $time = CarbonImmutable::parse($completedAt)->setTimezone(TIMEZONE)->format('H:i');

        return match (true) {
            $time < '07:00' => 'supper',
            $time < '11:00' => 'breakfast',
            $time < '15:00' => 'lunch',
            $time < '17:00' => 'tea',
            $time < '21:00' => 'dinner',
            default => 'supper',
        };
    };

    $memberOrders = $orders->whereNotNull('member_id')->filter(fn ($order): bool => $members->has($order->member_id));

    // cdp_member_daily: a Member's Visits by day, outlet, channel, order type and day part.
    $insert('cdp_member_daily', $memberOrders
        ->groupBy(fn ($o): string => implode('|', [$o->member_id, $o->business_date, $o->outlet_id, $o->channel, $o->order_type, $dayPart($o->completed_at)]))
        ->map(function ($group) use ($dayPart): array {
            $first = $group->first();

            return [
                'tenant_id' => TENANT_ID, 'member_id' => $first->member_id, 'business_date' => $first->business_date,
                'outlet_id' => $first->outlet_id, 'channel' => $first->channel, 'order_type' => $first->order_type,
                'day_part' => $dayPart($first->completed_at), 'visits' => $group->count(),
                'collected' => (int) $group->sum(fn ($o): int => (int) $o->collected - (int) $o->refunded),
                'gross_sales' => (int) $group->sum(fn ($o): int => (int) $o->gross),
                'voucher_visits' => $group->filter(fn ($o): bool => $o->voucher_discount > 0 || ($o->cash_voucher_paid ?? 0) > 0)->count(),
            ];
        }));

    // cdp_member_app_days (HITL 14): a Member with a phone registered for push used the app on each day they ordered.
    $insert('cdp_member_app_days', $memberOrders
        ->filter(fn ($o): bool => $pushDevices->has($o->member_id))
        ->unique(fn ($o): string => $o->member_id.'|'.$o->business_date)
        ->map(fn ($o): array => ['tenant_id' => TENANT_ID, 'member_id' => $o->member_id, 'business_date' => $o->business_date, 'app' => 'mobile_app']));

    // Ordering Habits (HITL 3 group A, A4): Members' orders by hour, each day a Member visited with its gap, and the
    // items of their orders, the current version's lines, one row per item and combo.
    $insert('cdp_member_orders_hourly', $memberOrders
        ->groupBy(fn ($o): string => implode('|', [$o->business_date, $o->outlet_id, CarbonImmutable::parse($o->completed_at)->setTimezone(TIMEZONE)->hour]))
        ->map(function ($group, string $key): array {
            [$date, $outlet, $hour] = explode('|', $key);

            return ['tenant_id' => TENANT_ID, 'business_date' => $date, 'outlet_id' => $outlet, 'hour' => (int) $hour, 'member_orders' => $group->count()];
        }));
    $insert('cdp_member_order_gaps', $memberOrders->groupBy('member_id')->flatMap(function ($group, string $memberId): array {
        $orders = $group->sortBy(fn ($o): string => $o->business_date.'|'.$o->completed_at.'|'.$o->pos_order_id)->values();

        return $orders->map(fn ($o, int $i): array => [
            'tenant_id' => TENANT_ID, 'member_id' => $memberId, 'pos_order_id' => (string) $o->pos_order_id, 'business_date' => $o->business_date,
            'gap_days' => $i === 0 ? null : (int) CarbonImmutable::parse($orders[$i - 1]->business_date)->diffInDays(CarbonImmutable::parse($o->business_date)),
        ])->all();
    }));
    $visits = $memberOrders->keyBy('pos_order_id');
    $insert('cdp_order_items', $customer->table('pos_order_lines as lines')
        ->join('pos_orders as orders', fn ($join) => $join->on('orders.tenant_id', '=', 'lines.tenant_id')
            ->on('orders.pos_order_id', '=', 'lines.pos_order_id')->on('orders.order_version', '=', 'lines.order_version'))
        ->where('lines.tenant_id', TENANT_ID)->select('lines.pos_order_id', 'lines.item_id', 'lines.combo_id')->distinct()->get()
        ->filter(fn ($line): bool => $visits->has($line->pos_order_id))
        ->map(fn ($line): array => [
            'tenant_id' => TENANT_ID, 'pos_order_id' => $line->pos_order_id, 'business_date' => $visits[$line->pos_order_id]->business_date,
            'outlet_id' => $visits[$line->pos_order_id]->outlet_id, 'item_id' => $line->item_id, 'combo_id' => $line->combo_id,
        ]));

    // cdp_member_profile: one row per Member.
    $insert('cdp_member_profile', $members->map(function ($member) use ($memberOrders, $rhythms, $accounts, $consents, $pushDevices, $asOf, $dayPart, $mainPayments): array {
        $mine = $memberOrders->where('member_id', $member->id);
        $rhythm = $rhythms[$member->id] ?? null;
        $lastVisit = $rhythm?->last_visit_on ? CarbonImmutable::parse($rhythm->last_visit_on) : null;
        $gap = $rhythm?->usual_gap_days;
        $stageGap = $lastVisit === null ? null : ($gap === null ? StageRule::UNKNOWN_GAP_DAYS : min(max((float) $gap, 7), 45));
        $share = fn (string $column): ?string => $mine->countBy($column)->sortDesc()->keys()->first();
        $consent = $consents[$member->id] ?? collect();
        $account = $accounts[$member->id] ?? null;

        return [
            'tenant_id' => TENANT_ID, 'member_id' => $member->id,
            'joined_on' => CarbonImmutable::parse($member->created_at)->setTimezone(TIMEZONE)->toDateString(),
            'joined_outlet_id' => $member->joined_outlet_id,
            'join_source' => $member->join_source,
            'birth_month' => $member->birthday ? (int) CarbonImmutable::parse($member->birthday)->month : null,
            'consent_sms' => $consent['sms'] ?? false, 'consent_email' => $consent['email'] ?? false,
            'consent_whatsapp' => $consent['whatsapp'] ?? false, 'consent_push' => $consent['push'] ?? false,
            'push_device' => $pushDevices->has($member->id),
            'first_visit_on' => $rhythm?->first_visit_on, 'last_visit_on' => $rhythm?->last_visit_on,
            'first_channel' => $mine->sortBy([['completed_at', 'asc'], ['id', 'asc']])->first()?->channel,
            'visits_total' => (int) ($rhythm?->visits ?? 0), 'collected_total' => (int) ($rhythm?->spent ?? 0),
            'usual_gap_days' => $gap, 'stage_gap_days' => $stageGap,
            'lifecycle_stage' => StageRule::of($lastVisit, $gap, $asOf)->value,
            'favourite_outlet_id' => $share('outlet_id'),
            'top_outlet_share' => $mine->isEmpty() ? null : round($mine->countBy('outlet_id')->max() / $mine->count(), 4),
            'main_channel' => $share('channel'), 'main_order_type' => $share('order_type'),
            'main_day_part' => $mine->countBy(fn ($o): string => $dayPart($o->completed_at))->sortDesc()->keys()->first(),
            'main_payment' => $mine->where('business_date', '>', $asOf->subDays(364)->toDateString())
                ->map(fn ($o): ?string => $mainPayments[$o->pos_order_id] ?? null)->filter()->countBy()->sortDesc()->keys()->first(),
            'tier' => $account?->tier, 'tier_reached_on' => $account?->tier_reached_on,
            'points_balance' => (int) ($account?->balance ?? 0),
            'profile_complete' => (bool) $member->profile_complete,
            'anonymised' => false,
        ];
    }));

    // Points: earned, redeemed, expired and adjusted by Member and day, the Tenant's points by day, and what expires.
    $entries = $customer->table('point_entries')->where('tenant_id', TENANT_ID)->orderBy('recorded_at')->orderBy('id')->get()
        ->map(fn ($e) => tap($e, fn ($e) => $e->day = CarbonImmutable::parse($e->recorded_at)->setTimezone(TIMEZONE)->toDateString()))
        ->filter(fn ($e): bool => $e->day <= $asOf->toDateString());
    $insert('cdp_member_points_daily', $entries->groupBy(fn ($e): string => $e->member_id.'|'.$e->day)->map(fn ($group): array => [
        'tenant_id' => TENANT_ID, 'member_id' => $group->first()->member_id, 'business_date' => $group->first()->day,
        // As the mart: earned net of order changes, redeemed net of what was given back.
        'points_earned' => (int) $group->whereIn('kind', ['earn', 'order_change', 'profile', 'referral'])->sum('points'),
        'points_redeemed' => (int) -$group->whereIn('kind', ['redeem', 'given_back'])->sum('points'),
        'points_expired' => (int) -$group->where('kind', 'expire')->sum('points'),
        'points_adjusted' => (int) $group->whereIn('kind', ['adjust', 'opening'])->sum('points'),
    ]));
    $outstanding = 0;
    $insert('cdp_points_daily', $entries->groupBy('day')->map(function ($group, string $day) use (&$outstanding): array {
        $outstanding += (int) $group->sum('points');
        $sum = fn (array $kinds): int => (int) $group->whereIn('kind', $kinds)->sum('points');

        return [
            'tenant_id' => TENANT_ID, 'business_date' => $day,
            'points_earned' => $sum(['earn', 'order_change', 'profile', 'referral']), 'points_spent' => -$sum(['redeem', 'given_back']),
            'points_expired' => -$sum(['expire']), 'points_adjusted' => $sum(['adjust', 'opening']), 'points_outstanding' => $outstanding,
        ];
    }));
    // By day and Order Channel (W10), as the mart: an entry's channel is its order's, none off an order; spent split
    // into points off a bill and points on a Reward's Voucher; a day only with something earned, spent or given back.
    $orderChannels = $customer->table('pos_orders')->where('tenant_id', TENANT_ID)->pluck('channel', 'pos_order_id');
    $insert('cdp_points_channels_daily', $entries
        ->filter(fn ($e): bool => in_array($e->kind, ['earn', 'order_change', 'profile', 'referral', 'redeem', 'given_back'], true))
        ->groupBy(fn ($e): string => $e->day.'|'.($e->pos_order_id === null ? '' : ($orderChannels[$e->pos_order_id] ?? '')))
        ->map(function ($group, string $key): array {
            $cash = $group->filter(fn ($e): bool => in_array($e->kind, ['redeem', 'given_back'], true) && $e->member_voucher_id === null);

            return [
                'tenant_id' => TENANT_ID, 'business_date' => explode('|', $key)[0], 'channel' => explode('|', $key)[1] ?: null,
                'points_earned' => (int) $group->whereIn('kind', ['earn', 'order_change', 'profile', 'referral'])->sum('points'),
                'points_spent_cash' => (int) -$cash->sum('points'),
                'points_spent_voucher' => (int) -$group->where('kind', 'redeem')->whereNotNull('member_voucher_id')->sum('points'),
                'cash_uses' => $cash->where('kind', 'redeem')->count(),
            ];
        }));
    $insert('cdp_member_points_expiring', $customer->table('point_lots')->where('tenant_id', TENANT_ID)->where('remaining', '>', 0)
        ->selectRaw('member_id, expires_on, sum(remaining) as points')->groupBy('member_id', 'expires_on')->get()
        ->map(fn ($lot): array => ['tenant_id' => TENANT_ID, 'member_id' => $lot->member_id, 'expires_on' => $lot->expires_on, 'points' => (int) $lot->points]));

    // Tier moves by day and reason.
    $tierChanges = $customer->table('member_tier_changes')->where('tenant_id', TENANT_ID)->orderBy('recorded_at')->orderBy('id')->get();
    $insert('cdp_tier_moves', $tierChanges
        ->groupBy(fn ($c): string => implode('|', [CarbonImmutable::parse($c->recorded_at)->setTimezone(TIMEZONE)->toDateString(), $c->from_tier, $c->to_tier, $c->reason]))
        ->map(fn ($group, string $key): array => [
            'tenant_id' => TENANT_ID, 'business_date' => explode('|', $key)[0], 'from_tier' => $group->first()->from_tier,
            'to_tier' => $group->first()->to_tier, 'reason' => $group->first()->reason, 'members' => $group->count(),
        ]));
    // cdp_member_tier_spans (W20a2): each Member's tier on each day to the as-of date, a day's last change giving it;
    // a span starts when a day ends on another tier than the day before, and ends the day before the next.
    $tierSpans = $tierChanges
        ->map(fn ($c): array => ['member_id' => $c->member_id, 'day' => CarbonImmutable::parse($c->recorded_at)->setTimezone(TIMEZONE)->toDateString(), 'tier' => $c->to_tier])
        ->filter(fn (array $c): bool => $c['day'] <= $asOf->toDateString())
        ->groupBy('member_id')
        ->flatMap(function ($changes, string $member): array {
            $spans = [];
            foreach ($changes->groupBy('day')->map(fn ($day) => $day->last()['tier']) as $day => $tier) {
                if ($spans !== [] && $spans[count($spans) - 1]['tier'] === $tier) {
                    continue;
                }
                if ($spans !== []) {
                    $spans[count($spans) - 1]['ended_on'] = CarbonImmutable::parse($day)->subDay()->toDateString();
                }
                $spans[] = ['tenant_id' => TENANT_ID, 'member_id' => $member, 'tier' => $tier, 'started_on' => $day, 'ended_on' => null];
            }

            return $spans;
        });
    $insert('cdp_member_tier_spans', $tierSpans);

    // Orders by day, the first order, and Lifecycle: each Member's stage replayed day by day with their usual gap.
    // cdp_orders_daily: orders and Gross Sales by day, outlet, channel and order type, all and the Members' own.
    $insert('cdp_orders_daily', $orders->groupBy(fn ($o): string => implode('|', [$o->business_date, $o->outlet_id, $o->channel, $o->order_type]))
        ->map(function ($group): array {
            $first = $group->first();
            $mine = $group->whereNotNull('member_id');

            return [
                'tenant_id' => TENANT_ID, 'business_date' => $first->business_date, 'outlet_id' => $first->outlet_id, 'channel' => $first->channel,
                'order_type' => $first->order_type, 'orders' => $group->count(), 'member_orders' => $mine->count(),
                'gross_sales' => (int) $group->sum('gross'), 'member_gross_sales' => (int) $mine->sum('gross'),
            ];
        }));
    // In Kuala Lumpur, as $asOf is: a UTC midnight is 8 hours later, and the loop below would stop a day short.
    $first = CarbonImmutable::parse($orders->min('business_date'), TIMEZONE);
    WarehouseMarts::firstOrder(TENANT_ID, $first->toDateString());

    $visitDays = $memberOrders->groupBy('member_id')->map(fn ($group) => $group->pluck('business_date')->unique()->sort()->values());
    $daily = [];
    $moves = [];
    $periods = [];
    $stageOf = [];
    // The spans before the stages merge them (cdp_member_stage_spans, W20): a new one at each change of stage or Visit.
    $spans = [];
    $visitOf = [];
    for ($day = $first; $day->lte($asOf); $day = $day->addDay()) {
        $date = $day->toDateString();
        $counts = ['active' => 0, 'lapsing' => 0, 'at_risk' => 0, 'dormant' => 0, 'never_visited' => 0];
        foreach ($members as $member) {
            $joined = CarbonImmutable::parse($member->created_at)->setTimezone(TIMEZONE)->toDateString();
            if ($joined > $date) {
                continue;
            }
            $last = $visitDays->get($member->id)?->filter(fn (string $d): bool => $d <= $date)->last();
            $stage = StageRule::of($last ? CarbonImmutable::parse($last) : null, $rhythms[$member->id]->usual_gap_days ?? null, $day)->value;
            $counts[$stage]++;
            $was = $stageOf[$member->id] ?? null;
            if ($was !== $stage) {
                $moves["{$date}|{$was}|{$stage}"] = ($moves["{$date}|{$was}|{$stage}"] ?? 0) + 1;
                if ($was !== null) {
                    $periods[$member->id][count($periods[$member->id]) - 1]['ended_on'] = $day->subDay()->toDateString();
                }
                $periods[$member->id][] = ['tenant_id' => TENANT_ID, 'member_id' => $member->id, 'stage' => $stage, 'started_on' => $date, 'ended_on' => null];
                $stageOf[$member->id] = $stage;
            }
            if ($was !== $stage || $visitOf[$member->id] !== $last) {
                if ($was !== null) {
                    $spans[$member->id][count($spans[$member->id]) - 1]['ended_on'] = $day->subDay()->toDateString();
                }
                $spans[$member->id][] = ['tenant_id' => TENANT_ID, 'member_id' => $member->id, 'stage' => $stage, 'started_on' => $date, 'ended_on' => null, 'visited_on' => $last];
                $visitOf[$member->id] = $last;
            }
        }
        foreach ($counts as $stage => $count) {
            $daily[] = ['tenant_id' => TENANT_ID, 'business_date' => $date, 'stage' => $stage, 'members' => $count];
        }
    }
    $insert('cdp_lifecycle_daily', $daily);

    // cdp_reachable_daily (W6 MB-25): each Member's consent replayed day by day, by the combination of broadcast channels.
    $changes = $customer->table('member_consents')->where('tenant_id', TENANT_ID)->whereIn('channel', ['sms', 'whatsapp', 'push'])
        ->orderBy('recorded_at')->orderBy('id')->get()
        ->groupBy(fn ($c): string => CarbonImmutable::parse($c->recorded_at)->setTimezone(TIMEZONE)->toDateString());
    $reach = [];
    $reachable = [];
    $combinations = ['s', 'w', 'p', 'sw', 'sp', 'wp', 'swp'];
    foreach ($changes->filter(fn ($rows, string $date): bool => $date < $first->toDateString()) as $rows) {
        foreach ($rows as $c) {
            $reach[$c->member_id][$c->channel] = (bool) $c->granted;
        }
    }
    for ($day = $first; $day->lte($asOf); $day = $day->addDay()) {
        foreach ($changes->get($day->toDateString(), []) as $c) {
            $reach[$c->member_id][$c->channel] = (bool) $c->granted;
        }
        $counts = array_fill_keys($combinations, 0);
        foreach ($reach as $channels) {
            $key = (($channels['sms'] ?? false) ? 's' : '').(($channels['whatsapp'] ?? false) ? 'w' : '').(($channels['push'] ?? false) ? 'p' : '');
            if ($key !== '') {
                $counts[$key]++;
            }
        }
        foreach ($counts as $key => $count) {
            $reachable[] = [
                'tenant_id' => TENANT_ID, 'business_date' => $day->toDateString(),
                'sms' => str_contains($key, 's'), 'whatsapp' => str_contains($key, 'w'), 'push' => str_contains($key, 'p'), 'members' => $count,
            ];
        }
    }
    $insert('cdp_reachable_daily', $reachable);
    $insert('cdp_stage_moves', collect($moves)->map(function (int $count, string $key): array {
        [$date, $from, $to] = explode('|', $key);

        return ['tenant_id' => TENANT_ID, 'business_date' => $date, 'from_stage' => $from === '' ? null : $from, 'to_stage' => $to, 'members' => $count];
    }));
    $insert('cdp_member_stages', collect($periods)->flatten(1));
    $insert('cdp_member_stage_spans', collect($spans)->flatten(1));

    // Join cohorts: of each month's joiners, how many had visited by each month after.
    $cohorts = [];
    foreach ($members as $member) {
        $joined = CarbonImmutable::parse($member->created_at)->setTimezone(TIMEZONE)->startOfMonth();
        $firstVisit = ($rhythms[$member->id] ?? null)?->first_visit_on;
        for ($after = 0, $month = $joined; $month->lte($asOf); $after++, $month = $month->addMonth()) {
            $key = $joined->toDateString().'|'.$after;
            $cohorts[$key] ??= ['tenant_id' => TENANT_ID, 'joined_month' => $joined->toDateString(), 'months_after' => $after, 'members' => 0, 'visited' => 0];
            $cohorts[$key]['members']++;
            $cohorts[$key]['visited'] += $firstVisit !== null && $firstVisit <= $month->endOfMonth()->toDateString() ? 1 : 0;
        }
    }
    $insert('cdp_join_cohorts', array_values($cohorts));

    campaignMarts($today, $members->keys()->values()->all());
    whatsappFailureMarts();
    foreach (DB::table('automations')->where('tenant_id', TENANT_ID)->whereNotNull('first_fired_at')->orderBy('id')->pluck('id') as $automation) {
        automationMarts($today, (int) $automation);
    }

    WarehouseMarts::refresh($asOf->toDateString(), $today->setTimezone('UTC')->toIso8601String());

    // The UI server reads the warehouse as the database's own user, as WarehouseMarts' tests do.
    DB::purge(WarehouseDatabase::CONNECTION);
}
