<?php

use App\Models\WorkbookExport;
use Genie\Auth\Http\SsoController;
use Genie\Auth\Identity;
use Genie\Auth\Testing\FakeKeycloak;
use Genie\Export\WorkbookExportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->keycloak = FakeKeycloak::install($this->app)->discovery();
});

/**
 * Signed in through the fake Keycloak with these Dashboard roles, for a
 * Tenant without the CDP, so /loyalty is the unlock page.
 *
 * @param  list<string>  $roles
 */
function signInToExport(array $roles): void
{
    $redirect = test()->get('/auth/sso/redirect');
    parse_str((string) parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $query);
    test()->keycloak
        ->token(FakeKeycloak::clientRoles('dashboard', $roles))
        ->userinfo(FakeKeycloak::claims(entitlements: ['dashboard']));

    test()->get("/auth/sso/callback?code=abc&state={$query['state']}")->assertRedirect('/');
}

test('a Dashboard role may export', function (string $role) {
    signInToExport([$role]);

    $this->get('/loyalty')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.can.export', true));
    // Past the permission, to the payload's own check.
    $this->postJson(route('export.workbook'), ['title' => 'x'])->assertUnprocessable();
})->with(['admin', 'viewer']);

test('without the export permission the Excel export is refused and Export is not offered', function () {
    // No role lacks it today, and a user with no Dashboard role can't sign in: a later role without it.
    signInToExport(['viewer']);
    $this->withSession([SsoController::SESSION_IDENTITY => Identity::fromClaims([
        ...FakeKeycloak::claims(entitlements: ['dashboard']),
        ...FakeKeycloak::clientRoles('dashboard', []),
    ], 'dashboard')->toArray()]);

    $this->get('/loyalty')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.can.export', false));
    $this->postJson(route('export.workbook'), ['title' => 'x', 'cards' => []])->assertForbidden();
    $export = WorkbookExport::query()->create([
        'user_id' => auth()->id(),
        'status' => WorkbookExportStatus::Queued,
        'filename' => 'x.xlsx',
    ]);
    $this->getJson(route('export.workbook.show', $export))->assertForbidden();
});
