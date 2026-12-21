<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => resetAnalyticsFixtures());

test('without the CDP, its pages lead to Loyalty\'s unlock page', function (string $routeName, array $parameters) {
    config(['dashboard.local_cdp' => false]);
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route($routeName, $parameters))
        ->assertRedirect(route('loyalty'));
})->with([
    'members' => ['members', []],
    'a member measure' => ['members.measure', ['measure' => 'active-members']],
    'rewards' => ['rewards', []],
    'a reward measure' => ['rewards.measure', ['measure' => 'reward-cost']],
]);

test('Loyalty without the CDP is its unlock page, Get Loyalty going to the plan\'s page', function (?string $planUrl) {
    config(['dashboard.local_cdp' => false, 'dashboard.loyalty_plan_url' => $planUrl]);
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route('loyalty'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Loyalty/UnlockView')
            ->where('planUrl', $planUrl)
            ->where('features.cdp', false));
})->with([
    'no plan page yet' => [null],
    'a plan page' => ['https://portal.example.test/plans/loyalty'],
]);

test('Loyalty with the CDP is Loyalty ▸ Rewards', function () {
    config(['dashboard.local_cdp' => true]);
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route('loyalty', ['period' => 'last-7-days']))
        ->assertRedirect(route('rewards', ['period' => 'last-7-days']));
});

test('the CDP pages require authentication', function (string $routeName) {
    $this->get(route($routeName))
        ->assertRedirect(route('login'));
})->with(['members', 'rewards', 'loyalty']);
