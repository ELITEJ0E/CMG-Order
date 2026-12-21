<?php

use App\Customer\Members\Member;
use App\Models\Tenant;
use App\Models\User;
use Genie\Auth\Testing\FakeKeycloak;

test('guests are sent to sign in', function () {
    $this->get('/')->assertRedirect('/auth/sso/redirect');
    $this->get('/members')->assertRedirect('/auth/sso/redirect');
});

test('a signed-in user sees the Members page for their Tenant', function () {
    signInThroughKeycloak(FakeKeycloak::claims(tenantId: 77, tenantName: 'Nasi Co'));

    $this->get('/members')->assertInertia(fn ($page) => $page
        ->component('Members/Index')
        ->where('auth.tenantName', 'Nasi Co')
        ->where('auth.user.email', 'owner@genie.test')
        ->where('auth.accountUrl', FakeKeycloak::ISSUER.'/account')
        ->where('tabs.members', 0));
});

test('the Members page needs the cdp.view permission', function () {
    $user = User::factory()->for(Tenant::factory())->create();

    signInWithRoles($user, ['not-a-cdp-role']);
    $this->get('/members')->assertForbidden();
});

test('every CDP role can see the Members page', function (string $role) {
    signInWithRoles(User::factory()->create(), [$role]);

    $this->get('/members')->assertOk();
})->with(['admin', 'marketer', 'support', 'analyst']);

test('staff without personal data access cannot open a profile or export', function (string $role) {
    $tenant = Tenant::factory()->create();
    $member = Member::factory()->for($tenant)->create();
    signInToTenant($tenant, [$role]);

    $this->get("/members/{$member->id}")->assertForbidden();
    $this->post("/members/{$member->id}/export")->assertForbidden();
})->with(['marketer', 'analyst']);

test('there is no Add Member in the CDP yet: Members join at POS, or come in by Import Members (ImportMembersTest)', function () {
    signInToTenant(Tenant::factory()->create(), ['admin']);

    $this->get('/members/create')->assertNotFound();
    $this->post('/members', ['phone' => '0123456789', 'first_name' => 'Aishah'])->assertMethodNotAllowed();
});

test('support can view a profile with its consent', function () {
    $tenant = Tenant::factory()->create();
    $member = Member::factory()->for($tenant)->withConsent(['sms' => true, 'email' => false])->create(['phone' => '60123456789']);
    signInToTenant($tenant, ['support']);

    $this->get("/members/{$member->id}")->assertInertia(fn ($page) => $page
        ->component('Members/Show')
        ->where('member.phone', '+60123456789')
        ->where('member.joinSource', 'pos')
        ->where('member.joinedOutletId', 'outlet-1')
        ->where('consent.0.channel', 'sms')
        ->where('consent.0.granted', true)
        ->where('consent.1.granted', false)
        ->where('consent.2.granted', null)
        ->where('orders.total', 0)
        ->where('can', ['edit' => true, 'export' => false, 'delete' => false, 'adjustPoints' => true]));
});
