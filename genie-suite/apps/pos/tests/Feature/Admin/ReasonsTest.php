<?php

use Genie\Auth\Testing\FakeOrganizations;

/*
 * The admin API's reasons: a list per kind of action, the Tenant's, in order.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
});

test('the Back Office adds reasons at the end of their kind, and lists them by kind', function () {
    admin('POST', 'reasons', ['kind' => 'void', 'text' => 'Wrong item entered'])->assertCreated()->assertJson(['kind' => 'void', 'text' => 'Wrong item entered', 'sort' => 1, 'active' => true]);
    admin('POST', 'reasons', ['kind' => 'void', 'text' => 'Customer cancelled'])->assertCreated()->assertJsonPath('sort', 2);
    admin('POST', 'reasons', ['kind' => 'cancel', 'text' => 'Duplicate order'])->assertCreated()->assertJsonPath('sort', 1);
    admin('POST', 'reasons', ['kind' => 'void', 'text' => 'Other', 'sort' => 0])->assertCreated();

    admin('GET', 'reasons')->assertOk()->assertJsonPath('data.*.text', ['Duplicate order', 'Other', 'Wrong item entered', 'Customer cancelled']);
    admin('GET', 'reasons?kind=void')->assertOk()->assertJsonPath('data.*.text', ['Other', 'Wrong item entered', 'Customer cancelled']);
    assertProblem(admin('GET', 'reasons?kind=complaint'), 422, 'validation_failed')->assertJsonValidationErrors('kind');
});

test('a reason\'s text is used once in its kind, and may be used again in another', function () {
    $other = admin('POST', 'reasons', ['kind' => 'void', 'text' => 'Other'])->json();

    assertProblem(admin('POST', 'reasons', ['kind' => 'void', 'text' => 'Other']), 422, 'validation_failed')->assertJsonValidationErrors('text');
    admin('POST', 'reasons', ['kind' => 'cancel', 'text' => 'Other'])->assertCreated();
    admin('POST', 'reasons', ['kind' => 'void', 'text' => 'Other'], 4)->assertCreated();

    admin('PATCH', "reasons/{$other['id']}", ['text' => 'Something else'])->assertOk()->assertJsonPath('text', 'Something else');
    admin('DELETE', "reasons/{$other['id']}")->assertOk()->assertJsonPath('active', false);
});

test('a reason is refused with an unknown kind or no text', function (array $body, string $field) {
    assertProblem(admin('POST', 'reasons', $body), 422, 'validation_failed')->assertJsonValidationErrors($field);
})->with([
    'an unknown kind' => [['kind' => 'complaint', 'text' => 'Too cold'], 'kind'],
    'no text' => [['kind' => 'void'], 'text'],
    'a long text' => [['kind' => 'void', 'text' => str_repeat('x', 101)], 'text'],
]);

test('a Tenant never sees or changes another Tenant\'s reasons', function () {
    $theirs = admin('POST', 'reasons', ['kind' => 'void', 'text' => 'Other'], 4)->json();

    admin('GET', 'reasons')->assertOk()->assertJsonPath('data', []);
    assertProblem(admin('PATCH', "reasons/{$theirs['id']}", ['text' => 'Mine']), 404, 'not_found');
    assertProblem(admin('DELETE', "reasons/{$theirs['id']}"), 404, 'not_found');
});
