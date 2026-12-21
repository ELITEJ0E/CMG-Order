<?php

use App\Analytics\Period;
use App\Export\BuildWorkbook;
use App\Export\WorkbookExport;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Genie\Export\WorkbookPayload;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/*
| The top bar's Export as Excel (CDP prototype v1.1 `wireExport`; the Dashboard's, through `genie/export`): the cards as
| the page shows them, a sheet each, then About; written on the `exports` queue as the person's Tenant, for that person
| alone. Anyone signed in to the CDP may export, but a page that lists Members' personal details needs Export Members
| (HITL 110): the request names the page, whose route the server resolves.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
});

/**
 * What a page sends: one card, its figure and its rows.
 *
 * @return array<string, mixed>
 */
function workbookPayload(string $title = 'Active Members', string $page = '/lifecycle/active-members'): array
{
    return [
        'page' => $page,
        'title' => $title,
        'about' => [['label' => 'Period', 'value' => 'Last 28 days'], ['label' => 'Exported', 'value' => '7 Dec 2026, 10:00']],
        'cards' => [[
            'title' => 'Active Members Trend',
            'sections' => [[
                'columns' => ['Point', 'Active Members'],
                'rows' => [
                    [['value' => '6 Dec 2026'], ['value' => 1204, 'format' => '#,##0']],
                    [['value' => '7 Dec 2026'], ['value' => 1211, 'format' => '#,##0']],
                ],
            ]],
        ]],
    ];
}

/**
 * Each sheet's rows, by sheet name.
 *
 * @return array<string, list<list<mixed>>>
 */
function exportedSheets(string $path): array
{
    $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));
    $reader->open($path);
    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $sheets[$sheet->getName()][] = array_values(array_filter($row->toArray(), fn ($cell) => $cell !== ''));
        }
    }

    $reader->close();

    return $sheets;
}

test('an export is queued on its own connection, as the person\'s Tenant', function () {
    Queue::fake();
    $user = signInToTenant($this->tenant, ['analyst']);

    $response = $this->postJson('/export/workbook?period=28', workbookPayload())->assertStatus(202);

    $export = CurrentTenant::run(3, fn () => WorkbookExport::query()->sole());
    expect($response->json('export'))->toBe(['id' => $export->id, 'status' => 'queued', 'error' => null])
        ->and($export->user_id)->toBe($user->id)
        ->and($export->tenant_id)->toBe(3)
        ->and($export->filename)->toBe('active-members.xlsx');
    Queue::assertPushed(BuildWorkbook::class, fn (BuildWorkbook $job): bool => $job->tenantId === 3
        && $job->exportId === $export->id
        && $job->connection === 'exports'
        && $job->payload->cards[0]['title'] === 'Active Members Trend');
});

test('the workbook has a sheet per card as the page showed it, then says what was exported, and downloads', function () {
    signInToTenant($this->tenant, ['marketer']);

    // The exports queue runs at once in tests (phpunit.xml).
    $id = $this->postJson('/export/workbook', workbookPayload())->assertStatus(202)->json('export.id');

    $this->getJson("/export/workbook/{$id}")->assertOk()->assertExactJson(['export' => ['id' => $id, 'status' => 'ready', 'error' => null]]);
    $download = $this->get("/export/workbook/{$id}/file")->assertOk()->assertDownload('active-members.xlsx');
    expect($download->headers->get('Content-Type'))->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->and(exportedSheets(Storage::disk('local')->path("exports/{$id}.xlsx")))->toBe([
            'Active Members Trend' => [
                ['Active Members Trend'],
                [],
                ['Point', 'Active Members'],
                ['6 Dec 2026', 1204],
                ['7 Dec 2026', 1211],
            ],
            'About' => [
                ['Active Members'],
                [],
                ['Period', 'Last 28 days'],
                ['Exported', '7 Dec 2026, 10:00'],
            ],
        ]);
});

test('an export is its person\'s alone, in their Tenant, and downloads only once it is ready', function () {
    Queue::fake();
    signInToTenant($this->tenant, ['analyst']);
    $id = $this->postJson('/export/workbook', workbookPayload())->json('export.id');

    $this->get("/export/workbook/{$id}/file")->assertNotFound();

    signInToTenant($this->tenant, ['analyst']);
    $this->getJson("/export/workbook/{$id}")->assertNotFound();
    $this->get("/export/workbook/{$id}/file")->assertNotFound();

    signInToTenant(Tenant::factory()->create(['id' => 4]), ['admin']);
    $this->getJson("/export/workbook/{$id}")->assertNotFound();
});

test('an export that fails says so, and leaves no file', function () {
    Queue::fake();
    signInToTenant($this->tenant, ['analyst']);
    $id = $this->postJson('/export/workbook', workbookPayload())->json('export.id');
    Storage::disk('local')->put("exports/{$id}.xlsx", 'half written');

    (new BuildWorkbook(3, $id, WorkbookPayload::fromArray(workbookPayload()), 'en'))->failed(new RuntimeException('Out of memory'));

    $this->getJson("/export/workbook/{$id}")->assertOk()->assertJson(['export' => [
        'status' => 'failed',
        'error' => 'The workbook could not be written. Try again, or narrow the period.',
    ]]);
    Storage::disk('local')->assertMissing("exports/{$id}.xlsx");
});

test('exports are pruned with their files once they have kept their hours, every Tenant\'s', function () {
    Queue::fake();
    signInToTenant($this->tenant, ['analyst']);
    $old = $this->postJson('/export/workbook', workbookPayload())->json('export.id');
    $new = $this->postJson('/export/workbook', workbookPayload())->json('export.id');
    Storage::disk('local')->put("exports/{$old}.xlsx", 'old');
    CurrentTenant::run(3, fn () => WorkbookExport::query()->whereKey($old)->update(['created_at' => now()->subHours(25)]));

    $this->artisan('model:prune', ['--model' => [WorkbookExport::class]])->assertSuccessful();

    expect(CurrentTenant::run(3, fn () => WorkbookExport::query()->pluck('id')->all()))->toBe([$new]);
    Storage::disk('local')->assertMissing("exports/{$old}.xlsx");
});

test('a malformed export is refused', function () {
    signInToTenant($this->tenant, ['analyst']);

    $this->postJson('/export/workbook', ['page' => '/lifecycle', 'title' => 'Active Members', 'cards' => 'everything'])->assertUnprocessable()->assertJsonValidationErrors('cards');
    $this->postJson('/export/workbook', [...workbookPayload(), 'cards' => [['title' => 'Trend', 'sections' => [['columns' => [], 'rows' => [[['value' => '=1', 'format' => '0']]]]]]]])
        ->assertUnprocessable();
});

test('a page that lists Members\' personal details is exported only with Export Members', function (string $page) {
    Queue::fake();

    signInToTenant($this->tenant, ['support']);
    $this->postJson('/export/workbook', workbookPayload('Members', $page))->assertForbidden();

    signInToTenant($this->tenant, ['admin']);
    $this->postJson('/export/workbook', workbookPayload('Members', $page))->assertStatus(202);

    // Without their personal details the page shows counts and Member IDs, so it exports as any other.
    signInToTenant($this->tenant, ['marketer']);
    $this->postJson('/export/workbook', workbookPayload('Members', $page))->assertStatus(202);

    Queue::assertPushed(BuildWorkbook::class, 2);
})->with([
    'All Members' => '/members?filter[tier]=GOLD',
    'a Member' => '/members/0193f3a4-9d0e-7a6b-8c1d-2e3f4a5b6c7d',
    'a Segment' => '/segments/12',
    'All Referrals' => '/referrals/all',
    'Referral Performance' => '/referrals/',
]);

test('the top bar offers Export on a page as the server would export it', function (string $role, string $page, bool $offered) {
    signInToTenant($this->tenant, [$role]);

    $this->get($page)->assertOk()->assertInertia(fn ($inertia) => $inertia->where('mayExport', $offered));
})->with([
    'All Members, without Export Members' => ['support', '/members', false],
    'All Members, with it' => ['admin', '/members', true],
    'All Members, without their personal details' => ['analyst', '/members', true],
    'another page' => ['support', '/settings/products', true],
]);

test("the Default View's note names the days a page opens at", function () {
    signInToTenant($this->tenant, ['analyst']);

    $this->get('/lifecycle')->assertOk()->assertInertia(fn ($inertia) => $inertia->where('defaultPeriodDays', Period::DEFAULT_DAYS));
});

test('every other page is exported by anyone who may open the CDP', function (string $page) {
    Queue::fake();
    signInToTenant($this->tenant, ['support']);

    $this->postJson('/export/workbook', workbookPayload('Page', $page))->assertStatus(202);
})->with(['/lifecycle', '/transactions', '/segments', '/referrals/performance/signed-up', '/change-log', '/']);

test('the page exported is a page of the CDP', function (mixed $page) {
    signInToTenant($this->tenant, ['admin']);

    $this->postJson('/export/workbook', [...workbookPayload(), 'page' => $page])->assertUnprocessable()->assertJsonValidationErrors('page');
})->with([
    'none' => null,
    'not a path' => 'members',
    'another host' => '//example.com/members',
    'no page there' => '/members/everyone',
    'not text' => [['/members']],
]);

test('only someone signed in to the CDP exports', function () {
    $this->postJson('/export/workbook', workbookPayload())->assertUnauthorized();
});
