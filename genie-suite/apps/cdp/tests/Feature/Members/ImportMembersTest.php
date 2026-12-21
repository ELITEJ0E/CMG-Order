<?php

use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Loyalty\PointEntry;
use App\Customer\Loyalty\PointKind;
use App\Customer\Loyalty\PointLot;
use App\Customer\Members\AuditAction;
use App\Customer\Members\Channel;
use App\Customer\Members\ConsentSource;
use App\Customer\Members\Imports\ImportFile;
use App\Customer\Members\Imports\ImportStatus;
use App\Customer\Members\Imports\MemberImport;
use App\Customer\Members\Imports\MemberImportRow;
use App\Customer\Members\Imports\MemberImportRun;
use App\Customer\Members\Imports\PruneMemberImports;
use App\Customer\Members\Imports\ResumeMemberImports;
use App\Customer\Members\Imports\RunMemberImport;
use App\Customer\Members\JoinSource;
use App\Customer\Members\Member;
use App\Customer\Members\MemberAudit;
use App\Customer\Members\MemberConsent;
use App\Customer\Moments\MemberMoment;
use App\Customer\Orders\KnownOutlets;
use App\Customer\Orders\PosOrder;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Gate;

/*
| Import Members (CDP HITL 60): profiles with their consent, one column per channel, and opening points balances, from
| the system the Tenant used before. The mobile is the identity; a Member on file gains only what they have empty, and
| consent counts only when newer; one opening balance per Member, against the total staff type.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-11-25T02:00:00Z');
});

const PROFILE_HEADER = 'mobile,name,email,birthday,sms_consent,email_consent,whatsapp_consent,consent_date,consent_source,legacy_member_id';

/**
 * @param  list<string>  $lines
 */
function importCsvFile(array $lines, string $name = 'legacy_members.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, implode("\r\n", $lines)."\r\n");
}

/**
 * Uploads the file and starts it with each column mapped to the field of its header's name.
 *
 * @param  list<string>  $lines
 */
function importFile(string $kind, array $lines, ?int $expectedPoints = null): MemberImport
{
    test()->post('/members/imports', ['kind' => $kind, 'file' => importCsvFile($lines)])->assertRedirect();
    $draft = CurrentTenant::run(3, fn (): MemberImport => MemberImport::query()->latest('id')->firstOrFail());
    $mapping = array_flip($draft->header);

    test()->put("/members/imports/{$draft->id}", ['kind' => $kind, 'mapping' => $mapping, 'expected_points' => $expectedPoints])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/members/imports');

    return CurrentTenant::run(3, fn (): MemberImport => $draft->fresh());
}

/**
 * @return array<string, array{bool, string, string|null}> each channel's current consent: granted, source, recorded_at
 */
function importedConsent(Member $member): array
{
    return CurrentTenant::run(3, fn (): array => MemberConsent::current()->where('member_id', $member->id)->get()
        ->mapWithKeys(fn (MemberConsent $row): array => [$row->channel->value => [$row->granted, $row->source->value, $row->recorded_at->toIso8601String()]])
        ->all());
}

function importedMember(string $phone): ?Member
{
    return CurrentTenant::run(3, fn (): ?Member => Member::query()->where('phone', $phone)->first());
}

test('only admins import Members: the sidebar offers it to them alone', function (string $role, bool $allowed) {
    signInToTenant($this->tenant, [$role]);

    $this->get('/members')->assertInertia(fn ($page) => $page->where('nav.import', $allowed));
    $this->get('/members/imports')->assertStatus($allowed ? 200 : 403);
    $this->get('/members/imports/create')->assertStatus($allowed ? 200 : 403);
    $this->post('/members/imports', ['kind' => 'profiles', 'file' => importCsvFile([PROFILE_HEADER, '0128841920,Aiman,,,Yes,,,,,'])])->assertStatus($allowed ? 302 : 403);
})->with([['admin', true], ['support', false], ['marketer', false], ['analyst', false]]);

test('the sidebar offers Import Members only with what its pages need: Members\' personal data too', function () {
    signInToTenant($this->tenant, ['admin']);
    Gate::before(fn ($user, string $ability): ?bool => $ability === 'members.view_personal' ? false : null);

    $this->get('/members')->assertInertia(fn ($page) => $page->where('nav.import', false));
    $this->get('/members/imports')->assertForbidden();
});

test('an upload is a draft: Check & Import shows its columns with the first row, and how many rows', function () {
    signInToTenant($this->tenant, ['admin']);

    // Excel's CSV on Windows: Windows-1252, with a blank row.
    $bytes = "phone_no,customer_name,opt_in\r\n+60 12 884 1920,Ren\xE9e Tan,Yes\r\n,,\r\n0193808466,Mei Ling,No\r\n";
    $this->post('/members/imports', ['kind' => 'profiles', 'file' => UploadedFile::fake()->createWithContent('old.csv', $bytes)])->assertRedirect();
    $draft = CurrentTenant::run(3, fn (): MemberImport => MemberImport::query()->sole());

    expect($draft->status)->toBe(ImportStatus::Draft);
    $this->get('/members/imports')->assertInertia(fn ($page) => $page->where('imports', []));
    $this->get("/members/imports/{$draft->id}/edit")->assertInertia(fn ($page) => $page
        ->component('Members/Imports/Create')
        ->where('draft.fileName', 'old.csv')
        ->where('draft.rows', 2)
        ->where('draft.columns', [
            ['header' => 'phone_no', 'sample' => '+60 12 884 1920'],
            ['header' => 'customer_name', 'sample' => 'Renée Tan'],
            ['header' => 'opt_in', 'sample' => 'Yes'],
        ])
        ->where('kinds.0.fields', ['mobile', 'name', 'email', 'birthday', 'sms_consent', 'email_consent', 'whatsapp_consent', 'consent_date', 'consent_source', 'legacy_member_id', 'join_outlet']));
});

test('a file with no rows under its header, or not a CSV, is refused', function () {
    signInToTenant($this->tenant, ['admin']);

    $this->post('/members/imports', ['kind' => 'profiles', 'file' => importCsvFile([PROFILE_HEADER])])->assertSessionHasErrors('file');
    $this->post('/members/imports', ['kind' => 'profiles', 'file' => UploadedFile::fake()->create('members.xlsx', 10)])->assertSessionHasErrors('file');
});

test('a profiles import needs the mobile and at least one consent column mapped: consent is never assumed', function () {
    signInToTenant($this->tenant, ['admin']);
    $this->post('/members/imports', ['kind' => 'profiles', 'file' => importCsvFile(['mobile,name,marketing_consent', '0128841920,Aiman,Yes'])]);
    $draft = CurrentTenant::run(3, fn (): MemberImport => MemberImport::query()->sole());

    $this->put("/members/imports/{$draft->id}", ['kind' => 'profiles', 'mapping' => ['name' => 1]])->assertSessionHasErrors('mapping');
    $this->put("/members/imports/{$draft->id}", ['kind' => 'profiles', 'mapping' => ['mobile' => 0, 'name' => 1]])->assertSessionHasErrors('mapping');
    $this->put("/members/imports/{$draft->id}", ['kind' => 'profiles', 'mapping' => ['mobile' => 0, 'name' => 0, 'sms_consent' => 2]])->assertSessionHasErrors('mapping.name');

    expect($draft->fresh()->status)->toBe(ImportStatus::Draft);
});

test('a new Member joins through Import, at no outlet, unverified, with no Moment, and each channel\'s consent from its own column', function () {
    signInToTenant($this->tenant, ['admin']);

    $import = importFile('profiles', [PROFILE_HEADER, '+60 12 884 1920,Aiman Hakim,aiman@example.com,14 May 1994,Yes,No,,12/10/2025,Website form,L-0042']);

    expect($import->status)->toBe(ImportStatus::Done)
        ->and([$import->rows, $import->taken, $import->held, $import->created_members, $import->matched_members])->toBe([1, 1, 0, 1, 0]);

    $member = importedMember('60128841920');
    expect($member->join_source)->toBe(JoinSource::Import)
        ->and($member->joined_outlet_id)->toBeNull()
        ->and($member->phone_verified_at)->toBeNull()
        ->and([$member->first_name, $member->last_name, $member->email, $member->birthday->toDateString(), $member->legacy_member_id])
        ->toBe(['Aiman Hakim', null, 'aiman@example.com', '1994-05-14', 'L-0042'])
        ->and(CurrentTenant::run(3, fn () => MemberMoment::query()->count()))->toBe(0);

    // SMS granted and email refused, as their columns say; WhatsApp's cell is empty, so nothing; push is never in a file.
    expect(importedConsent($member))->toBe([
        'email' => [false, 'import', '2025-10-11T16:00:00+00:00'],
        'sms' => [true, 'import', '2025-10-11T16:00:00+00:00'],
    ]);
    $row = CurrentTenant::run(3, fn (): MemberConsent => MemberConsent::query()->where('channel', Channel::Sms)->sole());
    expect([$row->note, $row->member_import_id, $row->user_id])->toBe(['Website form', $import->id, $import->user_id]);

    $audit = CurrentTenant::run(3, fn (): MemberAudit => MemberAudit::query()->sole());
    expect($audit->action)->toBe(AuditAction::Imported)
        ->and($audit->changes)->toBe(['fields' => ['phone', 'first_name', 'email', 'birthday', 'legacy_member_id'], 'member_import_id' => $import->id]);
});

test('a Member on file gains only what they have empty, and a consent older than theirs stays history', function () {
    signInToTenant($this->tenant, ['admin']);
    $aiman = Member::factory()->create(['tenant_id' => 3, 'phone' => '60128841920', 'first_name' => 'Aiman', 'email' => null, 'birthday' => null]);
    CurrentTenant::run(3, function () use ($aiman): void {
        // He withdrew SMS on 3 Nov 2026 and gave WhatsApp at the till; email was never asked.
        MemberConsent::query()->create(['member_id' => $aiman->id, 'channel' => Channel::Sms, 'granted' => false, 'source' => ConsentSource::OptOutPage, 'recorded_at' => '2026-11-03T04:00:00Z']);
        MemberConsent::query()->create(['member_id' => $aiman->id, 'channel' => Channel::Whatsapp, 'granted' => true, 'source' => ConsentSource::Pos, 'recorded_at' => '2026-01-10T04:00:00Z']);
    });

    $import = importFile('profiles', [
        PROFILE_HEADER,
        '0128841920,Aiman Hakim,aiman@example.com,1994-05-14,Yes,Yes,No,12 Oct 2025,Old CRM,L-0042',
    ]);

    expect([$import->created_members, $import->matched_members])->toBe([0, 1]);
    $aiman = importedMember('60128841920');
    expect([$aiman->first_name, $aiman->email, $aiman->birthday->toDateString(), $aiman->join_source])->toBe(['Aiman', 'aiman@example.com', '1994-05-14', JoinSource::Pos]);

    // SMS stays withdrawn and WhatsApp granted (theirs are newer); email had nothing, so the file's Yes holds.
    expect(importedConsent($aiman))->toBe([
        'email' => [true, 'import', '2025-10-11T16:00:00+00:00'],
        'sms' => [false, 'opt_out_page', '2026-11-03T04:00:00+00:00'],
        'whatsapp' => [true, 'pos', '2026-01-10T04:00:00+00:00'],
    ]);
    // The file's older SMS Yes is kept as history.
    expect(CurrentTenant::run(3, fn () => MemberConsent::query()->where('source', ConsentSource::Import)->count()))->toBe(3);
});

test('a consent in the file newer than the Member\'s own is the one in force: a later Yes or No wins', function () {
    signInToTenant($this->tenant, ['admin']);
    $aiman = Member::factory()->create(['tenant_id' => 3, 'phone' => '60128841920', 'first_name' => 'Aiman']);
    CurrentTenant::run(3, function () use ($aiman): void {
        // SMS withdrawn and WhatsApp given in January 2026, before the file's 12 Oct 2026.
        MemberConsent::query()->create(['member_id' => $aiman->id, 'channel' => Channel::Sms, 'granted' => false, 'source' => ConsentSource::OptOutPage, 'recorded_at' => '2026-01-10T04:00:00Z']);
        MemberConsent::query()->create(['member_id' => $aiman->id, 'channel' => Channel::Whatsapp, 'granted' => true, 'source' => ConsentSource::Pos, 'recorded_at' => '2026-01-10T04:00:00Z']);
    });

    importFile('profiles', [PROFILE_HEADER, '0128841920,Aiman,,,Yes,,No,12 Oct 2026,Old CRM,L-0042']);

    expect(importedConsent(importedMember('60128841920')))->toBe([
        'sms' => [true, 'import', '2026-10-11T16:00:00+00:00'],
        'whatsapp' => [false, 'import', '2026-10-11T16:00:00+00:00'],
    ]);
});

test('join_outlet sets where an imported Member joined, by an outlet\'s ID in any case; an unknown one imports them at none, counted', function () {
    signInToTenant($this->tenant, ['admin']);
    // The CDP knows outlets by the IDs its orders and joins carry.
    PosOrder::factory()->create(['tenant_id' => 3, 'outlet_id' => 'HH-KLCC']);
    Member::factory()->create(['tenant_id' => 3, 'phone' => '60100000001', 'joined_outlet_id' => 'HH-PJ']);

    $import = importFile('profiles', [
        'mobile,sms_consent,join_outlet',
        '0128841920,Yes, hh-klcc ',
        '0193808466,Yes,HH-PJ',
        '0175550001,Yes,Old Klang Road',
        '0175550002,Yes,',
    ]);

    expect([$import->taken, $import->held, $import->created_members, $import->unknown_outlets])->toBe([4, 0, 4, 1])
        ->and(importedMember('60128841920')->joined_outlet_id)->toBe('HH-KLCC')
        ->and(importedMember('60193808466')->joined_outlet_id)->toBe('HH-PJ')
        ->and(importedMember('60175550001')->joined_outlet_id)->toBeNull()
        ->and(importedMember('60175550002')->joined_outlet_id)->toBeNull()
        // Still not a join (HITL 65): they joined through Import, with no Moment.
        ->and(importedMember('60128841920')->join_source)->toBe(JoinSource::Import)
        ->and(CurrentTenant::run(3, fn () => MemberMoment::query()->count()))->toBe(0);

    $audit = CurrentTenant::run(3, fn (): MemberAudit => MemberAudit::query()->where('member_id', importedMember('60128841920')->id)->sole());
    expect($audit->changes['fields'])->toBe(['phone', 'joined_outlet_id']);

    $this->get('/members/imports')->assertInertia(fn ($page) => $page->where('imports.0.unknownOutlets', 1));
});

test('a Member on file gains the outlet only when they joined through Import and have none', function () {
    signInToTenant($this->tenant, ['admin']);
    PosOrder::factory()->create(['tenant_id' => 3, 'outlet_id' => 'HH-KLCC']);
    Member::factory()->create(['tenant_id' => 3, 'phone' => '60128841920', 'join_source' => JoinSource::Import, 'joined_outlet_id' => null]);
    Member::factory()->create(['tenant_id' => 3, 'phone' => '60193808466', 'join_source' => JoinSource::MiniProgram, 'joined_outlet_id' => null]);
    Member::factory()->create(['tenant_id' => 3, 'phone' => '60175550001', 'join_source' => JoinSource::Import, 'joined_outlet_id' => 'HH-PJ']);

    importFile('profiles', ['mobile,sms_consent,join_outlet', '0128841920,Yes,HH-KLCC', '0193808466,Yes,HH-KLCC', '0175550001,Yes,HH-KLCC']);

    expect(importedMember('60128841920')->joined_outlet_id)->toBe('HH-KLCC')
        ->and(importedMember('60193808466')->joined_outlet_id)->toBeNull()
        ->and(importedMember('60175550001')->joined_outlet_id)->toBe('HH-PJ');
});

test('an outlet is matched by its name too, once the CDP has names; a name two outlets share matches neither', function () {
    $outlets = ['HH-KLCC' => 'Hungry House KLCC', 'HH-PJ' => 'Hungry House PJ', 'HH-PJ2' => 'Hungry House PJ', 'HH-SA' => null];

    expect(KnownOutlets::match(' hungry house klcc ', $outlets))->toBe('HH-KLCC')
        ->and(KnownOutlets::match('hh-sa', $outlets))->toBe('HH-SA')
        ->and(KnownOutlets::match('Hungry House PJ', $outlets))->toBeNull()
        ->and(KnownOutlets::match('', $outlets))->toBeNull();
});

test('without a consent_date, consent is recorded only on a channel the Member has none on, and dated the import', function () {
    signInToTenant($this->tenant, ['admin']);
    $member = Member::factory()->create(['tenant_id' => 3, 'phone' => '60193808466']);
    CurrentTenant::run(3, fn () => MemberConsent::query()->create(['member_id' => $member->id, 'channel' => Channel::Sms, 'granted' => false, 'source' => ConsentSource::Pos, 'recorded_at' => '2025-01-01T00:00:00Z']));

    importFile('profiles', ['mobile,sms_consent,email_consent', '0193808466,Yes,Yes']);

    expect(importedConsent($member))->toBe([
        'email' => [true, 'import', '2026-11-25T02:00:00+00:00'],
        'sms' => [false, 'pos', '2025-01-01T00:00:00+00:00'],
    ]);
});

test('rows that fail are held back with their reason, returned in a file to fix and import again', function () {
    signInToTenant($this->tenant, ['admin']);

    $import = importFile('profiles', [
        PROFILE_HEADER,
        '0128841920,Aiman,,,Yes,,,,,',
        '0312345678,Landline,,,Yes,,,,,',
        '0193808466,Mei Ling,not-an-email,,Yes,,,,,',
        '0172223333,Kumar,,31/02/1990,Yes,,,,,',
        '0175556666,Siti,,,Maybe,,,,,',
        '+60128841920,Aiman again,,,No,,,,,',
        '0189990000,Ahmad,,,Yes,,,01/01/2099,,',
    ]);

    expect([$import->status, $import->rows, $import->taken, $import->held])->toBe([ImportStatus::Done, 7, 1, 6]);

    $this->get('/members/imports')->assertInertia(fn ($page) => $page
        ->component('Members/Imports/Index')
        ->where('imports.0.fileName', 'legacy_members.csv')
        ->where('imports.0.taken', 1)
        ->where('imports.0.held', 6)
        ->where('imports.0.heldFile', true));

    $csv = $this->get("/members/imports/{$import->id}/held")->assertOk()->streamedContent();
    $lines = array_map(str_getcsv(...), explode("\n", trim(str_replace("\xEF\xBB\xBF", '', $csv))));

    expect(array_map(fn (array $line): array => [$line[0], $line[10], $line[11]], $lines))->toBe([
        ['mobile', 'line', 'reason'],
        ['0312345678', '3', 'The mobile is not a Malaysian mobile number.'],
        ['0193808466', '4', 'The email is not an email address.'],
        ['0172223333', '5', 'The birthday is not a date.'],
        ['0175556666', '6', 'The sms_consent is not Yes or No.'],
        // A cell that starts as a formula would comes back as text (ImportFile::forSpreadsheet).
        ["'+60128841920", '7', 'The mobile is on an earlier row too: only that row is imported.'],
        ['0189990000', '8', 'The consent_date is after today.'],
    ]);

    // The rows taken keep no personal data once the import is done (ADR-022).
    expect(CurrentTenant::run(3, fn () => MemberImportRow::query()->whereNotNull('cells')->count()))->toBe(6);
});

test('an import writes the change log: who, which file, rows taken and held', function () {
    $admin = signInToTenant($this->tenant, ['admin']);

    $import = importFile('profiles', [PROFILE_HEADER, '0128841920,Aiman,,,Yes,,,,,', 'x,Bad,,,Yes,,,,,']);

    $entry = CurrentTenant::run(3, fn (): ChangeLogEntry => ChangeLogEntry::query()->sole());
    expect([$entry->user_id, $entry->area, $entry->action, $entry->subject_type, $entry->subject_id])
        ->toBe([$admin->id, ChangeArea::Imports, 'import.profiles', 'member_import', (string) $import->id])
        // jsonb keeps its own key order.
        ->and($entry->details)->toEqual([
            ['field' => 'file', 'before' => null, 'after' => 'legacy_members.csv'],
            ['field' => 'result', 'before' => null, 'after' => 'done'],
            ['field' => 'rows', 'before' => null, 'after' => 2],
            ['field' => 'imported', 'before' => null, 'after' => 1],
            ['field' => 'held_back', 'before' => null, 'after' => 1],
        ]);

    // The log is never rewritten.
    expect(fn () => CurrentTenant::run(3, fn () => $entry->forceFill(['action' => 'x'])->save()))->toThrow(Exception::class);
});

test('a large file is applied a batch at a time', function () {
    signInToTenant($this->tenant, ['admin']);
    $lines = [PROFILE_HEADER];

    foreach (range(1, 501) as $n) {
        $lines[] = sprintf('01%08d,Member %d,,,Yes,,,,,', 20000000 + $n, $n);
    }

    $import = importFile('profiles', $lines);

    expect([$import->status, $import->taken, $import->created_members])->toBe([ImportStatus::Done, 501, 501])
        ->and(CurrentTenant::run(3, fn () => Member::query()->where('join_source', JoinSource::Import)->count()))->toBe(501);
});

test('opening balances: one lot per Member, expiring on the file\'s day or by the programme from today', function () {
    signInToTenant($this->tenant, ['admin']);
    enableLoyalty(['expiry_months' => 12]);
    $aiman = Member::factory()->create(['tenant_id' => 3, 'phone' => '60128841920']);
    $mei = Member::factory()->create(['tenant_id' => 3, 'phone' => '60193808466']);
    $siti = Member::factory()->create(['tenant_id' => 3, 'phone' => '60175556666']);

    $import = importFile('balances', [
        'mobile,points_balance,points_expiry_date',
        '+60 12 884 1920,"1,450",31 Dec 2026',
        '0193808466,300,',
        '0175556666,0,',
    ], expectedPoints: 1750);

    expect([$import->status, $import->taken, $import->held, $import->points])->toBe([ImportStatus::Done, 3, 0, 1750])
        ->and(ledger($aiman))->toBe([['opening', 1450, 1450, null]])
        ->and(ledger($mei))->toBe([['opening', 300, 300, null]])
        ->and(ledger($siti))->toBe([]);

    $lots = CurrentTenant::run(3, fn () => PointLot::query()->orderBy('id')->get(['points', 'expires_on'])->map(fn (PointLot $lot): array => [$lot->points, $lot->expires_on?->toDateString()])->all());
    // The file's day, or the programme's 12 months from today (25 Nov 2026, MYT).
    expect($lots)->toBe([[1450, '2026-12-31'], [300, '2027-11-25']])
        ->and(CurrentTenant::run(3, fn () => PointEntry::query()->where('kind', PointKind::Opening)->pluck('member_import_id')->unique()->all()))->toBe([$import->id]);
});

test('a balances file whose total is not the one typed is refused, and no points move', function () {
    signInToTenant($this->tenant, ['admin']);
    enableLoyalty();
    $aiman = Member::factory()->create(['tenant_id' => 3, 'phone' => '60128841920']);

    $import = importFile('balances', ['mobile,points_balance', '0128841920,1450', '0193808466,300'], expectedPoints: 2000);

    expect($import->status)->toBe(ImportStatus::Refused)
        ->and($import->failure)->toBe('The file\'s points add up to 1,750, not the 2,000 typed. Nothing was imported.')
        ->and(ledger($aiman))->toBe([]);

    // Refused, it keeps no personal data, and the change log says so (HITL 68, HITL 64).
    CurrentTenant::run(3, function () use ($import): void {
        expect($import->file)->toBeNull()
            ->and(MemberImportRow::query()->whereNotNull('cells')->count())->toBe(0)
            ->and(collect(ChangeLogEntry::query()->sole()->details)->firstWhere('field', 'result')['after'])->toBe('refused');
    });
});

test('a balance for a phone that is no Member\'s, or a Member with an opening balance already, is held back', function () {
    signInToTenant($this->tenant, ['admin']);
    enableLoyalty();
    $aiman = Member::factory()->create(['tenant_id' => 3, 'phone' => '60128841920']);

    importFile('balances', ['mobile,points_balance', '0128841920,1450'], expectedPoints: 1450);
    $again = importFile('balances', ['mobile,points_balance', '0128841920,1450', '0193808466,300'], expectedPoints: 1750);

    expect([$again->status, $again->taken, $again->held])->toBe([ImportStatus::Done, 0, 2])
        ->and(ledger($aiman))->toBe([['opening', 1450, 1450, null]])
        ->and(CurrentTenant::run(3, fn () => MemberImportRow::query()->where('member_import_id', $again->id)->orderBy('line')->pluck('reason')->all()))->toBe([
            'This Member already has an opening balance.',
            'No Member has this mobile: import their profile first.',
        ]);
});

test('one import runs at a time', function () {
    signInToTenant($this->tenant, ['admin']);
    $this->post('/members/imports', ['kind' => 'profiles', 'file' => importCsvFile([PROFILE_HEADER, '0128841920,Aiman,,,Yes,,,,,'])]);
    $draft = CurrentTenant::run(3, fn (): MemberImport => MemberImport::query()->sole());
    CurrentTenant::run(3, fn () => MemberImport::query()->create([
        'user_id' => 1, 'kind' => 'profiles', 'file_name' => 'other.csv', 'status' => ImportStatus::Importing,
        'header' => ['mobile'], 'sample' => [], 'rows' => 1,
    ]));

    $this->put("/members/imports/{$draft->id}", ['kind' => 'profiles', 'mapping' => array_flip($draft->header)])->assertSessionHasErrors('mapping');
});

test('drafts go after a day, and held rows lose their cells 30 days after their import ended', function () {
    signInToTenant($this->tenant, ['admin']);
    $import = importFile('profiles', [PROFILE_HEADER, 'x,Bad,,,Yes,,,,,']);
    $this->post('/members/imports', ['kind' => 'profiles', 'file' => importCsvFile([PROFILE_HEADER, '0128841920,Aiman,,,Yes,,,,,'])]);

    $this->travel(31)->days();
    $this->artisan(PruneMemberImports::class)->assertSuccessful();

    CurrentTenant::run(3, function () use ($import): void {
        expect(MemberImport::query()->pluck('id')->all())->toBe([$import->id])
            ->and(MemberImportRow::query()->whereNotNull('cells')->count())->toBe(0);
    });
    signInToTenant($this->tenant, ['admin']);
    $this->get("/members/imports/{$import->id}/held")->assertNotFound();
});

test('a started import keeps no first-row sample, and an ended one keeps no row\'s mobile, held back or not', function () {
    signInToTenant($this->tenant, ['admin']);
    $import = importFile('profiles', [PROFILE_HEADER, '0128841920,Aiman,,,Yes,,,,,', '0128841920,Again,,,Yes,,,,,', 'x,Bad,,,Yes,,,,,']);

    CurrentTenant::run(3, function () use ($import): void {
        $import->refresh();
        expect([$import->status, $import->taken, $import->held])->toBe([ImportStatus::Done, 1, 2])
            ->and($import->sample)->toBe([])
            ->and(MemberImportRow::query()->whereNotNull('phone')->count())->toBe(0)
            // The held rows' cells stay for their file, until it can no longer be downloaded.
            ->and(MemberImportRow::query()->whereNotNull('cells')->count())->toBe(2);
    });
});

test('the daily prune clears a sample and row mobiles an ended import kept from before they were cleared as it ended', function () {
    $admin = signInToTenant($this->tenant, ['admin']);
    $import = CurrentTenant::run(3, fn (): MemberImport => MemberImport::query()->forceCreate([
        'user_id' => $admin->id, 'kind' => 'profiles', 'file_name' => 'legacy.csv', 'status' => ImportStatus::Done, 'finished_at' => now(),
        'header' => ['mobile'], 'sample' => ['0128841920'], 'rows' => 2,
    ]));
    CurrentTenant::run(3, fn () => MemberImportRow::query()->insert([
        ['tenant_id' => 3, 'member_import_id' => $import->id, 'line' => 2, 'cells' => null, 'phone' => '60128841920', 'status' => 'taken', 'reason' => null],
        ['tenant_id' => 3, 'member_import_id' => $import->id, 'line' => 3, 'cells' => '["0193808466"]', 'phone' => '60193808466', 'status' => 'held', 'reason' => 'No Member has this mobile: import their profile first.'],
    ]));

    $this->artisan(PruneMemberImports::class)->assertSuccessful();

    CurrentTenant::run(3, function () use ($import): void {
        expect($import->fresh()->sample)->toBe([])
            ->and(MemberImportRow::query()->whereNotNull('phone')->count())->toBe(0)
            ->and(MemberImportRow::query()->whereNotNull('cells')->pluck('line')->all())->toBe([3]);
    });
});

test('an import whose job was lost is queued again once it has made no step for a while; a live or ended one is left', function () {
    $admin = signInToTenant($this->tenant, ['admin']);
    $make = fn (ImportStatus $status, int $minutesAgo): int => CurrentTenant::run(3, fn (): int => MemberImport::query()->forceCreate([
        'user_id' => $admin->id, 'kind' => 'profiles', 'file_name' => 'legacy.csv', 'status' => $status,
        'header' => ['mobile'], 'sample' => [], 'rows' => 1, 'updated_at' => now()->subMinutes($minutesAgo),
    ])->id);
    $lost = $make(ImportStatus::Importing, ResumeMemberImports::STALE_MINUTES + 1);
    $live = $make(ImportStatus::Importing, ResumeMemberImports::STALE_MINUTES - 1);
    $make(ImportStatus::Done, 60);
    Bus::fake();

    $this->artisan(ResumeMemberImports::class)->assertSuccessful();

    Bus::assertDispatchedTimes(RunMemberImport::class, 1);
    Bus::assertDispatched(RunMemberImport::class, fn (RunMemberImport $job): bool => $job->tenantId === 3 && $job->importId === $lost);
    Bus::assertNotDispatched(RunMemberImport::class, fn (RunMemberImport $job): bool => $job->importId === $live);
});

test('a lost import queued again carries on from its last step: every row once, none twice', function () {
    signInToTenant($this->tenant, ['admin']);
    $this->app->when(MemberImportRun::class)->needs('$readRows')->give(2);
    Bus::fake();
    $import = importFile('profiles', [
        PROFILE_HEADER,
        '0128841920,Aiman,,,Yes,,,,,',
        '0193808466,Mei,,,No,,,,,',
        '0172223333,Kumar,,,Yes,,,,,',
        '0175556666,Siti,,,Yes,,,,,',
        '0189990000,Ahmad,,,Yes,,,,,',
    ]);
    $step = fn () => (new RunMemberImport(3, $import->id))->handle(app(MemberImportRun::class));

    // One step runs, then its job is lost: the next is never run.
    $step();
    $import = CurrentTenant::run(3, fn (): MemberImport => $import->fresh());
    expect($import->status->isRunning())->toBeTrue()
        ->and(CurrentTenant::run(3, fn () => MemberImportRow::query()->where('member_import_id', $import->id)->count()))->toBe(2);

    $this->travel(ResumeMemberImports::STALE_MINUTES + 1)->minutes();
    $this->artisan(ResumeMemberImports::class)->assertSuccessful();
    Bus::assertDispatched(RunMemberImport::class, fn (RunMemberImport $job): bool => $job->importId === $import->id);

    foreach (range(1, 20) as $ignored) {
        if (! CurrentTenant::run(3, fn (): bool => $import->fresh()->status->isRunning())) {
            break;
        }

        $step();
    }

    $import = CurrentTenant::run(3, fn (): MemberImport => $import->fresh());
    expect([$import->status, $import->rows, $import->taken, $import->created_members])->toBe([ImportStatus::Done, 5, 5, 5])
        ->and(CurrentTenant::run(3, fn () => Member::query()->where('join_source', JoinSource::Import)->count()))->toBe(5)
        ->and(CurrentTenant::run(3, fn () => MemberImportRow::query()->orderBy('line')->pluck('line')->all()))->toBe([2, 3, 4, 5, 6]);
});

test('a file is read a part at a time, each part from where the last ended: blank rows and a cell over two lines too', function () {
    signInToTenant($this->tenant, ['admin']);
    $this->app->when(MemberImportRun::class)->needs('$readRows')->give(2);

    $import = importFile('profiles', [
        PROFILE_HEADER,
        '0128841920,Aiman,,,Yes,,,,,',
        '',
        '0193808466,"Mei',
        'Ling",,,No,,,,,',
        '0172223333,Kumar,,,Yes,,,,,',
        '',
        '0175556666,Siti,,,Yes,,,,,',
        '0189990000,Ahmad,,,Yes,,,,,',
    ]);

    expect([$import->status, $import->rows, $import->taken, $import->held, $import->file])->toBe([ImportStatus::Done, 5, 5, 0, null])
        ->and(importedMember('60193808466')?->first_name)->toBe("Mei\r\nLing")
        ->and(CurrentTenant::run(3, fn () => MemberImportRow::query()->orderBy('line')->pluck('line')->all()))->toBe([2, 4, 5, 7, 8]);
});

test('an import out of attempts is failed: what it applied stays, its file and rows go, and staff see no row\'s values', function () {
    $admin = signInToTenant($this->tenant, ['admin']);
    $import = CurrentTenant::run(3, fn (): MemberImport => MemberImport::query()->forceCreate([
        'user_id' => $admin->id, 'kind' => 'profiles', 'file_name' => 'legacy.csv', 'status' => ImportStatus::Importing,
        'file' => "mobile\n0128841920\n", 'header' => ['mobile'], 'sample' => ['0128841920'], 'rows' => 2,
    ]));
    CurrentTenant::run(3, fn () => MemberImportRow::query()->insert([
        ['tenant_id' => 3, 'member_import_id' => $import->id, 'line' => 2, 'cells' => '["0128841920"]', 'status' => 'taken', 'reason' => null],
        ['tenant_id' => 3, 'member_import_id' => $import->id, 'line' => 3, 'cells' => '["0193808466"]', 'status' => 'valid', 'reason' => null],
        ['tenant_id' => 3, 'member_import_id' => $import->id, 'line' => 4, 'cells' => '["x"]', 'status' => 'held', 'reason' => 'The mobile is not a Malaysian mobile number.'],
    ]));

    (new RunMemberImport(3, $import->id))->failed(new RuntimeException('insert into members (phone) values (60193808466)'));

    CurrentTenant::run(3, function () use ($import): void {
        $import->refresh();
        expect([$import->status, $import->file, $import->taken, $import->held])->toBe([ImportStatus::Failed, null, 1, 1])
            ->and($import->failure)->not->toContain('60193808466')
            ->and(MemberImportRow::query()->whereNotNull('cells')->pluck('line')->all())->toBe([4])
            ->and(collect(ChangeLogEntry::query()->sole()->details)->firstWhere('field', 'result')['after'])->toBe('failed');
    });
});

test('the held rows\' file shows a formula as text, and imports again as it was', function () {
    signInToTenant($this->tenant, ['admin']);
    $import = importFile('profiles', [PROFILE_HEADER, '=HYPERLINK("http://x"),Aiman,,,Yes,,,,,', '+6012,Short,,,Yes,,,,,']);

    $csv = $this->get("/members/imports/{$import->id}/held")->assertOk()->streamedContent();
    $lines = array_map(str_getcsv(...), explode("\n", trim(str_replace("\xEF\xBB\xBF", '', $csv))));

    expect(array_column($lines, 0))->toBe(['mobile', '\'=HYPERLINK("http://x")', '\'+6012'])
        ->and(iterator_to_array(ImportFile::fromBytes(implode("\n", array_map(fn (array $line): string => implode(',', array_map(fn ($cell) => '"'.str_replace('"', '""', $cell).'"', $line)), $lines)))->rows(), false))
        ->sequence(
            fn ($row) => $row->toContain('mobile'),
            fn ($row) => $row->toContain('=HYPERLINK("http://x")'),
            fn ($row) => $row->toContain('+6012'),
        );
});

test('a file is read whichever encoding Excel saved it in: UTF-8 with its mark, or UTF-16', function () {
    $text = "mobile,name\r\n0128841920,Zoë Tan\r\n";

    foreach (["\xEF\xBB\xBF".$text, "\xFF\xFE".mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'), "\xFE\xFF".mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')] as $bytes) {
        expect(ImportFile::fromBytes($bytes)->summary())->toBe(['header' => ['mobile', 'name'], 'sample' => ['0128841920', 'Zoë Tan'], 'rows' => 1]);
    }
});

test('another Tenant\'s imports are neither listed nor opened', function () {
    $other = Tenant::factory()->create();
    $theirs = CurrentTenant::run($other->id, fn (): MemberImport => MemberImport::query()->forceCreate([
        'user_id' => 1, 'kind' => 'profiles', 'file_name' => 'theirs.csv', 'status' => ImportStatus::Draft,
        'file' => "mobile\n0128841920\n", 'header' => ['mobile'], 'sample' => ['0128841920'], 'rows' => 1,
    ]));
    signInToTenant($this->tenant, ['admin']);

    $this->get('/members/imports')->assertInertia(fn ($page) => $page->where('imports', []));
    $this->get("/members/imports/{$theirs->id}/edit")->assertNotFound();
    $this->get("/members/imports/{$theirs->id}/held")->assertNotFound();
    $this->delete("/members/imports/{$theirs->id}")->assertNotFound();
    expect(CurrentTenant::run($other->id, fn () => MemberImport::query()->count()))->toBe(1);
});
