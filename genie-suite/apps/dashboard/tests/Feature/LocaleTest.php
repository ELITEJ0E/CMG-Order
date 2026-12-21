<?php

use App\I18n\LocaleId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;

uses(RefreshDatabase::class);

afterEach(function () {
    $this->get(sharedPropsPage());
});

test('a missing cookie leaves the document in English', function () {
    $this->get(sharedPropsPage())
        ->assertOk()
        ->assertSee('lang="en"', false)
        ->assertInertia(fn ($page) => $page->where('locale', 'en'));

    expect(__('My Dashboard'))->toBe('My Dashboard');
});

test('posting a locale sets the cookie and the next document uses it', function () {
    $this->from(route('login'))
        ->post(route('locale.update'), ['locale' => 'ms'], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('login'))
        ->assertCookie(LocaleId::COOKIE, 'ms');

    $this->withCookie(LocaleId::COOKIE, 'ms')
        ->get(sharedPropsPage())
        ->assertOk()
        ->assertSee('lang="ms"', false)
        ->assertInertia(fn ($page) => $page->where('locale', 'ms'));

    expect(__('My Dashboard'))->toBe('Papan Pemuka Saya');
    expect(__('This sentence is not in the catalog.'))->toBe('This sentence is not in the catalog.');
});

test('a chinese cookie sets html lang to zh-CN', function () {
    $this->withCookie(LocaleId::COOKIE, 'zh_CN')
        ->get(sharedPropsPage())
        ->assertOk()
        ->assertSee('lang="zh-CN"', false)
        ->assertSee('Noto+Sans+SC', false)
        ->assertInertia(fn ($page) => $page->where('locale', 'zh_CN'));

    expect(__('My Dashboard'))->toBe('我的仪表板');
});

test('an unknown locale does not change the cookie', function () {
    $this->from(route('login'))
        ->post(route('locale.update'), ['locale' => 'bm'], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('login'))
        ->assertCookieMissing(LocaleId::COOKIE);
});

test('an off-site previous url is not used as the location', function () {
    $this->from('https://evil.example/phish')
        ->post(route('locale.update'), ['locale' => 'zh_CN'], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', url('/'));
});

test('only the locale middleware calls setLocale', function () {
    $hits = [];

    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        if (str_contains($file->getContents(), 'setLocale(')) {
            $hits[] = $file->getRelativePathname();
        }
    }

    expect($hits)->toBe(['Http/Middleware/LocaleCookie.php']);
});
