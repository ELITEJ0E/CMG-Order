<?php

use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Members\Member;
use App\Customer\Offers\IssueSource;
use App\Customer\Offers\OfferIssue;
use App\Customer\Offers\OfferKind;
use App\Customer\Vouchers\CannotIssueVoucher;
use App\Customer\Vouchers\MemberVoucher;
use App\Customer\Vouchers\MemberVoucherStatus;
use App\Customer\Vouchers\Voucher;
use App\Customer\Vouchers\VoucherCode;
use App\Customer\Vouchers\VoucherCodeBatch;
use App\Customer\Vouchers\VoucherCodes;
use App\Customer\Vouchers\VoucherStages;
use App\Customer\Vouchers\VoucherStatus;
use App\Customer\Vouchers\VoucherWallets;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;

/*
| Promo codes, the staff side (voucher builder V12a, ADR-050; CDP prototype v1.1 `voucher-builder.html` Promo Code,
| `add-voucher-codes.html`, `voucher.html` Codes tab): a Voucher Members collect with a code, one shared code or a
| batch of unique ones made as it goes live, more batches per place it is shared, and its Codes tab. Collecting a
| code (V12b) puts a copy in the Wallet under the batch's issue, which these tests stand in for.
*/

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    // Tuesday 27 October 2026, 12:00 in Kuala Lumpur.
    $this->travelTo('2026-10-27T04:00:00Z');
});

/**
 * A promo Voucher as staff save it in the builder: RM5 off, through November, with the shared code TEATIME50.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function promoSaved(array $overrides = []): array
{
    return [
        'name' => 'Tea Time', 'discount_type' => 'amount', 'amount' => 500, 'min_spend' => 0, 'validity' => 'fixed',
        'valid_from' => '2026-10-01', 'valid_until' => '2026-11-30', 'cap_total' => 1000, 'order_types' => ['dine_in', 'pickup', 'delivery'],
        'distribution' => 'promo_code', 'promo_kind' => 'shared', 'promo_code' => 'TEATIME50', 'promo_who' => 'any',
        ...$overrides,
    ];
}

function promoVoucher(string $name = 'Tea Time'): Voucher
{
    return CurrentTenant::run(3, fn (): Voucher => Voucher::query()->where('name', $name)->sole());
}

/**
 * @return list<string> the Voucher's codes, oldest first
 */
function promoCodes(Voucher $voucher): array
{
    return CurrentTenant::run(3, fn (): array => VoucherCode::query()->where('voucher_id', $voucher->id)->orderBy('id')->pluck('code')->all());
}

/**
 * @return list<VoucherCodeBatch> the Voucher's batches, oldest first
 */
function promoBatches(Voucher $voucher): array
{
    return CurrentTenant::run(3, fn (): array => VoucherCodeBatch::query()->where('voucher_id', $voucher->id)->orderBy('id')->get()->all());
}

/**
 * A Member's copy collected with one of the batch's codes, as V12b's collect makes it: under the batch's running issue.
 */
function collected(VoucherCodeBatch $batch, Member $member, ?string $code = null): MemberVoucher
{
    return CurrentTenant::run(3, function () use ($batch, $member, $code): MemberVoucher {
        $issue = OfferIssue::query()->firstOrCreate(['issue_key' => $batch->issueKey()], [
            'offer' => OfferKind::Voucher, 'voucher_id' => $batch->voucher_id, 'source' => 'promo_code', 'source_name' => 'Promo code',
            'members' => 0, 'issued' => 0, 'already_held' => 0, 'issued_at' => now(),
        ]);
        $copy = MemberVoucher::query()->create([
            'voucher_id' => $batch->voucher_id, 'member_id' => $member->id, 'offer_issue_id' => $issue->id,
            'status' => MemberVoucherStatus::Unused, 'issued_at' => now(), 'valid_from' => '2026-10-01', 'expires_on' => '2026-11-30',
        ]);
        Voucher::query()->whereKey($batch->voucher_id)->whereNull('first_issued_at')->update(['first_issued_at' => now()]);

        if ($code !== null) {
            VoucherCode::query()->where('code', $code)->update(['member_voucher_id' => $copy->id, 'collected_at' => now()]);
        }

        return $copy;
    });
}

/**
 * The latest Change Log row: its action, and each field it records as [before, after].
 *
 * @return array{0: string, 1: array<string, array{0: mixed, 1: mixed}>}
 */
function promoChange(): array
{
    return CurrentTenant::run(3, function (): array {
        $entry = ChangeLogEntry::query()->latest('id')->firstOrFail();

        return [$entry->action, collect($entry->details)->mapWithKeys(fn (array $detail): array => [$detail['field'] => [$detail['before'], $detail['after']]])->all()];
    });
}

test('Create makes a shared code its one-row first batch, in capitals with spaces and dashes dropped; the Voucher is Running from its first day', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers', promoSaved(['promo_code' => 'tea time-50']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Voucher Tea Time created.');

    $voucher = promoVoucher();
    [$batch] = promoBatches($voucher);
    expect([$voucher->distribution->value, $voucher->promo_kind->value, $voucher->promo_code, $voucher->promo_count, $voucher->promo_who->value])
        ->toBe(['promo_code', 'shared', 'TEATIME50', null, 'any'])
        ->and([$batch->kind->value, $batch->place, $batch->codes])->toBe(['shared', null, 1])
        ->and(promoCodes($voucher))->toBe(['TEATIME50'])
        // A code batch gives it out, so it runs from its first day (v1.1 `notYet`), not Ready.
        ->and(CurrentTenant::run(3, fn () => app(VoucherStages::class)->one($voucher)->key))->toBe('running');

    $this->post('/vouchers', promoSaved(['name' => 'Later', 'promo_code' => 'LATER1', 'valid_from' => '2026-11-01']))->assertSessionHasNoErrors();
    expect(CurrentTenant::run(3, fn () => app(VoucherStages::class)->one(promoVoucher('Later'))->key))->toBe('scheduled');
});

test('Create makes the unique codes\' first batch: the count asked, each its prefix, six characters without look-alikes and its suffix, none twice', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers', promoSaved(['promo_kind' => 'unique', 'promo_code' => 'IGNORED', 'promo_count' => 300, 'promo_prefix' => 'hh', 'promo_suffix' => 'm-y']))
        ->assertSessionHasNoErrors();

    $voucher = promoVoucher();
    $codes = promoCodes($voucher);
    expect([$voucher->promo_kind->value, $voucher->promo_code, $voucher->promo_count, $voucher->promo_prefix, $voucher->promo_suffix])->toBe(['unique', null, 300, 'HH', 'MY'])
        ->and($codes)->toHaveCount(300)
        ->and(array_unique($codes))->toHaveCount(300)
        ->and(collect($codes)->every(fn (string $code): bool => preg_match('/^HH['.VoucherCodes::ALPHABET.']{6}MY$/', $code) === 1))->toBeTrue()
        ->and(promoBatches($voucher)[0])->codes->toBe(300)->prefix->toBe('HH')->suffix->toBe('MY');
});

test('Create checks the Promo Code with v1.1\'s words, and a code another Voucher has, an ended one\'s too, is refused by its name', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers', promoSaved(['promo_code' => 'AB1']))->assertSessionHasErrors(['promo_code' => 'Use 4 to 16 letters or numbers, no spaces.']);
    $this->post('/vouchers', promoSaved(['promo_code' => '']))->assertSessionHasErrors(['promo_code' => 'Use 4 to 16 letters or numbers, no spaces.']);
    $this->post('/vouchers', promoSaved(['promo_code' => 'TEA!TIME']))->assertSessionHasErrors(['promo_code' => 'Use 4 to 16 letters or numbers, no spaces.']);
    $this->post('/vouchers', promoSaved(['promo_kind' => 'unique', 'promo_count' => 0]))->assertSessionHasErrors(['promo_count' => 'Enter between 1 and 100,000 codes.']);
    $this->post('/vouchers', promoSaved(['promo_kind' => 'unique', 'promo_count' => 100001]))->assertSessionHasErrors(['promo_count' => 'Enter between 1 and 100,000 codes.']);
    $this->post('/vouchers', promoSaved(['promo_kind' => 'unique', 'promo_count' => 10, 'promo_prefix' => 'TOOLONG']))->assertSessionHasErrors(['promo_prefix' => 'Use letters or numbers only, up to 6.']);

    // Codes are the Tenant's forever: an ended Voucher's shared code, and another's unique code.
    $old = makeVoucher(['name' => 'Old tea', 'distribution' => 'promo_code', 'promo_kind' => 'shared', 'promo_code' => 'TEATIME50', 'promo_who' => 'any', 'status' => VoucherStatus::Ended, 'ended_at' => now()]);
    $this->post('/vouchers', promoSaved(['promo_code' => 'teatime-50']))->assertSessionHasErrors(['promo_code' => 'This code is already used by Old tea.']);
    CurrentTenant::run(3, fn () => app(VoucherCodes::class)->addBatch($old, 'posters', 1, 'OLD', 1));
    $taken = promoCodes($old)[0];
    $this->post('/vouchers', promoSaved(['promo_code' => strtolower($taken)]))->assertSessionHasErrors(['promo_code' => 'This code is already used by Old tea.']);

    expect(CurrentTenant::run(3, fn () => Voucher::query()->where('name', 'Tea Time')->exists()))->toBeFalse();
});

test('Save as Draft keeps the Promo Code as typed and makes no codes; Create from the draft makes them', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers/drafts', [...promoSaved(['promo_code' => 'ab']), 'step' => 4])->assertSessionHasNoErrors();
    $draft = promoVoucher();
    expect([$draft->status, $draft->distribution->value, $draft->promo_kind->value, $draft->promo_code])->toBe([VoucherStatus::Draft, 'promo_code', 'shared', null])
        ->and($draft->draft['promo'])->toEqual(['kind' => 'shared', 'code' => 'AB', 'count' => null, 'prefix' => null, 'suffix' => null, 'who' => 'any'])
        ->and(promoBatches($draft))->toBe([]);

    $this->get("/vouchers/{$draft->id}/edit")->assertInertia(fn ($page) => $page->where('draft.promo.code', 'AB')->where('draft.distribution', 'promo_code'));

    $this->put("/vouchers/{$draft->id}", promoSaved(['promo_kind' => 'unique', 'promo_count' => 5, 'promo_who' => 'new']))->assertSessionHasNoErrors();
    $created = promoVoucher();
    expect([$created->status, $created->promo_who->value])->toBe([VoucherStatus::Active, 'new'])->and(promoCodes($created))->toHaveCount(5);
});

test('Edit Terms before the first copy makes the first batch again from a changed Promo Code; once collected, its codes are fixed', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/vouchers', promoSaved())->assertSessionHasNoErrors();
    $voucher = promoVoucher();
    $added = CurrentTenant::run(3, fn () => app(VoucherCodes::class)->addBatch($voucher, 'instagram', 3, 'IG', 1));

    // Only the name and caps changed: the batch stays.
    $first = promoBatches($voucher)[0]->id;
    $this->put("/vouchers/{$voucher->id}", promoSaved(['name' => 'Tea Time Treat']))->assertSessionHasNoErrors();
    expect(promoBatches($voucher)[0]->id)->toBe($first);

    $this->put("/vouchers/{$voucher->id}", promoSaved(['name' => 'Tea Time', 'promo_code' => 'TEA2026']))->assertSessionHasNoErrors();
    expect(promoCodes($voucher))->toContain('TEA2026')->not->toContain('TEATIME50');
    $this->put("/vouchers/{$voucher->id}", promoSaved(['promo_kind' => 'unique', 'promo_count' => 4]))->assertSessionHasNoErrors();
    // The Instagram batch is kept; the first is now four unique codes.
    expect(collect(promoBatches($voucher))->map(fn ($batch) => [$batch->place, $batch->codes])->all())->toBe([['instagram', 3], [null, 4]])
        ->and(promoCodes($voucher))->toHaveCount(7);

    collected($added, Member::factory()->create(['tenant_id' => 3]));
    $this->put("/vouchers/{$voucher->id}", promoSaved(['promo_kind' => 'shared', 'promo_code' => 'LATECHANGE', 'promo_who' => 'any']))->assertSessionHasNoErrors();
    expect(promoVoucher()->promo_kind->value)->toBe('unique')->and(promoCodes($voucher))->toHaveCount(7);
});

test('Duplicate copies every Promo Code setting but a shared code, which is the first Voucher\'s', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/vouchers', promoSaved(['promo_who' => 'existing']))->assertSessionHasNoErrors();
    $voucher = promoVoucher();

    $this->post("/vouchers/{$voucher->id}/copy")->assertSessionHasNoErrors();
    $copy = CurrentTenant::run(3, fn () => Voucher::query()->whereKeyNot($voucher->id)->sole());
    expect([$copy->status, $copy->distribution->value, $copy->promo_kind->value, $copy->promo_code, $copy->promo_who->value])
        ->toBe([VoucherStatus::Draft, 'promo_code', 'shared', null, 'existing'])
        ->and(promoBatches($copy))->toBe([]);
    $this->get("/vouchers/{$copy->id}/edit")->assertInertia(fn ($page) => $page->where('draft.distribution', 'promo_code')->where('draft.promo.code', null)->where('draft.promo.who', 'existing'));
});

test('nothing else gives a promo Voucher out: an issue and a Reward are refused, and a draft something gives cannot become one', function () {
    $voucher = makeVoucher(['distribution' => 'promo_code', 'promo_kind' => 'shared', 'promo_code' => 'TEATIME50', 'promo_who' => 'any', 'valid_from' => '2026-10-01']);
    $member = Member::factory()->create(['tenant_id' => 3]);

    expect(fn () => issueVoucher($voucher, $member))->toThrow(CannotIssueVoucher::class)
        ->and(fn () => CurrentTenant::run(3, fn () => app(VoucherWallets::class)->addCopy($voucher, $member->id, IssueSource::referral('referrer', $voucher->id))))->toThrow(CannotIssueVoucher::class)
        ->and(CurrentTenant::run(3, fn () => app(VoucherWallets::class)->problem($voucher->id)))->toBe('Members collect that Voucher with a promo code: nothing gives it out.');

    signInToTenant($this->tenant, ['marketer']);
    $this->post('/rewards', ['voucher_id' => $voucher->id, 'points' => 150, 'active' => true])->assertSessionHasErrors('voucher_id');
});

test('Add Voucher Codes makes a batch of unique codes for a place, with its prefix, and logs it; it checks with v1.1\'s words', function () {
    $user = signInToTenant($this->tenant, ['marketer']);
    $this->post('/vouchers', promoSaved())->assertSessionHasNoErrors();
    $voucher = promoVoucher();

    // The Tenant's initials begin the prefix (v1.1's "HH").
    $this->get("/vouchers/{$voucher->id}/codes/create")->assertInertia(fn ($page) => $page->component('Vouchers/Codes/Create')
        ->where('voucher', ['id' => $voucher->id, 'name' => 'Tea Time'])
        ->where('prefix', 'HH')
        ->where('places', VoucherCodes::PLACES));

    $this->post("/vouchers/{$voucher->id}/codes", ['place' => 'instagram', 'count' => '', 'prefix' => 'HH'])->assertSessionHasErrors(['count' => 'Enter how many codes to create.']);
    $this->post("/vouchers/{$voucher->id}/codes", ['place' => 'instagram', 'count' => 0, 'prefix' => 'HH'])->assertSessionHasErrors(['count' => 'Enter a whole number from 1 to 100,000.']);
    $this->post("/vouchers/{$voucher->id}/codes", ['place' => 'instagram', 'count' => 1.5, 'prefix' => 'HH'])->assertSessionHasErrors(['count' => 'Enter a whole number from 1 to 100,000.']);
    $this->post("/vouchers/{$voucher->id}/codes", ['place' => 'instagram', 'count' => 10, 'prefix' => 'HHHHHHH'])->assertSessionHasErrors(['prefix' => 'Use letters or numbers only, up to 6.']);
    $this->post("/vouchers/{$voucher->id}/codes", ['place' => 'billboard', 'count' => 10])->assertSessionHasErrors('place');

    $this->post("/vouchers/{$voucher->id}/codes", ['place' => 'instagram', 'count' => 1200, 'prefix' => 'h-h'])
        ->assertRedirect("/vouchers/{$voucher->id}?tab=codes")
        ->assertSessionHas('status', '1,200 codes created; the new batch is at the top of Code Batches.');

    [, $batch] = promoBatches($voucher);
    $codes = CurrentTenant::run(3, fn () => VoucherCode::query()->where('batch_id', $batch->id)->pluck('code')->all());
    expect([$batch->kind->value, $batch->place, $batch->prefix, $batch->suffix, $batch->codes, $batch->created_by])->toBe(['unique', 'instagram', 'HH', null, 1200, $user->id])
        ->and($codes)->toHaveCount(1200)
        ->and(collect($codes)->every(fn (string $code): bool => preg_match('/^HH['.VoucherCodes::ALPHABET.']{6}$/', $code) === 1))->toBeTrue()
        ->and(CurrentTenant::run(3, fn () => ChangeLogEntry::query()->latest('id')->first()))
        ->action->toBe('voucher.codes_add')
        ->subject_id->toBe((string) $voucher->id);
});

test('Add Voucher Codes is refused for an ended Voucher and one not collected by code; a paused one still takes codes', function () {
    signInToTenant($this->tenant, ['marketer']);
    $paused = makeVoucher(['name' => 'Paused', 'distribution' => 'promo_code', 'promo_kind' => 'shared', 'promo_code' => 'PAUSED1', 'promo_who' => 'any', 'status' => VoucherStatus::Paused]);
    $ended = makeVoucher(['name' => 'Ended', 'distribution' => 'promo_code', 'promo_kind' => 'shared', 'promo_code' => 'ENDED1', 'promo_who' => 'any', 'status' => VoucherStatus::Ended, 'ended_at' => now()]);
    $catalogue = makeVoucher(['name' => 'Catalogue']);

    $this->post("/vouchers/{$paused->id}/codes", ['place' => 'posters', 'count' => 2])->assertSessionHasNoErrors();
    $this->post("/vouchers/{$ended->id}/codes", ['place' => 'posters', 'count' => 2])->assertSessionHasErrors(['status' => 'This voucher has ended, so it takes no new codes.']);
    $this->get("/vouchers/{$ended->id}/codes/create")->assertRedirect("/vouchers/{$ended->id}");
    $this->post("/vouchers/{$catalogue->id}/codes", ['place' => 'posters', 'count' => 2])->assertSessionHasErrors('status');
    expect(promoBatches($paused))->toHaveCount(1)->and(promoBatches($ended))->toBe([])->and(promoBatches($catalogue))->toBe([]);

    // Only staff who manage Vouchers.
    signInToTenant($this->tenant, ['viewer']);
    $this->post("/vouchers/{$paused->id}/codes", ['place' => 'posters', 'count' => 2])->assertForbidden();
});

test('a batch downloads as CSV: each code, whether it was collected and on which day, with no Member data', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/vouchers', promoSaved(['promo_kind' => 'unique', 'promo_count' => 3, 'promo_prefix' => 'HH']))->assertSessionHasNoErrors();
    $voucher = promoVoucher();
    [$batch] = promoBatches($voucher);
    [$first, $second, $third] = promoCodes($voucher);
    collected($batch, Member::factory()->create(['tenant_id' => 3]), $second);

    $csv = $this->get("/vouchers/{$voucher->id}/codes/{$batch->id}/download")->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();
    expect(explode("\n", trim($csv)))->toBe(['Code,Collected,"Collected On"', "{$first},No,", "{$second},Yes,2026-10-27", "{$third},No,"]);

    // Another Voucher's batch is not this one's.
    $other = makeVoucher(['name' => 'Other', 'distribution' => 'promo_code', 'promo_kind' => 'shared', 'promo_code' => 'OTHER1', 'promo_who' => 'any']);
    $this->get("/vouchers/{$other->id}/codes/{$batch->id}/download")->assertNotFound();
});

test('the Codes tab lists the batches, the newest first, with each batch\'s uses and those on a Member\'s first order', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/vouchers', promoSaved(['promo_kind' => 'unique', 'promo_count' => 2, 'promo_prefix' => 'HH', 'promo_suffix' => 'MY']))->assertSessionHasNoErrors();
    $voucher = promoVoucher();
    $instagram = CurrentTenant::run(3, fn () => app(VoucherCodes::class)->addBatch($voucher, 'instagram', 2, 'IG', 1));
    [$first] = promoBatches($voucher);
    [$new, $regular, $unused] = Member::factory()->count(3)->create(['tenant_id' => 3])->all();

    // New: the use is their first order. Regular ordered before. The third has not used theirs.
    $newCopy = collected($first, $new);
    $regularCopy = collected($first, $regular);
    collected($instagram, $unused);
    orderOn($regular, '2026-09-01');
    orderOn($new, '2026-10-20', [], $newCopy);
    orderOn($regular, '2026-10-21', [], $regularCopy);
    CurrentTenant::run(3, fn () => MemberVoucher::query()->whereKey([$newCopy->id, $regularCopy->id])->update(['status' => 'used', 'used_at' => now()]));

    $this->get("/vouchers/{$voucher->id}?tab=codes")->assertInertia(fn ($page) => $page->component('Vouchers/Show')
        ->where('tab', 'codes')
        ->has('codes', 2)
        ->where('codes.0.id', $instagram->id)
        ->where('codes.0.place', 'instagram')
        ->where('codes.0.first', false)
        ->where('codes.0.example', fn ($code) => str_starts_with($code, 'IG'))
        ->where('codes.0.used', 0)
        ->where('codes.1.id', $first->id)
        ->where('codes.1.first', true)
        ->where('codes.1.codes', 2)
        ->where('codes.1.example', fn ($code) => preg_match('/^HH.{6}MY$/', $code) === 1)
        ->where('codes.1.used', 2)
        ->where('codes.1.newMembers', 1)
        ->where('profile.newMembers', 1)
        ->where('voucher.promo', ['kind' => 'unique', 'code' => null, 'count' => 2, 'prefix' => 'HH', 'suffix' => 'MY', 'who' => 'any'])
        ->where('voucher.givenThrough', ['promo_code'])
        ->where('distribution', [['source' => 'promo_code', 'name' => null, 'id' => null, 'points' => null]]));
});

test('a shared code\'s Codes tab is its one code; a Voucher not collected by code has no Codes tab', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/vouchers', promoSaved())->assertSessionHasNoErrors();
    $voucher = promoVoucher();

    $this->get("/vouchers/{$voucher->id}?tab=codes")->assertInertia(fn ($page) => $page
        ->where('codes.0.kind', 'shared')
        ->where('codes.0.example', 'TEATIME50')
        ->where('codes.0.codes', 1)
        ->where('distribution', [['source' => 'promo_code', 'name' => 'TEATIME50', 'id' => null, 'points' => null]]));
    // The Terms tab does not count the codes. Nothing carries it, so it has no Campaigns tab (ADR-050 §5).
    $this->get("/vouchers/{$voucher->id}?tab=terms")->assertInertia(fn ($page) => $page->where('tab', 'terms')->where('codes', []));
    $this->get("/vouchers/{$voucher->id}?tab=campaigns")->assertInertia(fn ($page) => $page->where('tab', 'performance'));

    $catalogue = makeVoucher(['name' => 'Catalogue']);
    $this->get("/vouchers/{$catalogue->id}?tab=codes")->assertInertia(fn ($page) => $page->where('tab', 'performance')->where('codes', [])->where('profile.newMembers', null));
});

test('the Change Log records the Promo Code\'s terms at Create and at an edit, and each batch Add Codes makes', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/vouchers', promoSaved(['promo_kind' => 'unique', 'promo_count' => 300, 'promo_prefix' => 'HH', 'promo_who' => 'new']))->assertSessionHasNoErrors();
    [$action, $details] = promoChange();
    expect($action)->toBe('voucher.create')
        ->and(collect($details)->only(['distribution', 'promo_kind', 'promo_code', 'promo_count', 'promo_prefix', 'promo_suffix', 'promo_who'])->all())->toBe([
            'distribution' => [null, 'promo_code'],
            'promo_kind' => [null, 'unique'],
            'promo_count' => [null, 300],
            'promo_prefix' => [null, 'HH'],
            'promo_who' => [null, 'new'],
        ]);
    $voucher = promoVoucher();

    // Before the first copy, the Promo Code still changes: from unique codes to one shared code.
    $this->put("/vouchers/{$voucher->id}", promoSaved(['promo_who' => 'existing']))->assertSessionHasNoErrors();
    expect(promoChange())->toBe(['voucher.update', [
        'promo_kind' => ['unique', 'shared'],
        'promo_code' => [null, 'TEATIME50'],
        'promo_count' => [300, null],
        'promo_prefix' => ['HH', null],
        'promo_who' => ['new', 'existing'],
    ]]);

    $this->post("/vouchers/{$voucher->id}/codes", ['place' => 'instagram', 'count' => 1200, 'prefix' => 'ig'])->assertSessionHasNoErrors();
    expect(promoChange())->toBe(['voucher.codes_add', ['place' => [null, 'instagram'], 'codes' => [null, 1200], 'prefix' => [null, 'IG']]]);
});
