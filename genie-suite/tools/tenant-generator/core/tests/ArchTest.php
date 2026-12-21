<?php

declare(strict_types=1);

// The same input must give the same bytes, so the core reads no clock and no global randomness. Faker is the one
// exception: every draw is Faker's, reseeded per keyed stream (RandomStreams), and the core calls none of these itself.
arch('the core uses no clock or global random functions')
    ->expect('Genie\TenantGenerator\Core')
    ->not->toUse([
        'time', 'microtime', 'hrtime', 'date', 'gmdate', 'mktime', 'gmmktime', 'strtotime', 'idate', 'getdate',
        'localtime', 'date_create', 'date_create_immutable', 'now', 'uniqid',
        'rand', 'mt_rand', 'random_int', 'random_bytes', 'lcg_value', 'mt_srand', 'srand', 'shuffle', 'array_rand',
        'str_shuffle', 'mt_getrandmax', 'getrandmax',
    ]);

it('never constructs a date or time without an explicit time', function (): void {
    $files = new RegexIterator(
        new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__).'/src')),
        '/\.php$/',
    );
    foreach ($files as $file) {
        $source = file_get_contents($file->getPathname());
        expect($source)
            ->not->toMatch('/new\s+\\\\?DateTime(Immutable)?\s*\(\s*\)/', "{$file->getFilename()} constructs the current time")
            ->not->toMatch('/new\s+\\\\?DateTime(Immutable)?\s*\(\s*[\'"](now|today|yesterday|tomorrow)/i', "{$file->getFilename()} constructs a relative time")
            ->not->toMatch('/\b(DateTime|DateTimeImmutable)::createFromFormat\(\s*\'(?!!)/', "{$file->getFilename()} parses a partial date without '!' (which fills the rest from the clock)");
    }
});
