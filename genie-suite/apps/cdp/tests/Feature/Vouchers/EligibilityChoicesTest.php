<?php

use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Orders\OrderNames;
use App\Customer\Orders\PosOrder;
use App\Customer\Orders\PosOrderLine;
use App\Customer\Vouchers\Http\SaveVoucherRequest;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherStatus;
use App\Customer\Vouchers\VoucherWallets;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

/*
| Eligible Items and Outlets (voucher builder V5; CDP prototype v1.1 `kit-fields.js` `renderItemPicker`,
| `renderOutletPicker`): the builder offers the items and outlets the Tenant's orders carry, and the outlets its Members
| joined at, each by name, or by its ID until the POS sends names. The terms keep lists of IDs, null for all.
*/

beforeEach(function () {
    fakeGeniePos();
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    // Tuesday 27 October 2026, 10:00 in Kuala Lumpur.
    $this->travelTo('2026-10-27T02:00:00Z');
});

/**
 * Two orders: ITM-88 (Mains) at OUT-12, ITM-9 and ITM-102 (Drinks) and ITM-5 (no category) at OUT-7, ITM-88 again under
 * no category; and a Member who joined at OUT-3. Another Tenant's order carries ITM-OTHER at OUT-OTHER.
 */
function eligibilityOrders(): void
{
    deliver(
        orderCompleted(['pos_order_id' => 'ORD-1', 'outlet_id' => 'OUT-12', 'lines' => [
            ['line_id' => '1', 'item_id' => 'ITM-88', 'category_id' => 'CAT-MAINS', 'qty' => 1, 'unit_price' => 1590, 'net' => 1590],
        ]]),
        orderCompleted(['pos_order_id' => 'ORD-2', 'outlet_id' => 'OUT-7', 'lines' => [
            ['line_id' => '1', 'item_id' => 'ITM-9', 'category_id' => 'CAT-DRINKS', 'qty' => 1, 'unit_price' => 590, 'net' => 590],
            ['line_id' => '2', 'item_id' => 'ITM-102', 'category_id' => 'CAT-DRINKS', 'qty' => 1, 'unit_price' => 690, 'net' => 690],
            ['line_id' => '3', 'item_id' => 'ITM-5', 'qty' => 1, 'unit_price' => 200, 'net' => 200],
            ['line_id' => '4', 'item_id' => 'ITM-88', 'qty' => 1, 'unit_price' => 1590, 'net' => 1590],
        ]]),
    );
    Member::factory()->create(['tenant_id' => 3, 'joined_outlet_id' => 'OUT-3']);
    // Another Tenant's order and its line, which this Tenant's builder never offers.
    Tenant::factory()->create(['id' => 4]);
    CurrentTenant::run(4, function (): void {
        PosOrder::factory()->create(['tenant_id' => 4, 'pos_order_id' => 'ORD-9', 'outlet_id' => 'OUT-OTHER']);
        PosOrderLine::query()->create([
            'tenant_id' => 4, 'pos_order_id' => 'ORD-9', 'order_version' => 1, 'position' => 1, 'line_id' => '1', 'item_id' => 'ITM-OTHER',
            'qty' => 1, 'unit_price' => 100, 'net' => 100,
        ]);
    });
}

test('the builder offers the items the orders carry, under their categories, and the outlets orders and joins carry, each by its ID', function () {
    signInToTenant($this->tenant, ['marketer']);
    eligibilityOrders();

    $this->get('/vouchers/create')->assertInertia(fn ($page) => $page
        // No category first; then by category, each by name; an item keeps the first category by ID.
        ->where('choices.items', [
            ['id' => 'ITM-5', 'name' => 'ITM-5', 'category' => null],
            ['id' => 'ITM-9', 'name' => 'ITM-9', 'category' => 'CAT-DRINKS'],
            ['id' => 'ITM-102', 'name' => 'ITM-102', 'category' => 'CAT-DRINKS'],
            ['id' => 'ITM-88', 'name' => 'ITM-88', 'category' => 'CAT-MAINS'],
        ])
        ->where('choices.outlets', [['id' => 'OUT-12', 'name' => 'OUT-12'], ['id' => 'OUT-3', 'name' => 'OUT-3'], ['id' => 'OUT-7', 'name' => 'OUT-7']]));
});

test('an item, a category and an outlet are named once OrderNames has names, and listed by them', function () {
    signInToTenant($this->tenant, ['marketer']);
    eligibilityOrders();
    app()->instance(OrderNames::class, new class
    {
        /** @return array{outlets: array<string, string>, items: array<string, string>, categories: array<string, string>} */
        public function of(array $outletIds = [], array $itemIds = [], array $categoryIds = []): array
        {
            return [
                'outlets' => ['OUT-7' => 'Bangsar'],
                'items' => ['ITM-9' => 'Teh Tarik', 'ITM-102' => 'Iced Lemon Tea', 'ITM-88' => 'Nasi Lemak'],
                'categories' => ['CAT-DRINKS' => 'Drinks'],
            ];
        }
    });

    $this->get('/vouchers/create')->assertInertia(fn ($page) => $page
        ->where('choices.items', [
            ['id' => 'ITM-5', 'name' => 'ITM-5', 'category' => null],
            ['id' => 'ITM-88', 'name' => 'Nasi Lemak', 'category' => 'CAT-MAINS'],
            ['id' => 'ITM-102', 'name' => 'Iced Lemon Tea', 'category' => 'Drinks'],
            ['id' => 'ITM-9', 'name' => 'Teh Tarik', 'category' => 'Drinks'],
        ])
        ->where('choices.outlets.2', ['id' => 'OUT-7', 'name' => 'Bangsar']));
});

test('a Voucher\'s items and outlets no order carries are offered too, to be taken off; once issued there is nothing to choose', function () {
    signInToTenant($this->tenant, ['marketer']);
    eligibilityOrders();
    $voucher = makeVoucher(['status' => VoucherStatus::Active, 'menu_item_ids' => ['ITM-88', 'ITM-NEW'], 'outlet_ids' => ['OUT-NEW', 'OUT-7']]);

    $this->get("/vouchers/{$voucher->id}/edit")->assertInertia(fn ($page) => $page
        ->where('choices.items.4', ['id' => 'ITM-NEW', 'name' => 'ITM-NEW', 'category' => null])
        ->count('choices.items', 5)
        ->where('choices.outlets.3', ['id' => 'OUT-NEW', 'name' => 'OUT-NEW'])
        ->count('choices.outlets', 4));

    CurrentTenant::run(3, fn () => app(VoucherWallets::class)->addCopy($voucher, Member::query()->firstOrFail()->id, IssueSource::test(1)));
    $this->get("/vouchers/{$voucher->id}/edit")->assertInertia(fn ($page) => $page->where('choices', null));
});

test('the terms keep the items and outlets chosen, an ID no order carries too; All Outlets and no items keep none', function () {
    signInToTenant($this->tenant, ['marketer']);
    eligibilityOrders();
    $voucher = fn (string $name): Voucher => CurrentTenant::run(3, fn () => Voucher::query()->where('name', $name)->sole());

    $this->post('/vouchers', voucherBuilt(['name' => 'Drinks', 'menu_item_ids' => ['ITM-9', 'ITM-102'], 'outlet_ids' => ['OUT-7', 'OUT-LAUNCH']]))->assertSessionHasNoErrors();
    $this->post('/vouchers', voucherBuilt(['name' => 'Everything', 'menu_item_ids' => [], 'outlet_ids' => null]))->assertSessionHasNoErrors();
    $this->post('/vouchers', voucherBuilt(['name' => 'Double on mains', 'kind' => 'bonus_points', 'points_multiplier' => 200, 'menu_item_ids' => ['ITM-88']]))->assertSessionHasNoErrors();

    expect([$voucher('Drinks')->menu_item_ids, $voucher('Drinks')->outlet_ids])->toBe([['ITM-9', 'ITM-102'], ['OUT-7', 'OUT-LAUNCH']])
        ->and([$voucher('Everything')->menu_item_ids, $voucher('Everything')->outlet_ids])->toBe([null, null])
        ->and($voucher('Double on mains')->menu_item_ids)->toBe(['ITM-88']);
});

test('Save as Draft keeps Choose Outlets with none ticked yet, out of the terms; a finished save forgets it', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers/drafts', voucherBuilt(['outlet_ids' => [], 'step' => 1]))->assertSessionHasNoErrors();
    $draft = CurrentTenant::run(3, fn () => Voucher::query()->sole());

    expect([$draft->outlet_ids, $draft->draft['choose_outlets']])->toBe([null, true]);
    $this->get("/vouchers/{$draft->id}/edit")->assertInertia(fn ($page) => $page->where('draft.choose_outlets', true)->where('voucher.terms.outlet_ids', null));
    $this->get("/vouchers/{$draft->id}")->assertInertia(fn ($page) => $page->component('Vouchers/Draft')->where('draft.choose_outlets', true));

    // All Outlets sends none at all.
    $this->put("/vouchers/{$draft->id}/draft", voucherBuilt(['outlet_ids' => null, 'step' => 1]))->assertSessionHasNoErrors();
    expect(CurrentTenant::run(3, fn () => $draft->fresh()->draft['choose_outlets']))->toBeFalse();

    $this->put("/vouchers/{$draft->id}/draft", voucherBuilt(['outlet_ids' => ['OUT-7'], 'step' => 1]))->assertSessionHasNoErrors();
    $saved = CurrentTenant::run(3, fn () => $draft->fresh());
    expect([$saved->outlet_ids, $saved->draft['choose_outlets']])->toBe([['OUT-7'], false]);
});

test('Order Types: at least one to Create, as v1.1; every type is kept as any, as a Voucher saved before the rule', function () {
    signInToTenant($this->tenant, ['marketer']);
    $voucher = fn (string $name): Voucher => CurrentTenant::run(3, fn () => Voucher::query()->where('name', $name)->sole());

    $this->post('/vouchers', voucherBuilt(['order_types' => []]))->assertSessionHasErrors(['order_types' => 'Choose at least one order type.']);
    $this->post('/vouchers', voucherBuilt(['order_types' => null]))->assertSessionHasErrors(['order_types' => 'Choose at least one order type.']);
    $this->post('/vouchers', voucherBuilt(['order_types' => ['takeaway']]))->assertSessionHasErrors('order_types.0');
    $this->post('/vouchers', voucherBuilt(['name' => 'Pickup only', 'order_types' => ['pickup']]))->assertSessionHasNoErrors();
    $this->post('/vouchers', voucherBuilt(['name' => 'Any order', 'order_types' => ['delivery', 'dine_in', 'pickup']]))->assertSessionHasNoErrors();

    expect($voucher('Pickup only')->order_types)->toBe(['pickup'])
        ->and($voucher('Any order')->order_types)->toBeNull();

    // A stored Voucher with none (any) opens with every type ticked (the builder's), so Edit Terms saves it as it was.
    $this->put("/vouchers/{$voucher('Any order')->id}", voucherBuilt(['name' => 'Any order']))->assertSessionHasNoErrors();
    expect($voucher('Any order')->order_types)->toBeNull();
});

test('Save as Draft keeps Order Types with none ticked yet, out of the terms; Create from it needs one', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers/drafts', voucherBuilt(['order_types' => [], 'step' => 1]))->assertSessionHasNoErrors();
    $draft = CurrentTenant::run(3, fn () => Voucher::query()->sole());

    expect([$draft->order_types, $draft->draft['no_order_types']])->toBe([null, true]);
    $this->get("/vouchers/{$draft->id}/edit")->assertInertia(fn ($page) => $page->where('draft.no_order_types', true)->where('voucher.terms.order_types', null));
    $this->get("/vouchers/{$draft->id}")->assertInertia(fn ($page) => $page->component('Vouchers/Draft')->where('draft.no_order_types', true));
    $this->put("/vouchers/{$draft->id}", voucherBuilt(['order_types' => []]))->assertSessionHasErrors(['order_types' => 'Choose at least one order type.']);

    $this->put("/vouchers/{$draft->id}/draft", voucherBuilt(['order_types' => ['dine_in'], 'step' => 1]))->assertSessionHasNoErrors();
    $saved = CurrentTenant::run(3, fn () => $draft->fresh());
    expect([$saved->order_types, $saved->draft['no_order_types']])->toBe([['dine_in'], false]);

    // A copy of a Voucher saved with any keeps any: no builder state, so it opens with every type.
    $copy = makeVoucher(['status' => VoucherStatus::Draft, 'order_types' => null, 'draft' => null]);
    $this->get("/vouchers/{$copy->id}/edit")->assertInertia(fn ($page) => $page->where('draft.no_order_types', false)->where('voucher.terms.order_types', null));
});

test('a draft saved before the order types rule (no no_order_types key) reopens with every type, and Create from it works', function () {
    signInToTenant($this->tenant, ['marketer']);
    $draft = makeVoucher(['status' => VoucherStatus::Draft, 'order_types' => null, 'draft' => ['distribution' => 'catalogue', 'choose_outlets' => false, 'step' => 1]]);

    expect($draft->fresh()->draft)->not->toHaveKey('no_order_types');
    $this->get("/vouchers/{$draft->id}/edit")->assertInertia(fn ($page) => $page->where('draft.no_order_types', false)->where('voucher.terms.order_types', null));

    $this->put("/vouchers/{$draft->id}", voucherBuilt(['name' => 'Old draft']))->assertSessionHasNoErrors();
    $saved = CurrentTenant::run(3, fn () => $draft->fresh());
    expect([$saved->status, $saved->order_types])->toBe([VoucherStatus::Active, null]);
});

test('Edit Terms on an issued Voucher with no order types saves its name and caps, and leaves the order types null', function () {
    $voucher = makeVoucher(['name' => 'Tea time', 'order_types' => null, 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30']);
    issueVoucher($voucher, Member::factory()->for($this->tenant)->create());
    signInToTenant($this->tenant, ['marketer']);

    $this->put("/vouchers/{$voucher->id}", ['name' => 'Tea time treat', 'cap_total' => 500])->assertSessionHasNoErrors();

    $saved = CurrentTenant::run(3, fn () => $voucher->fresh());
    expect([$saved->name, $saved->cap_total, $saved->order_types])->toBe(['Tea time treat', 500, null]);
});

/**
 * A Voucher as the builder sends it to Create: RM5 off, through November, saved to the catalogue.
 *
 * @return array<string, mixed>
 */
function voucherBuilt(array $overrides = []): array
{
    return [
        'name' => 'Tea time', 'kind' => 'discount', 'discount_type' => 'amount', 'amount' => 500, 'min_spend' => 0,
        'validity' => 'fixed', 'valid_from' => '2026-11-01', 'valid_until' => '2026-11-30', 'distribution' => 'catalogue',
        'order_types' => ['dine_in', 'pickup', 'delivery'],
        ...$overrides,
    ];
}

test("Select All saves any Tenant's whole outlet list and menu: more than fifty outlets, as v1.1's 78", function (): void {
    signInToTenant($this->tenant, ['marketer']);
    $outlets = array_map(fn (int $n): string => "OUT-{$n}", range(1, 78));
    $items = array_map(fn (int $n): string => "ITM-{$n}", range(1, 250));

    $this->post('/vouchers', voucherBuilt(['name' => 'Everywhere', 'outlet_ids' => $outlets, 'menu_item_ids' => $items]))->assertSessionHasNoErrors();

    $voucher = CurrentTenant::run(3, fn (): Voucher => Voucher::query()->where('name', 'Everywhere')->sole());
    expect($voucher->outlet_ids)->toHaveCount(78)->and($voucher->menu_item_ids)->toHaveCount(250);

    // Beyond any Tenant's list, the request is refused.
    $this->post('/vouchers', voucherBuilt(['name' => 'Runaway', 'outlet_ids' => array_map(fn (int $n): string => "OUT-{$n}", range(1, SaveVoucherRequest::MAX_OUTLETS + 1))]))
        ->assertSessionHasErrors('outlet_ids');
});
