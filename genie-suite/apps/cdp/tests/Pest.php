<?php

use App\Automations\Automation;
use App\Automations\AutomationTiming;
use App\Automations\AutomationTrigger;
use App\Automations\RunAutomations;
use App\Broadcasting\BroadcastText;
use App\Campaigns\Campaign;
use App\Customer\Content\Content;
use App\Customer\Content\ContentButton;
use App\Customer\Content\ContentDraft;
use App\Customer\Content\ContentItem;
use App\Customer\Content\ContentKind;
use App\Customer\Content\ContentPlatform;
use App\Customer\CustomerDatabase;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointLot;
use App\Customer\Loyalty\PointsLedger;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Loyalty\ReservePoints;
use App\Customer\Members\AnonymiseMember;
use App\Customer\Members\ConsentSource;
use App\Customer\Members\MalaysianPhone;
use App\Customer\Members\Member;
use App\Customer\Members\MemberAddress;
use App\Customer\Members\MemberAddresses;
use App\Customer\Messaging\MessagingRules;
use App\Customer\Messaging\MessagingSettings;
use App\Customer\Messaging\TestPhone;
use App\Customer\Offers\IssueSource;
use App\Customer\Orders\PosOrder;
use App\Customer\Otp\OtpChallenge;
use App\Customer\Otp\OtpSender;
use App\Customer\Pos\PosEvent;
use App\Customer\Reservations\Reservation;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherWallets;
use App\Messaging\MessageChannel;
use App\Models\Tenant;
use App\Models\User;
use App\Segments\Segment;
use App\Segments\SyncPrebuiltSegments;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Http\SsoController;
use Genie\Auth\Identity;
use Genie\Auth\Sessions\SsoSessions;
use Genie\Auth\Testing\FakeKeycloak;
use Genie\Auth\Testing\FakeOrganizations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\RefreshDatabases;
use Tests\Support\WarehouseMarts;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabases::class)
    ->beforeEach(function () {
        // The discovery document is cached after the first request, so it is queued once per test.
        $this->keycloak = FakeKeycloak::install($this->app)->discovery();
        config(['cdp.member_tokens.private_key' => memberTokenKey()]);
        // Each marketing SMS's opt-out link (slice 9d): 38 characters with this base, leaving staff 111.
        config(['cdp.sms.opt_out_link_base' => 'https://gnie.my']);
        // The warehouse every page's top bar reads (its data status), as an empty warehouse until a test fills it.
        WarehouseMarts::ready();
    })
    ->in('Feature');

/**
 * Run the redirect and callback against the fake Keycloak with the given userinfo and CDP client roles.
 *
 * @param  array<string, mixed>  $userinfo
 * @param  list<string>  $roles
 */
function signInThroughKeycloak(array $userinfo = [], array $roles = ['analyst']): TestResponse
{
    $redirect = test()->get('/auth/sso/redirect');
    parse_str((string) parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $query);
    test()->keycloak->token(FakeKeycloak::clientRoles('cdp', $roles))->userinfo($userinfo);

    return test()->get("/auth/sso/callback?code=abc&state={$query['state']}");
}

/**
 * Act as a user whose session holds the given CDP client roles, as the callback leaves it. Sign-in refuses a user
 * with no CDP role, so this is how a test reaches a page with roles the callback would not let through. Hungry House
 * has the mobile app, so by default the Tenant does too.
 *
 * @param  list<string>  $roles
 * @param  list<string>  $entitlements
 */
function signInWithRoles(User $user, array $roles, array $entitlements = ['cdp', 'mobile_app']): User
{
    $key = Str::random(64);
    DB::table(SsoSessions::TABLE)->insert(['key' => $key, 'sid' => "kc-session-{$user->id}", 'subject' => $user->idp_subject, 'created_at' => now()]);

    $identity = new Identity(
        subject: $user->idp_subject,
        email: $user->email,
        emailVerified: true,
        name: $user->name,
        tenantId: $user->tenant_id,
        tenantName: $user->tenant->name,
        entitlements: $entitlements,
        roles: $roles,
    );

    test()->actingAs($user)->withSession([SsoController::SESSION_IDENTITY => $identity->toArray(), SsoSessions::SESSION_KEY => $key]);

    return $user;
}

/**
 * Act as a new staff user of the Tenant with the given CDP roles.
 *
 * @param  list<string>  $roles
 * @param  list<string>  $entitlements
 */
function signInToTenant(Tenant $tenant, array $roles, array $entitlements = ['cdp', 'mobile_app']): User
{
    return signInWithRoles(User::factory()->for($tenant)->create(), $roles, $entitlements);
}

/**
 * Anonymise the Member as a new admin of their Tenant would (HITL 10b, ADR-043).
 */
function anonymise(Member $member, ?string $reason = null): void
{
    $by = User::factory()->create(['tenant_id' => $member->tenant_id]);
    CurrentTenant::run($member->tenant_id, fn () => app(AnonymiseMember::class)->handle($member, $reason, $by));
}

/*
| The Genie POS API (slice 5)
*/

/**
 * Let Genie POS call the API: Keycloak publishes its signing keys, and has these Organizations for genie-auth's
 * TenantDirectory to read. By default Tenant 3, Hungry House, has the CDP and the mobile app, and Tenant 1000, Genie,
 * has neither.
 *
 * @param  list<array<string, mixed>>|null  $organizations
 */
function fakeGeniePos(?array $organizations = null): void
{
    test()->keycloak->jwks();
    fakeOrganizations($organizations ?? [organization(3, 'Hungry House'), organization(1000, 'Genie', ['dashboard'])]);
}

/**
 * Keycloak's admin API as the CDP's `cdp-admin` service account reads it: a token, then Organizations by tenant_id.
 * Called again, it replaces the Organizations.
 *
 * @param  list<array<string, mixed>>  $organizations
 */
function fakeOrganizations(array $organizations): void
{
    FakeOrganizations::install($organizations);
}

/**
 * A Keycloak Organization as the admin API returns it with `briefRepresentation=false`.
 *
 * @param  list<string>  $entitlements
 * @return array<string, mixed>
 */
function organization(int $tenantId, string $name, array $entitlements = ['dashboard', 'cdp', 'mobile_app'], bool $enabled = true): array
{
    return FakeOrganizations::organization($tenantId, $name, $entitlements, $enabled);
}

/**
 * The headers of a Genie POS request for the Tenant.
 *
 * @param  array<string, string>  $headers
 * @return array<string, string>
 */
function posHeaders(int $tenantId = 3, array $headers = []): array
{
    return ['Authorization' => 'Bearer '.FakeKeycloak::serviceToken(), 'Genie-Tenant-Id' => (string) $tenantId, ...$headers];
}

/**
 * @param  array<string, mixed>  $query
 */
function posGet(string $uri, array $query = [], int $tenantId = 3): TestResponse
{
    return test()->getJson('/api/v1/'.$uri.($query === [] ? '' : '?'.http_build_query($query)), posHeaders($tenantId));
}

/**
 * @param  array<string, mixed>  $body
 */
function posPost(string $uri, array $body, ?string $idempotencyKey = null, int $tenantId = 3): TestResponse
{
    return test()->postJson('/api/v1/'.$uri, $body, posHeaders($tenantId, ['Idempotency-Key' => $idempotencyKey ?? (string) Str::uuid()]));
}

/**
 * A Genie POS event envelope for Tenant 3.
 *
 * @param  array<string, mixed>  $data
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function posEvent(string $type, array $data, array $overrides = []): array
{
    return [
        'event_id' => (string) Str::uuid(),
        'event_type' => $type,
        'event_version' => 1,
        'tenant_id' => '3',
        'occurred_at' => '2026-10-20T04:16:02Z',
        'producer' => 'genie-pos',
        'data' => $data,
        ...$overrides,
    ];
}

/**
 * An OrderCompleted event: by default a Walk-in's order ORD-1, version 1.
 *
 * @param  array<string, mixed>  $data
 * @param  array<string, mixed>  $overrides  of the envelope
 * @return array<string, mixed>
 */
function orderCompleted(array $data = [], array $overrides = []): array
{
    return posEvent('OrderCompleted', [
        'pos_order_id' => 'ORD-1',
        'order_version' => 1,
        'outlet_id' => 'OUT-12',
        'business_date' => '2026-10-20',
        'completed_at' => '2026-10-20T04:16:00Z',
        'captured_offline' => false,
        'channel' => 'pos',
        'order_type' => 'dine_in',
        'member' => null,
        'lines' => [['line_id' => '1', 'item_id' => 'ITM-88', 'qty' => 2, 'unit_price' => 1590, 'net' => 3180]],
        'totals' => ['gross' => 3180, 'collected' => 3180, 'currency' => 'MYR'],
        ...$data,
    ], $overrides);
}

/**
 * Deliver the events to POST /events; the sync queue processes them before it answers.
 *
 * @param  array<string, mixed>  ...$events
 */
function deliver(array ...$events): void
{
    posPost('events', ['events' => $events])->assertStatus(202)->assertJsonPath('results.*.status', array_fill(0, count($events), 'accepted'));
}

/*
| Loyalty (slice 6)
*/

/**
 * Turn Hungry House's loyalty programme on with the defaults (P1) and these settings, as a new version in force
 * since the given time: by default before the orders orderCompleted() makes.
 *
 * @param  array<string, mixed>  $settings
 */
function enableLoyalty(array $settings = [], string $since = '2026-01-01T00:00:00Z'): ProgrammeVersion
{
    return CurrentTenant::run(3, fn (): ProgrammeVersion => ProgrammeVersion::query()->create([
        ...ProgrammeVersion::DEFAULTS,
        'enabled' => true,
        ...$settings,
        'version' => ProgrammeVersion::nextNumber(),
        'user_id' => 1,
        'created_at' => $since,
    ]));
}

/**
 * An OrderCompleted for the Member's order, collecting the amount in sen.
 *
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function paid(Member $member, int $collected, array $data = []): array
{
    return orderCompleted(['member' => ['member_id' => $member->id], 'totals' => ['gross' => $collected, 'collected' => $collected, 'currency' => 'MYR'], ...$data]);
}

/**
 * Hold the Member's points for an order, as points-to-cash does, and return the reservation's ID.
 */
function holdPoints(Member $member, int $points, string $posOrderId = 'ORD-1', int $amountDue = 5000, int $hours = 2): string
{
    return CurrentTenant::run(3, fn (): string => app(ReservePoints::class)->handle($member, $points, $posOrderId, 'OUT-12', $amountDue, now()->addHours($hours))->id);
}

/**
 * The Member's Points Ledger, oldest first: [kind, points, balance_after, pos_order_id].
 *
 * @return list<array{string, int, int, string|null}>
 */
function ledger(Member $member): array
{
    return CurrentTenant::run(3, fn (): array => PointEntry::query()->where('member_id', $member->id)->orderBy('id')->get()
        ->map(fn (PointEntry $entry): array => [$entry->kind->value, $entry->points, $entry->balance_after, $entry->pos_order_id])->all());
}

/*
| The consumer API (slice 13a, ADR-029)
*/

/**
 * The headers of a request from the mini program's backend for the Tenant.
 *
 * @param  array<string, string>  $headers
 * @return array<string, string>
 */
function miniProgramHeaders(int $tenantId = 3, array $headers = []): array
{
    return ['Authorization' => 'Bearer '.FakeKeycloak::serviceToken(client: 'genie-mini-program'), 'Genie-Tenant-Id' => (string) $tenantId, ...$headers];
}

/**
 * @param  array<string, mixed>  $query
 */
function consumerGet(string $uri, array $query = [], int $tenantId = 3): TestResponse
{
    return test()->getJson('/api/v1/consumer/'.$uri.($query === [] ? '' : '?'.http_build_query($query)), miniProgramHeaders($tenantId));
}

/**
 * @param  array<string, mixed>  $body
 */
function consumerPost(string $uri, array $body = [], ?string $idempotencyKey = null, int $tenantId = 3): TestResponse
{
    return test()->postJson('/api/v1/consumer/'.$uri, $body, miniProgramHeaders($tenantId, ['Idempotency-Key' => $idempotencyKey ?? (string) Str::uuid()]));
}

/**
 * An OrderCompleted the Mini Program Backend reports (ADR-029): by default a Walk-in's Pickup, with a new UUID.
 *
 * @param  array<string, mixed>  $data
 * @param  array<string, mixed>  $overrides  of the envelope
 * @return array<string, mixed>
 */
function miniProgramOrder(array $data = [], array $overrides = []): array
{
    return orderCompleted(['pos_order_id' => (string) Str::uuid(), 'channel' => 'mini_program', 'order_type' => 'pickup', ...$data], ['producer' => 'genie-mini-program', ...$overrides]);
}

/**
 * Deliver the mini program's events to the consumer API's POST /events; the sync queue processes them before it
 * answers.
 *
 * @param  array<string, mixed>  ...$events
 */
function deliverFromMiniProgram(array ...$events): void
{
    consumerPost('events', ['events' => $events])->assertStatus(202)->assertJsonPath('results.*.status', array_fill(0, count($events), 'accepted'));
}

/**
 * The stored POS event.
 *
 * @param  array<string, mixed>  $event
 */
function storedEvent(array $event): PosEvent
{
    return CurrentTenant::run(3, fn () => PosEvent::query()->where('event_id', $event['event_id'])->sole());
}

/*
| Sign-in (ADR-030) and points-to-cash (slice 13b, ADR-031)
*/

/**
 * Codes go to this sender instead of the log: `last()` is the latest code sent, and `sent` every [phone, code].
 */
function fakeOtpSender(): object
{
    $sender = new class implements OtpSender
    {
        /** @var list<array{string, string, string}> [phone, code, challenge ID] */
        public array $sent = [];

        public function send(string $phone, string $code, OtpChallenge $challenge): void
        {
            $this->sent[] = [$phone, $code, $challenge->id];
        }

        public function last(): string
        {
            return $this->sent[array_key_last($this->sent)][1];
        }
    };
    app()->instance(OtpSender::class, $sender);

    return $sender;
}

/**
 * Ask for a code to sign in with the phone, from one device.
 */
function signInCode(string $phone, string $device = 'device-1', ?string $idempotencyKey = null, int $tenantId = 3): TestResponse
{
    return test()->postJson('/api/v1/consumer/members/otp', ['phone' => $phone], miniProgramHeaders($tenantId, ['Idempotency-Key' => $idempotencyKey ?? (string) Str::uuid(), 'Genie-Device-Id' => $device]));
}

/**
 * Sign in with the code sent for the challenge, with the outlet and the consent ticked (used for a new phone only).
 *
 * @param  array<string, mixed>  $body
 */
function verifySignIn(string $challengeId, string $code, array $body = [], string $device = 'device-1'): TestResponse
{
    return test()->postJson('/api/v1/consumer/members/verify', ['challenge_id' => $challengeId, 'code' => $code, ...$body], miniProgramHeaders(headers: ['Idempotency-Key' => (string) Str::uuid(), 'Genie-Device-Id' => $device]));
}

/**
 * An ES256 key for signing Member Tokens, made once per test run.
 */
function memberTokenKey(): string
{
    static $key;

    if ($key === null) {
        openssl_pkey_export(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']), $key);
    }

    return $key;
}

/**
 * Hold points on the mini program's order, as a cash discount.
 *
 * @param  array<string, mixed>  $body  member_id, order_id, outlet_id, amount_due, points and hold_until
 */
function holdPointsOnOrder(array $body, ?string $idempotencyKey = null): TestResponse
{
    return consumerPost('points/reservations', $body, $idempotencyKey);
}

/**
 * Let go of the points held.
 */
function releasePoints(string $reservationId): TestResponse
{
    return test()->deleteJson("/api/v1/consumer/points/reservations/{$reservationId}", [], miniProgramHeaders());
}

/*
| Vouchers (slice 7)
*/

/**
 * The headers of a request from the mobile app's backend for the Tenant.
 *
 * @param  array<string, string>  $headers
 * @return array<string, string>
 */
function mobileAppHeaders(int $tenantId = 3, array $headers = []): array
{
    return ['Authorization' => 'Bearer '.FakeKeycloak::serviceToken(client: 'genie-mobile-app'), 'Genie-Tenant-Id' => (string) $tenantId, ...$headers];
}

/**
 * @param  array<string, mixed>  $query
 */
function appGet(string $uri, array $query = []): TestResponse
{
    return test()->getJson('/api/v1/consumer/'.$uri.($query === [] ? '' : '?'.http_build_query($query)), mobileAppHeaders());
}

/**
 * @param  array<string, mixed>  $body
 */
function appPost(string $uri, array $body = [], ?string $idempotencyKey = null): TestResponse
{
    return test()->postJson('/api/v1/consumer/'.$uri, $body, mobileAppHeaders(headers: ['Idempotency-Key' => $idempotencyKey ?? (string) Str::uuid()]));
}

function appDelete(string $uri): TestResponse
{
    return test()->deleteJson('/api/v1/consumer/'.$uri, [], mobileAppHeaders());
}

/**
 * A Voucher of Hungry House's: by default RM5 off any bill, valid through 2026.
 *
 * @param  array<string, mixed>  $attributes
 */
function makeVoucher(array $attributes = []): Voucher
{
    return CurrentTenant::run(3, fn (): Voucher => Voucher::query()->create([
        'name' => 'RM5 off',
        'discount_type' => 'amount',
        'amount' => 500,
        'min_spend' => 0,
        'valid_from' => '2026-01-01',
        'valid_until' => '2026-12-31',
        'created_by' => 1,
        ...$attributes,
    ]));
}

/**
 * A Test Phone of the Tenant's (K2e), ticked in Send Test to begin with unless said otherwise.
 *
 * @param  string  $phone  normalised (60123456789)
 */
function testPhone(string $phone, int $tenantId = 3, ?string $name = null, bool $preselected = true): TestPhone
{
    return CurrentTenant::run($tenantId, fn (): TestPhone => TestPhone::query()->create([
        'phone' => $phone, 'name' => $name, 'preselected' => $preselected, 'added_by' => 1, 'created_at' => now(),
    ]));
}

/**
 * Issue the Voucher to the Members, as a Campaign's Broadcast does, and return what came of it.
 *
 * @return array{issue_id: int, members: int, issued: int, already_held: int}
 */
function issueVoucher(Voucher $voucher, Member ...$members): array
{
    // Each issue is a new Broadcast's: issuing again for the same one would do nothing.
    static $broadcastId = 0;
    $source = IssueSource::broadcast(++$broadcastId, 'Everyone', 1, 1, 'Everyone', now()->subDay(), 1);

    return CurrentTenant::run(3, fn (): array => app(VoucherWallets::class)->issue(
        $voucher->id,
        array_map(fn (Member $member): string => $member->id, $members),
        $source,
    ));
}

/**
 * The Member's unused copy of the Voucher.
 */
function copyOf(Voucher $voucher, Member $member): MemberVoucher
{
    return CurrentTenant::run(3, fn (): MemberVoucher => MemberVoucher::query()->where('voucher_id', $voucher->id)->where('member_id', $member->id)->latest('issued_at')->firstOrFail());
}

/**
 * A POS Order of the Member's on a day (Malaysian noon), using the Voucher's copy when given.
 *
 * @param  array<string, mixed>  $order
 * @param  array<string, mixed>  $reservation
 */
function orderOn(Member $member, string $date, array $order = [], ?MemberVoucher $copy = null, array $reservation = []): PosOrder
{
    return CurrentTenant::run(3, function () use ($member, $date, $order, $copy, $reservation): PosOrder {
        $placed = PosOrder::factory()->visitOf($member)->create([
            'business_date' => $date,
            'completed_at' => "{$date}T04:00:00Z",
            'gross' => $order['collected'] ?? 3000,
            'collected' => 3000,
            ...$order,
        ]);

        if ($copy !== null) {
            Reservation::query()->create([
                'kind' => 'voucher', 'member_id' => $member->id, 'member_voucher_id' => $copy->id, 'pos_order_id' => $placed->pos_order_id,
                'outlet_id' => $placed->outlet_id, 'discount' => 500, 'currency' => 'MYR', 'status' => 'confirmed',
                'expires_at' => $placed->completed_at, 'confirmed_at' => $placed->completed_at, ...$reservation,
            ]);
        }

        return $placed;
    });
}

/*
| Outreach (slices 9, 10 and 10b): the Prebuilt Lapsing Segment with Members in it.
*/

function lapsingSegment(int $tenantId = 3): Segment
{
    SyncPrebuiltSegments::forTenant($tenantId);

    return CurrentTenant::run($tenantId, fn () => Segment::query()->where('prebuilt_key', 'lapsing')->firstOrFail());
}

/**
 * A Member of the Tenant in the lapsing stage, in the marts and in the Customer API.
 *
 * @param  array<string, bool>  $consent
 */
function lapsingMember(Tenant $tenant, array $consent = ['sms' => true]): Member
{
    $member = Member::factory()->for($tenant)->withConsent($consent)->create();
    WarehouseMarts::profile(['tenant_id' => $tenant->id, 'member_id' => $member->id, 'lifecycle_stage' => 'lapsing', 'consent_sms' => $consent['sms'] ?? false]);

    return $member;
}

/**
 * A delivery address the Member added in the app (HITL 11): in Bangsar, Kuala Lumpur, unless overridden. Their first
 * is their primary.
 *
 * @param  array<string, mixed>  $overrides
 */
function giveAddress(Member $member, array $overrides = [], bool $primary = false): MemberAddress
{
    $address = ['label' => 'home', 'line1' => '12, Jalan Telawi 3', 'line2' => null, 'postcode' => '59100', 'city' => 'Kuala Lumpur', 'state' => 'kuala_lumpur', ...$overrides];

    return CurrentTenant::run($member->tenant_id, fn (): MemberAddress => app(MemberAddresses::class)->add($member, $address, $primary, ConsentSource::App));
}

/*
| Banners and Pop-ups (D6)
*/

/**
 * A banner or pop-up as staff save it: by default a pop-up on the Mobile App and the Mini Program, in indigo, that
 * opens the menu and shows.
 *
 * @param  array<string, mixed>  $overrides
 */
function contentDraft(array $overrides = []): ContentDraft
{
    $draft = [
        'kind' => ContentKind::Popup,
        'platforms' => [ContentPlatform::App, ContentPlatform::Mini],
        'message' => 'Weekend Special: 20% off all mains',
        'colour' => '#4f46e5',
        'image' => null,
        'keepImage' => false,
        'button' => ContentButton::Menu,
        'voucherId' => null,
        'shown' => true,
        ...$overrides,
    ];

    return new ContentDraft(...$draft);
}

/**
 * Save a banner or pop-up for Hungry House as user 1.
 *
 * @param  array<string, mixed>  $overrides
 */
function makeContent(array $overrides = []): ContentItem
{
    return CurrentTenant::run(3, fn (): ContentItem => app(Content::class)->create(contentDraft($overrides), 1)->item);
}

/**
 * Saves the Tenant's Messaging Rules: by default the ones a test of the cap or the quiet hours was written for, before
 * the prototype's (3 a week, 9pm to 9am) became the defaults (K4).
 */
function messagingRules(string $from = '22:00', string $until = '09:00', int $messages = 1, int $days = 3, int $tenantId = 3): void
{
    CurrentTenant::run($tenantId, fn () => app(MessagingSettings::class)->save(new MessagingRules($from, $until, $messages, $days), 1));
}

/**
 * Saves the Tenant's channel order (ADR-046), the rest of its Messaging Rules as they are.
 *
 * @param  list<MessageChannel>  $order
 */
function channelOrder(array $order, int $tenantId = 3): void
{
    $settings = app(MessagingSettings::class);
    CurrentTenant::run($tenantId, fn () => $settings->save($settings->rules()->withChannelOrder($order), 1));
}

/**
 * An Automation as the builder saves it (K8b), switched on now: on its trigger's first timing, with no message unless
 * one is given.
 *
 * @param  array<string, mixed>  $overrides
 */
function automation(string $trigger, array $overrides = []): Automation
{
    $trigger = AutomationTrigger::from($trigger);
    $timing = AutomationTiming::from((string) ($overrides['timing'] ?? $trigger->timings()[0]->value));

    return CurrentTenant::run(3, fn () => Automation::query()->create([
        'name' => Str::headline($trigger->value),
        'trigger' => $trigger,
        'timing' => $timing,
        'timing_value' => match ($timing) {
            AutomationTiming::DaysAfter => 1,
            AutomationTiming::DaysBefore => 7,
            AutomationTiming::Within => 10,
            default => null,
        },
        'offer' => isset($overrides['voucher_id']) ? 'voucher' : null,
        'created_by' => test()->user->id,
        'active_since' => now(),
        ...$overrides,
    ]));
}

/**
 * An SMS as the builder keeps it: staff's text, and as it is sent, `RM0` and the brand first.
 *
 * @return array<string, mixed>
 */
function smsMessage(string $body): array
{
    $sms = BroadcastText::compose($body, 'Hungry House');

    return ['channels' => ['sms'], 'body' => BroadcastText::body($body, 'Hungry House'), 'text' => $sms->text, 'encoding' => $sms->encoding];
}

/**
 * Runs the Automations, as the scheduler does every 5 minutes.
 */
function runAutomations(): void
{
    test()->artisan(RunAutomations::class)->assertSuccessful();
}

/**
 * A customer signed up at the till with SMS consent: they join and first visit at once.
 */
function signUpAtTill(string $phone, string $orderId = 'ORD-1'): Member
{
    deliver(orderCompleted(['pos_order_id' => $orderId, 'completed_at' => now()->toIso8601String(), 'business_date' => now()->setTimezone('Asia/Kuala_Lumpur')->toDateString(), 'member' => [
        'phone' => $phone, 'first_name' => 'Aina', 'consent' => ['sms' => true, 'email' => false, 'whatsapp' => false],
    ]]));

    return CurrentTenant::run(3, fn () => Member::query()->where('phone', MalaysianPhone::mobile($phone))->sole());
}

/** The Campaign the builder last made. */
function lastBuilt(): Campaign
{
    return CurrentTenant::run(3, fn () => Campaign::query()->latest('id')->firstOrFail());
}

/**
 * A Win Back plan by SMS to the Lapsing Segment, sent now, as the builder posts it.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function winBackPlan(array $overrides = []): array
{
    return [
        'name' => 'Win Back Lapsing Members',
        'goal' => 'win_back',
        'details' => ['dayparts' => [], 'days' => [], 'festival_other' => false],
        'segment_id' => lapsingSegment()->id,
        'voucher_id' => null,
        'channels' => ['sms'],
        'whatsapp_template_id' => null,
        'fills' => ['first_name' => ['source' => 'first_name', 'fallback' => 'there']],
        'sms_body' => 'Hi {{first_name}}, we miss you. Come back this week!',
        'sms_own' => true,
        'no_app_body' => null,
        'push_title' => null,
        'push_body' => null,
        'push_own' => false,
        'when' => 'now',
        'send_on' => null,
        'send_time' => null,
        'repeat' => null,
        'starts_on' => null,
        'ends_on' => null,
        'leave_out_recent' => true,
        'places' => [],
        'promotion_spend' => null,
        'step' => 4,
        ...$overrides,
    ];
}

/**
 * Points the Member can spend that expire on the day: a staff adjustment's, its expiry moved to the day.
 */
function pointsExpiringOn(Member $member, int $points, string $expiresOn): void
{
    CurrentTenant::run($member->tenant_id, fn () => CustomerDatabase::transaction(function () use ($member, $points, $expiresOn): void {
        $entry = app(PointsLedger::class)->adjust($member->id, $points, (new User)->forceFill(['id' => 1]), 'Test');
        PointLot::query()->where('point_entry_id', $entry->id)->update(['expires_on' => $expiresOn]);
    }));
}
