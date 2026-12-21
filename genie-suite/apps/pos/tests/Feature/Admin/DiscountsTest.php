<?php

use App\Domain\Money\Money;
use App\Domain\Money\Rate;
use App\Domain\Order\Discount as DomainDiscount;
use App\Models\Discount;
use App\Tenancy\CurrentTenant;
use Genie\Auth\Testing\FakeOrganizations;

/*
 * The admin API's discounts: the POS's own, each one B2's Discount, offered every day or on some days.
 */

beforeEach(function () {
    fakeBackOffice([
        FakeOrganizations::organization(3, 'Hungry House', ['pos']),
        FakeOrganizations::organization(4, 'Kopi Lane', ['pos']),
    ]);
    $this->burgers = admin('POST', 'categories', ['code' => 'BURGERS', 'name' => 'Burgers'])->json('id');
});

test('the Back Office creates the prototype\'s discounts, each B2\'s Discount', function () {
    $senior = admin('POST', 'discounts', ['code' => 'SENIOR-10', 'name' => 'Senior Citizen 10%', 'description' => 'For guests aged 60+, check ID at counter', 'level' => 'bill', 'percent_bp' => 1000, 'cap' => 2000])
        ->assertCreated()
        ->assertJson(['level' => 'bill', 'percent_bp' => 1000, 'amount' => null, 'cap' => 2000, 'category_id' => null, 'requires_permission' => null, 'days' => null, 'active' => true])
        ->json();
    $tuesday = admin('POST', 'discounts', ['code' => 'BURGER-TUESDAY-20', 'name' => 'Burger Tuesday 20%', 'level' => 'item', 'percent_bp' => 2000, 'category_id' => $this->burgers, 'days' => [2]])
        ->assertCreated()
        ->assertJson(['category_id' => $this->burgers, 'days' => [2]])
        ->json();
    $recovery = admin('POST', 'discounts', ['code' => 'SERVICE-RECOVERY-5', 'name' => 'Service Recovery RM 5', 'level' => 'bill', 'amount' => 500, 'requires_permission' => 'apply_manager_discount'])
        ->assertCreated()
        ->assertJsonPath('requires_permission', 'apply_manager_discount')
        ->json();

    CurrentTenant::run(3, function () use ($senior, $tuesday, $recovery) {
        expect(Discount::query()->findOrFail($senior['id'])->toDomain())->toEqual(DomainDiscount::billPercentage($senior['id'], Rate::basisPoints(1000), Money::sen(2000)))
            ->and(Discount::query()->findOrFail($tuesday['id'])->toDomain())->toEqual(DomainDiscount::itemPercentage($tuesday['id'], $this->burgers, Rate::basisPoints(2000)))
            ->and(Discount::query()->findOrFail($recovery['id'])->toDomain())->toEqual(DomainDiscount::billAmount($recovery['id'], Money::sen(500)))
            ->and(Discount::query()->findOrFail($tuesday['id'])->schedule()->isOfferedOn(new DateTimeImmutable('2026-12-08')))->toBeTrue()
            ->and(Discount::query()->findOrFail($tuesday['id'])->schedule()->isOfferedOn(new DateTimeImmutable('2026-12-09')))->toBeFalse();
    });

    admin('GET', 'discounts')->assertOk()->assertJsonPath('data.*.code', ['BURGER-TUESDAY-20', 'SENIOR-10', 'SERVICE-RECOVERY-5']);
});

test('days are kept in order, and every day is no days', function () {
    $discount = admin('POST', 'discounts', ['code' => 'WEEKEND', 'name' => 'Weekend', 'level' => 'bill', 'percent_bp' => 500, 'days' => [7, 6]])
        ->assertCreated()
        ->assertJsonPath('days', [6, 7])
        ->json();

    admin('PATCH', "discounts/{$discount['id']}", ['days' => [1, 2, 3, 4, 5, 6, 7]])->assertOk()->assertJsonPath('days', null);
});

test('a discount is refused unless it is one discount', function (Closure $body, string $field) {
    assertProblem(admin('POST', 'discounts', ['code' => 'D1', 'name' => 'D1', ...$body($this->burgers)]), 422, 'validation_failed')
        ->assertJsonValidationErrors($field);
})->with([
    'a percentage and an amount' => [fn () => ['level' => 'bill', 'percent_bp' => 1000, 'amount' => 500], 'percent_bp'],
    'neither' => [fn () => ['level' => 'bill'], 'percent_bp'],
    'a cap on an amount' => [fn () => ['level' => 'bill', 'amount' => 500, 'cap' => 1000], 'cap'],
    'an item discount without its category' => [fn () => ['level' => 'item', 'amount' => 500], 'category_id'],
    'a bill discount with a category' => [fn (string $burgers) => ['level' => 'bill', 'amount' => 500, 'category_id' => $burgers], 'category_id'],
    'over 100 %' => [fn () => ['level' => 'bill', 'percent_bp' => 10001], 'percent_bp'],
    'an unknown permission' => [fn () => ['level' => 'bill', 'amount' => 500, 'requires_permission' => 'be_nice'], 'requires_permission'],
    'day 8' => [fn () => ['level' => 'bill', 'amount' => 500, 'days' => [8]], 'days.0'],
    'a day twice' => [fn () => ['level' => 'bill', 'amount' => 500, 'days' => [2, 2]], 'days.0'],
    'an unknown level' => [fn () => ['level' => 'order', 'amount' => 500], 'level'],
]);

test('a change must leave one discount; a percentage becomes an amount by clearing it', function () {
    $discount = admin('POST', 'discounts', ['code' => 'SENIOR-10', 'name' => 'Senior', 'level' => 'bill', 'percent_bp' => 1000, 'cap' => 2000])->json();

    assertProblem(admin('PATCH', "discounts/{$discount['id']}", ['amount' => 500]), 422, 'validation_failed')->assertJsonValidationErrors('percent_bp');
    assertProblem(admin('PATCH', "discounts/{$discount['id']}", ['level' => 'item']), 422, 'validation_failed')->assertJsonValidationErrors('category_id');
    admin('PATCH', "discounts/{$discount['id']}", ['amount' => 500, 'percent_bp' => null, 'cap' => null])->assertOk()->assertJson(['amount' => 500, 'percent_bp' => null]);
    admin('DELETE', "discounts/{$discount['id']}")->assertOk()->assertJsonPath('active', false);
});

test('a Tenant never sees or changes another Tenant\'s discounts, nor uses its categories', function () {
    $theirs = admin('POST', 'discounts', ['code' => 'SENIOR-10', 'name' => 'Senior', 'level' => 'bill', 'percent_bp' => 1000], 4)->json();

    admin('GET', 'discounts')->assertOk()->assertJsonPath('data', []);
    assertProblem(admin('PATCH', "discounts/{$theirs['id']}", ['name' => 'Mine']), 404, 'not_found');
    assertProblem(admin('POST', 'discounts', ['code' => 'B', 'name' => 'B', 'level' => 'item', 'amount' => 100, 'category_id' => $this->burgers], 4), 422, 'validation_failed')
        ->assertJsonValidationErrors('category_id');
});
