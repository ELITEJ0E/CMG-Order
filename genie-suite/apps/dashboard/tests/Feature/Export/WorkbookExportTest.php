<?php

use App\Jobs\BuildWorkbook;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkbookExport;
use Genie\Export\WorkbookExportStatus;
use Genie\Export\WorkbookPayload;
use Genie\Export\WorkbookWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/*
 * The page's Excel export (HITL 2 a, F9, step 13): a sheet per card as the
 * page shows it, data points only.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    resetAnalyticsFixtures();
    $this->travelTo(Carbon::parse('2026-06-01 02:00:00', 'UTC'));
});

/**
 * Each sheet's rows, by sheet name, blank rows kept.
 *
 * @return array<string, list<list<mixed>>>
 */
function readWorkbook(string $path): array
{
    $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));
    $reader->open($path);
    $sheets = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = [];

        // The reader pads a row to the sheet's width; the padding goes.
        foreach ($sheet->getRowIterator() as $row) {
            $cells = $row->toArray();

            while ($cells !== [] && end($cells) === '') {
                array_pop($cells);
            }

            $rows[] = $cells;
        }

        $sheets[$sheet->getName()] = $rows;
    }

    $reader->close();

    return $sheets;
}

/** The xlsx part at `$name`, as written. */
function workbookPart(string $path, string $name): string
{
    $zip = new ZipArchive;
    $zip->open($path);
    $part = (string) $zip->getFromName($name);
    $zip->close();

    return $part;
}

/**
 * A card as the page sends it: its figure, as Net Sales's head exports it.
 *
 * @return array<string, mixed>
 */
function sentCard(string $title, float|int $figure = 700): array
{
    return [
        'title' => $title,
        'sections' => [[
            'columns' => ['', ''],
            'rows' => [[
                ['value' => $title, 'bold' => true],
                ['value' => $figure, 'format' => '"RM "#,##0'],
            ]],
        ]],
    ];
}

test('the payload reads the page\'s cards as it printed them', function () {
    $payload = WorkbookPayload::fromArray([
        'title' => 'My Dashboard',
        'about' => [['label' => 'Period', 'value' => 'May 2026']],
        'cards' => [sentCard('Net Sales'), sentCard('Other')],
    ]);

    expect($payload->title)->toBe('My Dashboard')
        ->and($payload->about)->toBe([['label' => 'Period', 'value' => 'May 2026']])
        ->and(array_column($payload->cards, 'title'))->toBe(['Net Sales', 'Other'])
        ->and($payload->cards[0]['sections'][0]['rows'][0])->toBe([
            ['value' => 'Net Sales', 'format' => null, 'bold' => true],
            ['value' => 700, 'format' => '"RM "#,##0', 'bold' => false],
        ]);
});

test('the payload refuses what the page does not send', function (array $input) {
    expect(fn () => WorkbookPayload::fromArray($input))->toThrow(ValidationException::class);
})->with([
    'no cards' => [['title' => 'My Dashboard']],
    'cards keyed by name' => [['title' => 'x', 'cards' => ['a' => sentCard('A')]]],
    'a title too long' => [['title' => str_repeat('x', 201), 'cards' => []]],
    'a format on text' => [['title' => 'x', 'cards' => [[
        'title' => 'A', 'sections' => [['columns' => [''], 'rows' => [[['value' => 'text', 'format' => '0']]]]],
    ]]]],
    'a format with a line break' => [['title' => 'x', 'cards' => [[
        'title' => 'A', 'sections' => [['columns' => [''], 'rows' => [[['value' => 1, 'format' => "0\n"]]]]],
    ]]]],
    'a number that is not finite' => [['title' => 'x', 'cards' => [[
        'title' => 'A', 'sections' => [['columns' => [''], 'rows' => [[['value' => INF]]]]],
    ]]]],
    'a cell that is a list' => [['title' => 'x', 'cards' => [[
        'title' => 'A', 'sections' => [['columns' => [''], 'rows' => [[[1, 2]]]]],
    ]]]],
]);

test('the payload refuses more cells than an export takes', function () {
    $row = array_fill(0, 80, ['value' => 1]);
    $rows = array_fill(0, intdiv(WorkbookPayload::MAX_CELLS, 80) + 1, $row);

    expect(fn () => WorkbookPayload::fromArray(['title' => 'x', 'cards' => [[
        'title' => 'A', 'sections' => [['columns' => [''], 'rows' => $rows]],
    ]]]))->toThrow(ValidationException::class);
});

test('sheet names keep to Excel\'s rules', function () {
    expect(WorkbookWriter::sheetNames(['Net Sales / Orders', 'net sales: orders', "'Quoted'", str_repeat('y', 31), str_repeat('y', 31)]))
        ->toBe(['Net Sales Orders', 'net sales orders (2)', 'Quoted', str_repeat('y', 31), str_repeat('y', 27).' (2)']);
});

test('the workbook has a sheet per card as the page shows it, then says what was exported', function () {
    $path = tempnam(sys_get_temp_dir(), 'xlsx-test-');
    $payload = WorkbookPayload::fromArray([
        'title' => 'My Dashboard',
        'about' => [['label' => 'Period', 'value' => 'May 2026']],
        'cards' => [
            sentCard('Net Sales'),
            // Text that reads like a formula stays text.
            ['title' => 'Outlets', 'sections' => [[
                'title' => 'Top 1',
                'columns' => ['Outlet'],
                'rows' => [[['value' => '=HYPERLINK("http://x","y")']]],
            ]]],
        ],
    ]);

    app(WorkbookWriter::class)->write($path, $payload, 'About');
    $sheets = readWorkbook($path);

    expect(array_keys($sheets))->toBe(['Net Sales', 'Outlets', 'About'])
        ->and($sheets['About'])->toBe([['My Dashboard'], [], ['Period', 'May 2026']])
        ->and($sheets['Net Sales'])->toBe([['Net Sales'], [], [], ['Net Sales', 700]])
        ->and($sheets['Outlets'])->toBe([['Outlets'], [], ['Top 1'], ['Outlet'], ['=HYPERLINK("http://x","y")']])
        ->and(workbookPart($path, 'xl/worksheets/sheet2.xml'))->not->toContain('<f>')
        ->and(workbookPart($path, 'xl/styles.xml'))->toContain('&quot;RM &quot;#,##0');

    unlink($path);
});

/**
 * Export as Excel as the page runs it, the queue writing at once: start it,
 * see it ready, download it. The downloaded file's path.
 */
function exportWorkbook(User $user, array $cards): string
{
    config(['queue.connections.exports' => ['driver' => 'sync']]);

    $started = test()->actingAs($user)
        ->postJson(route('export.workbook', may2026PeriodQueryParams()), ['title' => 'My Dashboard', 'about' => [], 'cards' => $cards])
        ->assertAccepted()
        ->json('export');

    test()->getJson(route('export.workbook.show', $started['id']))
        ->assertOk()
        ->assertJsonPath('export.status', 'ready');

    $download = test()->get(route('export.workbook.download', $started['id']));
    $download->assertOk()->assertDownload('my-dashboard.xlsx');
    $path = tempnam(sys_get_temp_dir(), 'xlsx-test-');
    file_put_contents($path, $download->streamedContent());

    return $path;
}

test('Export as Excel writes a graph\'s data points as the page sent them, nothing behind them', function () {
    Storage::fake('local');
    $user = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $trend = [
        'title' => 'Net Sales',
        'sections' => [[
            'columns' => ['Date', 'This Period'],
            'rows' => [
                [['value' => '1 May'], ['value' => 240, 'format' => '"RM "#,##0']],
                [['value' => '2 May'], ['value' => 100, 'format' => '"RM "#,##0']],
            ],
        ]],
    ];

    $path = exportWorkbook($user, [$trend]);

    expect(readWorkbook($path)['Net Sales'])->toBe([['Net Sales'], [], ['Date', 'This Period'], ['1 May', 240], ['2 May', 100]]);

    unlink($path);
});

test('an export is queued on its own connection, with what the page showed', function () {
    Queue::fake();
    $tenant = Tenant::factory()->create();

    $this->actingAs(User::factory()->create(['tenant_id' => $tenant->id]))
        ->postJson(route('export.workbook', may2026PeriodQueryParams()), ['title' => 'My Dashboard', 'cards' => [sentCard('Net Sales')]])
        ->assertAccepted()
        ->assertJsonPath('export.status', 'queued');

    $export = WorkbookExport::query()->sole();

    expect($export->tenant_id)->toBe($tenant->id);
    Queue::assertPushed(BuildWorkbook::class, fn (BuildWorkbook $job) => $job->exportId === $export->id
        && $job->connection === 'exports'
        && $job->payload->cards[0]['title'] === 'Net Sales'
        && $job->timeout < config('queue.connections.exports.retry_after'));
});

test('an export is its user\'s alone, and downloads only once it is ready', function () {
    Storage::fake('local');
    $tenant = Tenant::factory()->create();
    $owner = User::factory()->create(['tenant_id' => $tenant->id]);
    $export = WorkbookExport::query()->create([
        'user_id' => $owner->id,
        'tenant_id' => $tenant->id,
        'status' => WorkbookExportStatus::Writing,
        'filename' => 'my-dashboard.xlsx',
    ]);

    $this->actingAs($owner)->get(route('export.workbook.download', $export->id))->assertNotFound();
    $this->actingAs(User::factory()->create(['tenant_id' => $tenant->id]))
        ->getJson(route('export.workbook.show', $export->id))
        ->assertNotFound();
});

test('an export that fails says so, and leaves no file', function () {
    Storage::fake('local');
    $user = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $export = WorkbookExport::query()->create([
        'user_id' => $user->id,
        'status' => WorkbookExportStatus::Writing,
        'filename' => 'my-dashboard.xlsx',
    ]);
    Storage::disk('local')->put($export->filePath(), 'half');

    (new BuildWorkbook($export->id, WorkbookPayload::fromArray(['title' => 'x', 'cards' => []]), 'en'))
        ->failed(new RuntimeException('timed out'));

    Storage::disk('local')->assertMissing($export->filePath());
    $this->actingAs($user)->getJson(route('export.workbook.show', $export->id))
        ->assertJsonPath('export.status', 'failed')
        ->assertJsonPath('export.error', 'The workbook could not be written. Try again, or narrow the period.');
});

test('exports are pruned with their files once kept their hours', function () {
    Storage::fake('local');
    $user = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $old = WorkbookExport::query()->create(['user_id' => $user->id, 'status' => WorkbookExportStatus::Ready, 'filename' => 'a.xlsx']);
    $old->forceFill(['created_at' => now()->subHours(25)])->save();
    $fresh = WorkbookExport::query()->create(['user_id' => $user->id, 'status' => WorkbookExportStatus::Ready, 'filename' => 'b.xlsx']);
    Storage::disk('local')->put($old->filePath(), 'x');
    Storage::disk('local')->put($fresh->filePath(), 'x');

    $this->artisan('model:prune', ['--model' => [WorkbookExport::class]])->assertSuccessful();

    expect(WorkbookExport::query()->pluck('id')->all())->toBe([$fresh->id]);
    Storage::disk('local')->assertMissing($old->filePath());
    Storage::disk('local')->assertExists($fresh->filePath());
});

test('a malformed export is refused', function () {
    $this->actingAs(User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]))
        ->postJson(route('export.workbook'), ['title' => 'x'])
        ->assertUnprocessable();
});

test('a local sign-in may export: it has no role model', function () {
    config(['dashboard.local_cdp' => false]);
    $user = User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]);

    $this->actingAs($user)->get('/loyalty')
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Loyalty/UnlockView')->where('auth.can.export', true));
});
