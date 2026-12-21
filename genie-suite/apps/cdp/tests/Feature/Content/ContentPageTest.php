<?php

use App\Customer\Changes\ChangeLogEntry;
use App\Customer\Content\Content;
use App\Customer\Content\ContentButton;
use App\Customer\Content\ContentItem;
use App\Customer\Content\ContentKind;
use App\Customer\Content\ContentPlatform;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
| Banners and Pop-ups (CDP hi-fi v1.0 `content.html`, `banner-editor.html`, D6): staff who manage campaigns add a
| message for Members to see when they open the Mobile App or the Mini Program. Banners are on the Mobile App's
| homepage, in the order staff set; one pop-up shows on each platform at a time. Each change is in the Change Log.
*/

beforeEach(function () {
    fakeGeniePos();
    Storage::fake('public');
    $this->tenant = Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']);
    $this->travelTo('2026-11-26T04:00:00Z');
});

/**
 * The editor's form as it posts it: by default a banner in indigo that opens the menu and shows.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function contentForm(array $changes = []): array
{
    return [
        'kind' => 'banner',
        'platforms' => ['app'],
        'message' => 'Weekend Special: 20% off all mains',
        'background' => 'colour',
        'colour' => '#4f46e5',
        'keep_image' => false,
        'button' => 'menu',
        'voucher_id' => null,
        'shown' => true,
        ...$changes,
    ];
}

function contentItems(): array
{
    return CurrentTenant::run(3, fn (): array => ContentItem::query()->inOrder()->get()
        ->map(fn (ContentItem $item): array => [$item->kind->value, $item->message, $item->shown, $item->position])->all());
}

function contentLog(): array
{
    return CurrentTenant::run(3, fn (): array => ChangeLogEntry::query()->orderBy('id')->get()
        ->map(fn (ChangeLogEntry $entry): array => [$entry->area->value, $entry->action, $entry->subject_name])->all());
}

test('staff who manage campaigns see the list, empty at first, and the sidebar links to it', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->get('/content')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Content/Index')
        ->where('items', [])
        ->where('mobileApp', true)
        ->where('platform', 'app')
        ->where('nav.content', true));
});

test('staff who don\'t manage campaigns can\'t open it, and the sidebar has no link', function (string $role) {
    signInToTenant($this->tenant, [$role]);

    $this->get('/content')->assertForbidden();
    $this->get('/content/create')->assertForbidden();
    $this->post('/content', contentForm())->assertForbidden();
    $this->get('/')->assertInertia(fn ($page) => $page->where('nav.content', false));
})->with(['analyst', 'support']);

test('a new banner goes to the end of the banners, shows, and is in the Change Log', function () {
    $user = signInToTenant($this->tenant, ['marketer']);
    makeContent(['kind' => ContentKind::Banner, 'platforms' => [ContentPlatform::App], 'message' => 'First']);

    $this->post('/content', contentForm())
        ->assertRedirect('/content?on=app')
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Banner created on the Mobile App; everyone sees it' && $toast['description'] === null);

    expect(contentItems())->toBe([['banner', 'First', true, 1], ['banner', 'Weekend Special: 20% off all mains', true, 2]]);

    $entry = CurrentTenant::run(3, fn () => ChangeLogEntry::query()->latest('id')->first());
    expect($entry->area->value)->toBe('content')
        ->and($entry->action)->toBe('banner.create')
        ->and($entry->user_id)->toBe($user->id)
        ->and($entry->subject_type)->toBe('banner')
        ->and(collect($entry->details)->pluck('field')->all())->toBe(['platforms', 'message', 'colour', 'button', 'shown']);

    $this->get('/content')->assertInertia(fn ($page) => $page
        ->where('items.1.message', 'Weekend Special: 20% off all mains')
        ->where('items.1.platforms', ['app'])
        ->where('items.1.image', null)
        ->where('items.1.button', 'menu'));
});

test('the editor checks what it saves, in the prototype\'s words', function (array $changes, string $field, string $message) {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/content', contentForm($changes))->assertSessionHasErrors([$field => $message]);
    expect(contentItems())->toBe([]);
})->with([
    'no message' => [['message' => '   '], 'message', 'Add a message to show.'],
    'a long message' => [['message' => str_repeat('a', 61)], 'message', 'Keep the message to 60 characters.'],
    'no platform' => [['kind' => 'popup', 'platforms' => []], 'platforms', 'Choose at least one platform.'],
    'a banner on the Mini Program' => [['platforms' => ['app', 'mini']], 'platforms', 'Banners are in the Mobile App only.'],
    'a bad colour' => [['colour' => '#12345'], 'colour', 'Enter a 6 digit hex color code, for example #4F46E5.'],
    'an image without one' => [['background' => 'image'], 'image', 'Upload a PNG or JPG image, or switch to Color.'],
    'a voucher without one' => [['button' => 'voucher'], 'voucher_id', 'Choose the voucher to link.'],
    'a voucher on both' => [['kind' => 'popup', 'platforms' => ['app', 'mini'], 'button' => 'voucher', 'voucher_id' => 1], 'button', 'A voucher opens only in the Mobile App. To link one, show it on the Mobile App alone.'],
]);

test('a hex code typed without its # is taken, in lower case as saved', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/content', contentForm(['colour' => '0F766E']))->assertRedirect('/content?on=app');

    expect(CurrentTenant::run(3, fn () => ContentItem::query()->sole()->colour))->toBe('#0f766e');
});

test('a voucher the button opens must be one that can be given now', function () {
    signInToTenant($this->tenant, ['marketer']);
    $ended = makeVoucher(['name' => 'Old', 'valid_until' => '2026-01-31']);
    $voucher = makeVoucher(['name' => 'Free drink']);

    $this->post('/content', contentForm(['button' => 'voucher', 'voucher_id' => $ended->id]))
        ->assertSessionHasErrors(['voucher_id' => 'Choose a voucher that can be given now.']);
    $this->post('/content', contentForm(['button' => 'voucher', 'voucher_id' => $voucher->id]))->assertRedirect('/content?on=app');

    $this->get('/content')->assertInertia(fn ($page) => $page
        ->where('items.0.button', 'voucher')
        ->where('items.0.voucher', ['id' => $voucher->id, 'name' => 'Free drink', 'problem' => null]));
});

test('an image shows instead of the colour; replacing it or switching to the colour deletes the old file', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/content', contentForm(['background' => 'image', 'image' => UploadedFile::fake()->image('weekend.png', 1029, 480)]))
        ->assertRedirect('/content?on=app');
    $item = CurrentTenant::run(3, fn () => ContentItem::query()->sole());
    $first = $item->image_path;

    expect($first)->toStartWith('content/3/')->toEndWith('.png')
        ->and($item->image_name)->toBe('weekend.png')
        ->and([$item->image_width, $item->image_height])->toBe([1029, 480]);
    Storage::disk('public')->assertExists($first);

    // Kept while it is saved again.
    $this->put("/content/{$item->id}", [...contentForm(['background' => 'image', 'keep_image' => true, 'message' => 'Edited']), 'kind' => null])
        ->assertRedirect('/content?on=app');
    expect(CurrentTenant::run(3, fn () => $item->fresh()->image_path))->toBe($first);

    // Replaced: the old file goes.
    $this->put("/content/{$item->id}", [...contentForm(['background' => 'image', 'image' => UploadedFile::fake()->image('new.jpg', 800, 400)]), 'kind' => null]);
    $second = CurrentTenant::run(3, fn () => $item->fresh()->image_path);
    expect($second)->not->toBe($first)->toEndWith('.jpg');
    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists($second);

    // Back to the colour: no image, and its file goes.
    $this->put("/content/{$item->id}", [...contentForm(), 'kind' => null]);
    expect(CurrentTenant::run(3, fn () => [$item->fresh()->image_path, $item->fresh()->image_name]))->toBe([null, null]);
    Storage::disk('public')->assertMissing($second);
});

test('an image must be a PNG or JPG of up to 5 MB', function () {
    signInToTenant($this->tenant, ['marketer']);

    $this->post('/content', contentForm(['background' => 'image', 'image' => UploadedFile::fake()->create('banner.gif', 10, 'image/gif')]))
        ->assertSessionHasErrors('image');
    $this->post('/content', contentForm(['background' => 'image', 'image' => UploadedFile::fake()->image('big.png', 100, 100)->size(5121)]))
        ->assertSessionHasErrors(['image' => 'The image is over 5 MB.']);

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('the kind can\'t change once saved', function () {
    signInToTenant($this->tenant, ['marketer']);
    $item = makeContent(['kind' => ContentKind::Banner, 'platforms' => [ContentPlatform::App]]);

    $this->put("/content/{$item->id}", contentForm(['kind' => 'popup']))->assertSessionHasErrors('kind');
});

test('one pop-up shows on each platform: showing one hides the others it shares a platform with, and says so', function () {
    signInToTenant($this->tenant, ['marketer']);
    $both = makeContent(['message' => 'On both']);
    $mini = makeContent(['message' => 'Mini only', 'platforms' => [ContentPlatform::Mini], 'shown' => false]);

    // Saving a shown pop-up on the Mobile App hides the one on both.
    $this->post('/content', contentForm(['kind' => 'popup', 'message' => 'App only.']))
        ->assertRedirect('/content?on=app')
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Pop-up created on the Mobile App; everyone sees it'
            && $toast['description'] === 'Now hidden, as one pop-up shows on each platform: “On both”');

    expect(contentItems())->toBe([['popup', 'On both', false, 1], ['popup', 'Mini only', false, 2], ['popup', 'App only.', true, 3]]);

    // Showing the Mini Program's leaves the Mobile App's.
    $this->put("/content/{$mini->id}/shown", ['shown' => true])
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Pop-up shown: “Mini only”' && $toast['description'] === null);
    // Showing the one on both hides both of the others.
    $this->put("/content/{$both->id}/shown", ['shown' => true])
        ->assertSessionHas('toast', fn (array $toast) => $toast['description'] === 'Now hidden, as one pop-up shows on each platform: “Mini only”, “App only”');

    expect(contentItems())->toBe([['popup', 'On both', true, 1], ['popup', 'Mini only', false, 2], ['popup', 'App only.', false, 3]]);

    $hides = CurrentTenant::run(3, fn () => ChangeLogEntry::query()->where('action', 'popup.hide')->latest('id')->first());
    expect($hides->subject_name)->toBe('App only.')
        ->and(collect($hides->details)->firstWhere('field', 'shown_instead'))->toEqual(['field' => 'shown_instead', 'before' => null, 'after' => 'On both']);
});

test('a hidden one saves without hiding any other, and the toast says it is hidden', function () {
    signInToTenant($this->tenant, ['marketer']);
    makeContent(['message' => 'Showing']);

    $this->post('/content', contentForm(['kind' => 'popup', 'platforms' => ['app', 'mini'], 'shown' => false]))
        ->assertRedirect('/content?on=app')
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Pop-up created on the Mobile App and the Mini Program; hidden for now');

    expect(collect(contentItems())->pluck(2)->all())->toBe([true, false]);
});

test('banners move up and down, and hide and show without touching the others', function () {
    signInToTenant($this->tenant, ['marketer']);
    $banner = fn (string $message) => makeContent(['kind' => ContentKind::Banner, 'platforms' => [ContentPlatform::App], 'message' => $message]);
    $a = $banner('A');
    $b = $banner('B');
    $c = $banner('C');

    $this->post("/content/{$c->id}/move", ['by' => -1])->assertRedirect();
    $this->post("/content/{$a->id}/move", ['by' => -1])->assertRedirect();
    $this->post("/content/{$a->id}/move", ['by' => 2])->assertSessionHasErrors('by');

    expect(collect(contentItems())->map(fn ($row) => $row[1].$row[3])->all())->toBe(['A1', 'C2', 'B3']);

    $this->put("/content/{$b->id}/shown", ['shown' => false])
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Banner hidden: “B”');

    expect(collect(contentItems())->pluck(2)->all())->toBe([true, true, false])
        ->and(collect(contentLog())->pluck(1)->filter(fn ($action) => $action !== 'banner.create')->values()->all())->toBe(['banner.move', 'banner.hide']);
});

test('deleting one removes it and its image, and the Change Log keeps what it said', function () {
    signInToTenant($this->tenant, ['marketer']);
    $this->post('/content', contentForm(['background' => 'image', 'image' => UploadedFile::fake()->image('weekend.png', 400, 200)]));
    $item = CurrentTenant::run(3, fn () => ContentItem::query()->sole());

    $this->delete("/content/{$item->id}")
        ->assertSessionHas('toast', fn (array $toast) => $toast['message'] === 'Banner deleted: Weekend Special: 20% off all mains');

    expect(contentItems())->toBe([]);
    Storage::disk('public')->assertMissing($item->image_path);

    $entry = CurrentTenant::run(3, fn () => ChangeLogEntry::query()->latest('id')->first());
    expect($entry->action)->toBe('banner.delete')
        ->and(collect($entry->details)->firstWhere('field', 'message'))->toEqual(['field' => 'message', 'before' => 'Weekend Special: 20% off all mains', 'after' => null]);
});

test('another Tenant\'s banner can\'t be opened, changed or deleted', function () {
    signInToTenant($this->tenant, ['marketer']);
    Tenant::factory()->create(['id' => 4]);
    $theirs = CurrentTenant::run(4, fn () => app(Content::class)->create(contentDraft(), 1)->item);

    $this->get("/content/{$theirs->id}/edit")->assertNotFound();
    $this->put("/content/{$theirs->id}/shown", ['shown' => false])->assertNotFound();
    $this->delete("/content/{$theirs->id}")->assertNotFound();
});

test('without the Mobile App, only the Mini Program\'s pop-ups', function () {
    signInToTenant($this->tenant, ['marketer'], ['cdp']);

    $this->get('/content')->assertInertia(fn ($page) => $page->where('mobileApp', false)->where('platform', 'mini'));
    $this->get('/content/create?type=banner')->assertInertia(fn ($page) => $page
        ->where('kind', 'popup')
        ->where('platform', 'mini')
        ->where('vouchers', []));

    $this->post('/content', contentForm())->assertSessionHasErrors(['platforms' => 'Without the Mobile App, a pop-up shows on the Mini Program only.']);
    $this->post('/content', contentForm(['kind' => 'popup', 'platforms' => ['app', 'mini']]))->assertSessionHasErrors('platforms');
    $this->post('/content', contentForm(['kind' => 'popup', 'platforms' => ['mini']]))->assertRedirect('/content?on=mini');

    expect(contentItems())->toBe([['popup', 'Weekend Special: 20% off all mains', true, 1]]);
});

test('the editor opens with the item, and the Change Log opens it there', function () {
    signInToTenant($this->tenant, ['marketer']);
    $voucher = makeVoucher(['name' => 'Free drink']);
    $item = makeContent(['kind' => ContentKind::Banner, 'platforms' => [ContentPlatform::App], 'button' => ContentButton::Voucher, 'voucherId' => $voucher->id]);

    $this->get("/content/{$item->id}/edit")->assertOk()->assertInertia(fn ($page) => $page
        ->component('Content/Edit')
        ->where('item.id', $item->id)
        ->where('kind', 'banner')
        ->where('platform', 'app')
        ->where('item.voucher.name', 'Free drink')
        ->where('colours', ['#4f46e5', '#0f766e', '#b45309', '#9f1239', '#1d4ed8'])
        ->where('maxImageKb', 5120));

    $this->get('/change-log')->assertInertia(fn ($page) => $page
        ->where('tabs', [['key' => 'all', 'count' => 1], ['key' => 'content', 'count' => 1]])
        ->where('list.rows.0.href', "/content/{$item->id}/edit")
        ->where("names.vouchers.{$voucher->id}", 'Free drink'));
});
