<?php

use App\Domain\Staff\Role;
use App\Models\OrderFlag;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Genie\Auth\Testing\FakeOrganizations;
use Tests\Support\FakeCdp;
use Tests\Support\ReleaseRuns;

/*
 * Every saved release of the terminal app (resources/contracts/terminal/releases, D6) replayed against the backend:
 * each run on a fresh outlet, its commands resolved to the world's ids and sent with the release's Genie-App-Version.
 * A backend change that would refuse an installed build fails here.
 */

/**
 * A world as a run starts from: no business day open, the Hungry House catalogue and floor, a cashier, a manager,
 * members and tax invoices offered.
 *
 * @return array{token: string, ids: array<string, string>}
 */
function releaseWorld(string $version, array $placeholders): array
{
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos', 'cdp']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    fakeCdp();
    test()->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuala_Lumpur'));

    $outlet = outlet();
    $counter = counter($outlet);
    [$device, $token] = pairedDevice($counter, ['app_version' => $version]);
    $cashier = staffMember($outlet);
    $manager = staffMember($outlet, ['code' => 'HH-0001', 'name' => 'Farid Hassan', 'short_name' => 'Farid H.', 'role' => Role::OutletManager]);
    supplier($outlet);
    importCatalog(hungryHouse());

    $ids = ReleaseRuns::ids(3, $placeholders, [
        '{{staff}}' => $cashier->id,
        '{{manager}}' => $manager->id,
        '{{member}}' => FakeCdp::MEMBER_ID,
        '{{outlet}}' => $outlet->id,
        '{{counter}}' => $counter->id,
        '{{device}}' => $device->id,
        '{{today}}' => businessToday(),
    ]);

    return ['token' => $token, 'ids' => $ids];
}

/** @return list<array<string, mixed>> */
function releaseCommands(array $run, array $ids): array
{
    $now = now()->setTimezone('Asia/Kuala_Lumpur')->format('Y-m-d\TH:i:s.vP');

    return ReleaseRuns::resolve($run['commands'], [...$ids, '{{now}}' => $now]);
}

test('a saved release is found', function () {
    expect(ReleaseRuns::versions())->not->toBeEmpty();
});

test('every saved release names its own folder', function (string $version) {
    expect(ReleaseRuns::manifest($version)['version'])->toBe($version);
})->with(fn () => array_map(fn ($version) => [$version], ReleaseRuns::versions()));

test('release :dataset is accepted whole and answered as duplicate when sent again', function (string $version, string $file) {
    $manifest = ReleaseRuns::manifest($version);
    $runs = ReleaseRuns::runs($version);
    $run = collect($runs)->firstWhere('file', $file);
    $world = releaseWorld($version, ReleaseRuns::placeholders($runs));
    $commands = releaseCommands($run, $world['ids']);
    $headers = ['Genie-App-Version' => $manifest['version']];

    $response = terminal('POST', 'sync/commands', $world['token'], ['commands' => $commands], $headers)->assertOk();
    $refused = array_values(array_filter($response->json('results'), fn ($result) => $result['status'] !== 'accepted'));

    expect($refused)->toBe([])
        ->and(count($response->json('results')))->toBe(count($commands));

    $flags = CurrentTenant::run(3, fn () => OrderFlag::query()->pluck('code')->map(fn ($code) => $code instanceof BackedEnum ? $code->value : (string) $code)->unique()->sort()->values()->all());
    expect($flags)->toBe(collect($run['flags'])->unique()->sort()->values()->all());

    $again = terminal('POST', 'sync/commands', $world['token'], ['commands' => $commands], $headers)->assertOk();
    expect(array_unique(statuses($again)))->toBe(['duplicate']);

    readChanges($world['token'])->assertOk();
})->with(function () {
    foreach (ReleaseRuns::versions() as $version) {
        foreach (ReleaseRuns::manifest($version)['runs'] as $file) {
            yield "$version $file" => [$version, $file];
        }
    }
});

test('release :dataset is accepted whole above the minimum version', function (string $version, string $file) {
    config(['pos.min_terminal_version' => '999.0.0']);
    $runs = ReleaseRuns::runs($version);
    $run = collect($runs)->firstWhere('file', $file);
    $world = releaseWorld($version, ReleaseRuns::placeholders($runs));
    $commands = releaseCommands($run, $world['ids']);

    $response = terminal('POST', 'sync/commands', $world['token'], ['commands' => $commands], ['Genie-App-Version' => ReleaseRuns::manifest($version)['version']])->assertOk();

    expect(array_unique(statuses($response)))->toBe(['accepted']);
    assertProblem(terminal('GET', 'sync/changes', $world['token'], headers: ['Genie-App-Version' => '0.0.1']), 426, 'app_update_required');
})->with(function () {
    foreach (ReleaseRuns::versions() as $version) {
        foreach (ReleaseRuns::manifest($version)['runs'] as $file) {
            yield "$version $file" => [$version, $file];
        }
    }
});
