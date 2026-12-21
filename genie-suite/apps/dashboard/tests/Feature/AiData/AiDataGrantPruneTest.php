<?php

use App\Models\AiDataGrant;
use App\Models\Tenant;
use App\Services\AiData\AiDataGrants;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('grants expired over a day ago are pruned; live ones and ones just expired are kept', function () {
    $tenant = Tenant::factory()->create();
    $grants = app(AiDataGrants::class);
    $grants->issueByHand($tenant->id, ['dashboard'], now()->subDay()->subMinute());
    $grants->issueByHand($tenant->id, ['dashboard'], now()->subHour());
    $live = $grants->issueByHand($tenant->id, ['dashboard'], now()->addHour());

    $this->artisan('model:prune', ['--model' => [AiDataGrant::class]])->assertSuccessful();

    expect(AiDataGrant::query()->orderBy('expires_at')->pluck('expires_at')->map->timestamp->all())
        ->toBe([now()->subHour()->timestamp, now()->addHour()->timestamp])
        ->and($grants->find($live))->not->toBeNull();
});
