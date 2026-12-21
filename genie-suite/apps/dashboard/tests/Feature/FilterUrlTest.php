<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create(['tenant_id' => Tenant::factory()->create()->id]));
});

test('the page URL stays as the browser sent it, commas and order kept', function () {
    $this->get(sharedPropsPage().'?period=2026-07&outlets=140001,140008')
        ->assertInertia(fn (Assert $page) => $page
            ->url(sharedPropsPage().'?period=2026-07&outlets=140001,140008'));
});

test('every page gets its filters as a shared prop, read from the short form', function () {
    $this->get(sharedPropsPage().'?period=2026-07&compare=year&outlets=140001,140008')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.period', 'monthly')
            ->where('filters.startDate', '2026-07-01')
            ->where('filters.endDate', '2026-07-31')
            ->where('filters.compareStartDate', '2025-07-01')
            ->where('filters.compareEndDate', '2025-07-31')
            ->where('filters.outlets', ['140001', '140008'])
            ->where('filters.channels', ['all-channels']));
});

test('an older long-form link still reads the same filters', function () {
    $this->get(sharedPropsPage().'?outlets[]=140001&period=monthly&startDate=2026-07-01&endDate=2026-07-31')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.startDate', '2026-07-01')
            ->where('filters.compareStartDate', '2026-05-27')
            ->where('filters.outlets', ['140001']));
});
