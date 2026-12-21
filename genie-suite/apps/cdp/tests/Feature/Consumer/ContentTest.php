<?php

use App\Customer\Content\Content;
use App\Customer\Content\ContentButton;
use App\Customer\Content\ContentItem;
use App\Customer\Content\ContentKind;
use App\Customer\Content\ContentPlatform;
use App\Customer\Vouchers\VoucherStatus;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
| Banners and Pop-ups in the consumer API (D6): each backend gets its own platform's, the same for every customer, with
| no Member Token. The mobile app gets its homepage banners and a pop-up; the mini program a pop-up only.
*/

beforeEach(function () {
    fakeGeniePos();
    Storage::fake('public');
    $this->travelTo('2026-11-26T04:00:00Z');
});

/**
 * @param  array<string, mixed>  $overrides
 */
function banner(string $message, array $overrides = []): ContentItem
{
    return makeContent(['kind' => ContentKind::Banner, 'platforms' => [ContentPlatform::App], 'message' => $message, ...$overrides]);
}

test('the mobile app gets the shown banners in the Tenant\'s order and its pop-up', function () {
    $first = banner('First');
    banner('Hidden', ['shown' => false]);
    $second = banner('Second', ['colour' => '#0f766e', 'button' => ContentButton::Membership]);
    $popup = makeContent(['message' => 'On both']);

    appGet('content')->assertOk()->assertExactJson(['data' => [
        'banners' => [
            ['id' => $first->id, 'message' => 'First', 'colour' => '#4f46e5', 'image_url' => null, 'image_width' => null, 'image_height' => null, 'button' => 'menu', 'voucher' => null],
            ['id' => $second->id, 'message' => 'Second', 'colour' => '#0f766e', 'image_url' => null, 'image_width' => null, 'image_height' => null, 'button' => 'membership', 'voucher' => null],
        ],
        'popup' => ['id' => $popup->id, 'message' => 'On both', 'colour' => '#4f46e5', 'image_url' => null, 'image_width' => null, 'image_height' => null, 'button' => 'menu', 'voucher' => null],
    ]]);
});

test('the mini program gets no banners and its own pop-up', function () {
    banner('First');
    makeContent(['message' => 'App only', 'platforms' => [ContentPlatform::App]]);
    $mini = makeContent(['message' => 'Mini only', 'platforms' => [ContentPlatform::Mini]]);

    consumerGet('content')->assertOk()
        ->assertJsonPath('data.banners', [])
        ->assertJsonPath('data.popup.id', $mini->id)
        ->assertJsonPath('data.popup.message', 'Mini only');
    appGet('content')->assertJsonPath('data.popup.message', 'App only');
});

test('with none shown, no banners and no pop-up', function () {
    makeContent(['shown' => false]);

    appGet('content')->assertOk()->assertExactJson(['data' => ['banners' => [], 'popup' => null]]);
    consumerGet('content')->assertOk()->assertExactJson(['data' => ['banners' => [], 'popup' => null]]);
});

test('one whose Voucher can\'t be given now is left out', function () {
    $voucher = makeVoucher(['name' => 'Free drink']);
    banner('Free drink', ['button' => ContentButton::Voucher, 'voucherId' => $voucher->id]);

    appGet('content')->assertJsonPath('data.banners.0.voucher', ['id' => $voucher->id, 'name' => 'Free drink']);

    CurrentTenant::run(3, fn () => $voucher->update(['status' => VoucherStatus::Paused]));

    appGet('content')->assertJsonPath('data.banners', []);
});

test('an image comes with its address and size', function () {
    signInToTenant(Tenant::factory()->create(['id' => 3, 'name' => 'Hungry House']), ['marketer']);
    $this->post('/content', [
        'kind' => 'banner', 'platforms' => ['app'], 'message' => 'Weekend', 'background' => 'image', 'colour' => '#4f46e5',
        'image' => UploadedFile::fake()->image('weekend.png', 1029, 480), 'button' => 'menu', 'shown' => true,
    ])->assertRedirect();
    $path = CurrentTenant::run(3, fn () => ContentItem::query()->sole()->image_path);

    appGet('content')
        ->assertJsonPath('data.banners.0.image_url', Storage::disk('public')->url($path))
        ->assertJsonPath('data.banners.0.image_width', 1029)
        ->assertJsonPath('data.banners.0.image_height', 480);
});

test('the mobile app is refused for a Tenant without the Mobile App; the mini program is not', function () {
    fakeGeniePos([organization(3, 'Hungry House', ['cdp'])]);
    makeContent(['platforms' => [ContentPlatform::Mini]]);

    appGet('content')->assertForbidden()->assertJsonPath('code', 'mobile_app_not_entitled');
    consumerGet('content')->assertOk()->assertJsonPath('data.popup.message', 'Weekend Special: 20% off all mains');
});

test('another Tenant\'s are not shown', function () {
    CurrentTenant::run(4, fn () => app(Content::class)->create(contentDraft(), 1));

    appGet('content')->assertExactJson(['data' => ['banners' => [], 'popup' => null]]);
});
