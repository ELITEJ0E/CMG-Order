<?php

declare(strict_types=1);

use Tests\TestCase;

uses(TestCase::class)->in('Feature');

/** A path for a directory that does not exist yet, removed (with its contents) when the test run ends. */
function tempPath(): string
{
    static $paths = [];
    if ($paths === []) {
        register_shutdown_function(static function () use (&$paths): void {
            foreach ($paths as $path) {
                if (is_dir($path)) {
                    foreach (new RecursiveIteratorIterator(
                        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                        RecursiveIteratorIterator::CHILD_FIRST,
                    ) as $file) {
                        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
                    }
                    rmdir($path);
                }
            }
        });
    }
    $paths[] = $path = sys_get_temp_dir().'/tenant-generator-cli-test-'.bin2hex(random_bytes(6));

    return $path;
}
