<?php

use Genie\Testing\WorktreeDatabases;

/*
 * packages/testing/WorktreeDatabases.php, shared by every app's tests/bootstrap.php. This folder has no test runner of
 * its own: the CDP's Unit suite runs this file (apps/cdp/phpunit.xml), since it boots nothing and the helper is plain
 * PHP. bin/test-databases derives the same suffix, so a change to suffix() goes there too.
 */

function fakeCheckout(?string $gitFile = null): string
{
    $root = sys_get_temp_dir().'/worktree-databases-'.bin2hex(random_bytes(4)).'/genie-suite-tenant-sim';
    mkdir("{$root}/apps/cdp", recursive: true);

    $gitFile === null ? mkdir("{$root}/.git") : file_put_contents("{$root}/.git", $gitFile);

    return $root;
}

it('takes the worktree folder name without the main checkout name in front', function (string $folder, string $suffix) {
    expect(WorktreeDatabases::suffix("/work/{$folder}", '/work/genie-suite'))->toBe($suffix);
})->with([
    ['genie-suite-tenant-sim', 'tenant_sim'],
    ['genie-suite-MP CDP!', 'mp_cdp'],
    ['other-folder', 'other_folder'],
    ['genie-suite-', 'genie_suite'],
    ['---', 'worktree'],
]);

it('finds a linked worktree from the folder holding the app, and no worktree in a main checkout', function () {
    $linked = fakeCheckout("gitdir: /work/genie-suite/.git/worktrees/genie-suite-tenant-sim\n");
    $main = fakeCheckout();

    expect(WorktreeDatabases::worktree("{$linked}/apps/cdp"))->toBe([realpath($linked), '/work/genie-suite'])
        ->and(WorktreeDatabases::worktree("{$main}/apps/cdp"))->toBeNull()
        ->and(WorktreeDatabases::worktree(fakeCheckout('gitdir: /work/genie-suite/.git/modules/x')))->toBeNull();
});

it('prefers GENIE_TEST_DB_SUFFIX, and an empty one means none', function () {
    $linked = fakeCheckout("gitdir: /work/genie-suite/.git/worktrees/genie-suite-tenant-sim\n");

    try {
        putenv('GENIE_TEST_DB_SUFFIX=Agent 2');
        expect(WorktreeDatabases::suffixFor($linked))->toBe('agent_2');

        putenv('GENIE_TEST_DB_SUFFIX=');
        expect(WorktreeDatabases::suffixFor($linked))->toBeNull();
    } finally {
        putenv('GENIE_TEST_DB_SUFFIX');
    }
});

it('appends the suffix to a test database name', function () {
    expect(WorktreeDatabases::name('genie_cdp_customer_testing', 'tenant_sim'))->toBe('genie_cdp_customer_testing_tenant_sim');
});

it('refuses a name that is not plainly a test database', function () {
    WorktreeDatabases::name('genie_cdp', 'tenant_sim');
})->throws(RuntimeException::class, 'contains "testing"');

it('refuses a suffix that would name a parallel worker\'s copy', function (string $suffix) {
    WorktreeDatabases::name('genie_testing', $suffix);
})->with(['test_2', 'fix_test_12'])->throws(RuntimeException::class, 'a --parallel worker\'s copy');

it('accepts a suffix that only mentions test', function (string $suffix) {
    expect(WorktreeDatabases::name('genie_testing', $suffix))->toBe("genie_testing_{$suffix}");
})->with(['test_db_hygiene', 'latest_2', 'test']);

it('refuses a name that would not fit beside the worker suffix', function () {
    WorktreeDatabases::name('genie_cdp_customer_testing', str_repeat('x', 29));
})->throws(RuntimeException::class, 'Shorten the worktree');

it('accepts a name at the limit', function () {
    expect(strlen(WorktreeDatabases::name('genie_cdp_customer_testing', str_repeat('x', 28))))->toBe(WorktreeDatabases::MAX_BYTES);
});
