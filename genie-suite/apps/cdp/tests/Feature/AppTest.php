<?php

test('the health check answers', function () {
    $this->get('/up')->assertOk();
});

test('choosing a language sets the locale cookie', function () {
    $this->post('/locale', ['locale' => 'ms'])->assertCookie('locale', 'ms');
});

test('every string the CDP translates has a Malay and a Chinese translation', function () {
    // The CDP's own code, and genie-auth's refusal page and messages, which render in the CDP's locale.
    $roots = [app_path(), resource_path(), base_path('vendor/genie/auth/src'), base_path('vendor/genie/auth/resources')];
    $sources = collect($roots)
        ->flatMap(fn (string $root) => iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS))))
        ->filter(fn (SplFileInfo $file): bool => in_array($file->getExtension(), ['php', 'ts', 'vue'], true))
        ->map(fn (SplFileInfo $file): string => (string) file_get_contents($file->getPathname()));
    preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)+)'/", $sources->implode("\n"), $matches);
    $strings = collect($matches[1])->map(fn (string $string): string => stripslashes($string))->unique();

    expect($strings)->toContain('No members yet', 'Your organisation does not have access to :product.');

    foreach (['ms', 'zh_CN'] as $locale) {
        $catalogue = json_decode((string) file_get_contents(lang_path("{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);

        expect($strings->reject(fn (string $string): bool => array_key_exists($string, $catalogue))->values()->all())
            ->toBe([], "Missing from lang/{$locale}.json");
    }
})->skip('Translations are paused: a string without a Malay or Chinese entry shows in English.');
