<?php

use App\Broadcasting\BroadcastStatus;
use App\Campaigns\Campaign;
use App\Customer\Changes\ChangeArea;
use App\Customer\Changes\ChangeLog;
use App\Messaging\MessageChannel;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\WarehouseMarts;

/*
| The midfi pages retired by K10 (prototype v1.1 has none of them): an old link opens the v1.1 page nearest it, a form
| posted to one is refused, and the sidebar's Campaigns group is the prototype's. Results Settings is retired with
| the Broadcast page, its setting kept (HITL 103); SMS templates with their pages, their rows kept for the Change Log.
*/

beforeEach(function () {
    WarehouseMarts::fresh();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-10-27T02:00:00Z');
    $this->user = signInToTenant($this->tenant, ['marketer']);
    $this->campaign = CurrentTenant::run(3, fn () => Campaign::query()->create(['name' => 'Win back', 'created_by' => $this->user->id]));
    $segment = lapsingSegment();
    $this->send = CurrentTenant::run(3, fn () => $this->campaign->broadcasts()->create([
        'segment_id' => $segment->id, 'segment_version_id' => $segment->latestVersion->id, 'channels' => [MessageChannel::Sms],
        'body' => 'Hi', 'text' => 'RM0 Hungry House: Hi', 'encoding' => 'ascii', 'send_at' => now()->addDay(),
        'status' => BroadcastStatus::Scheduled, 'scheduled_by' => $this->user->id,
    ]));
});

test('an old link to a midfi page opens the v1.1 page nearest it', function () {
    $automation = automation('welcome');
    [$c, $b] = [$this->campaign->id, $this->send->id];

    foreach ([
        '/broadcasts' => '/campaigns',
        // A send has no page of its own: its Campaign's page lists it.
        "/broadcasts/{$b}" => "/campaigns/{$c}",
        "/campaigns/{$c}/broadcasts/{$b}" => "/campaigns/{$c}",
        "/campaigns/{$c}/broadcasts/{$b}/edit" => "/campaigns/{$c}",
        "/campaigns/{$c}/broadcasts/create" => "/campaigns/{$c}",
        "/campaigns/{$c}/edit" => "/campaigns/{$c}",
        '/automations/create' => '/automations/build',
        "/automations/{$automation->id}/edit" => "/automations/{$automation->id}/build",
        '/sms-templates' => '/messaging/templates',
        '/sms-templates/create' => '/messaging/templates',
        '/sms-templates/5' => '/messaging/templates',
        '/results-settings' => '/campaigns/performance',
    ] as $old => $new) {
        $this->get($old)->assertRedirect($new);
    }
});

test('a form posted to a retired page is refused, not redirected, and nothing is saved', function () {
    [$c, $b] = [$this->campaign->id, $this->send->id];

    foreach ([
        ['post', '/campaigns', 405],
        ['put', "/campaigns/{$c}", 405],
        ['getJson', '/campaigns/audience', 404],
        ['post', '/campaigns/test', 404],
        ['post', "/campaigns/{$c}/broadcasts", 404],
        ['put', "/campaigns/{$c}/broadcasts/{$b}", 405],
        ['post', "/campaigns/{$c}/broadcasts/{$b}/cancel", 404],
        ['post', '/sms-templates', 405],
        ['post', '/sms-templates/test', 404],
        ['put', '/sms-templates/5', 405],
        ['post', '/sms-templates/5/archive', 404],
        ['put', '/results-settings', 405],
    ] as [$method, $path, $status]) {
        $this->{$method}($path)->assertStatus($status);
    }

    expect(CurrentTenant::run(3, fn () => [Campaign::query()->count(), $this->send->fresh()->status]))->toBe([1, BroadcastStatus::Scheduled]);
});

test('Results Settings is retired, its Food Cost % kept for the warehouse\'s gross profit (HITL 103)', function () {
    DB::table('cost_settings')->insert(['tenant_id' => 3, 'food_cost_percent' => 32.5, 'updated_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);

    $this->get('/results-settings')->assertRedirect('/campaigns/performance');
    $this->put('/results-settings', ['food_cost_percent' => 40])->assertStatus(405);

    expect(Schema::hasTable('cost_settings'))->toBeTrue()
        ->and(DB::table('cost_settings')->where('tenant_id', 3)->value('food_cost_percent'))->toBe('32.50');
});

test('the sidebar\'s Campaigns group has no SMS templates item to light', function () {
    $this->get('/campaigns')->assertInertia(fn ($page) => $page
        ->where('nav.campaigns', true)
        ->missing('nav.smsTemplates'));
});

test('the Change Log still reads an SMS template\'s and Results Settings\' old rows, by name, with no page to open', function () {
    $template = CurrentTenant::run(3, fn () => DB::table('sms_templates')->insertGetId(['tenant_id' => 3, 'name' => 'Weekend deal', 'body' => '{brand}: 20% off', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]));
    CurrentTenant::run(3, function () use ($template) {
        $log = app(ChangeLog::class);
        $log->record($this->user->id, ChangeArea::Messaging, 'sms_template.update', ['sms_template', $template, 'Weekend deal'], ['name' => ['Weekend', 'Weekend deal']]);
        $log->record($this->user->id, ChangeArea::Campaigns, 'results_settings.update', ['results_settings', null, null], ['food_cost_percent' => [null, '32.50']]);
        $log->record($this->user->id, ChangeArea::Campaigns, 'broadcast.update', ['campaign', $this->campaign->id, 'Win back'], ['sms_template_id' => [null, $template]]);
    });
    signInToTenant($this->tenant, ['admin']);

    $this->get('/change-log')->assertInertia(fn ($page) => $page
        ->where('list.rows.0.action', 'broadcast.update')
        ->where('list.rows.0.href', "/campaigns/{$this->campaign->id}")
        ->where('names.smsTemplates', [(string) $template => 'Weekend deal'])
        ->where('list.rows.1.action', 'results_settings.update')
        ->where('list.rows.1.href', null)
        ->where('list.rows.2.subject.name', 'Weekend deal')
        ->where('list.rows.2.href', null));
});
