<?php

namespace Genie\Testing;

use Dotenv\Dotenv;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Gives each linked git worktree its own test databases, so agents working in different worktrees can run the same
 * app's tests at once (docs/plans/multi-agent-development/plan.md).
 *
 * Each app's tests/bootstrap.php calls apply() with its test database variables. PHPUnit has already set them from
 * phpunit.xml (its <php> block runs before the bootstrap), so apply() appends the worktree's suffix to each, creates
 * the databases that are missing, and Laravel boots on the new names. Under --parallel, Laravel's `_test_{token}`
 * copies are named from these, so they follow.
 *
 * The main checkout, and any checkout whose .git is a folder, keeps the names in phpunit.xml. GENIE_TEST_DB_SUFFIX
 * overrides the suffix: empty for none, or a name (two agents sharing one checkout).
 *
 * Plain PHP with no Laravel, so it runs before the app boots; bin/test-databases derives the same suffix in bash.
 */
final class WorktreeDatabases
{
    public const OVERRIDE = 'GENIE_TEST_DB_SUFFIX';

    /** Set once the suffix is applied, so the processes a run starts (its workers) do not apply it again. */
    public const APPLIED = 'GENIE_TEST_DB_SUFFIX_APPLIED';

    /** Postgres keeps 63 bytes of a name, and --parallel appends up to 8 (`_test_99`). */
    public const MAX_BYTES = 55;

    /**
     * @param  string  $appDir  the app's root folder, holding its .env
     * @param  list<string>  $variables  the environment variables naming the app's test databases
     */
    public static function apply(string $appDir, array $variables): void
    {
        if (self::read(self::APPLIED) !== null) {
            return;
        }

        $suffix = self::suffixFor($appDir);

        if ($suffix === null) {
            return;
        }

        $names = [];

        foreach ($variables as $variable) {
            $base = self::read($variable) ?? throw new RuntimeException(
                "{$variable} is not set: phpunit.xml names each test database (packages/testing/WorktreeDatabases.php)."
            );
            $names[$variable] = self::name($base, $suffix);
        }

        self::ensureExists(self::server($appDir), array_values(array_unique($names)));

        foreach ($names as $variable => $name) {
            self::write($variable, $name);
        }
        self::write(self::APPLIED, $suffix);
    }

    /**
     * The suffix for the checkout holding $dir: GENIE_TEST_DB_SUFFIX when set, else the linked worktree's, else none.
     */
    public static function suffixFor(string $dir): ?string
    {
        $override = self::read(self::OVERRIDE);

        if ($override !== null) {
            $override = self::sanitise($override);

            return $override === '' ? null : $override;
        }

        $worktree = self::worktree($dir);

        return $worktree === null ? null : self::suffix(...$worktree);
    }

    /**
     * The linked worktree holding $dir, as [its folder, the main checkout's folder], or null for a main checkout.
     *
     * A linked worktree's .git is a file, `gitdir: <main>/.git/worktrees/<name>`; a main checkout's is a folder.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function worktree(string $dir): ?array
    {
        for ($at = realpath($dir) ?: $dir; ; $at = dirname($at)) {
            $git = $at.DIRECTORY_SEPARATOR.'.git';

            if (is_dir($git)) {
                return null;
            }

            if (is_file($git)) {
                $pointer = trim((string) file_get_contents($git));

                if (! preg_match('#^gitdir:\s*(.+)/\.git/worktrees/[^/]+$#', $pointer, $match)) {
                    return null; // a submodule, or a layout this does not know
                }

                return [$at, $match[1]];
            }

            if (dirname($at) === $at) {
                return null;
            }
        }
    }

    /**
     * The worktree's folder name without the main checkout's name in front, as a name part:
     * `genie-suite-tenant-sim` beside `genie-suite` gives `tenant_sim`.
     */
    public static function suffix(string $worktree, string $main): string
    {
        $name = basename($worktree);
        $prefix = basename($main).'-';

        if (str_starts_with($name, $prefix) && $name !== $prefix) {
            $name = substr($name, strlen($prefix));
        }

        $name = self::sanitise($name);

        return $name === '' ? 'worktree' : $name;
    }

    /**
     * $base with the suffix, refused unless it is plainly a test database and fits beside Laravel's worker suffix.
     */
    public static function name(string $base, string $suffix): string
    {
        $name = "{$base}_{$suffix}";

        if (! str_contains($name, 'testing')) {
            throw new RuntimeException("Refusing test database {$name}: a test database's name contains \"testing\", and {$base} does not.");
        }

        // `genie_testing_test_2` is the main checkout's worker 2 copy, which that worker drops when it exits.
        if (preg_match('/(^|_)test_\d+$/', $suffix)) {
            throw new RuntimeException(sprintf(
                'Refusing test database %s: it is the name of a --parallel worker\'s copy of %s. Rename the worktree\'s folder, or set %s.',
                $name, $base, self::OVERRIDE,
            ));
        }

        if (! preg_match('/^[a-z0-9_]+$/', $name)) {
            throw new RuntimeException("Refusing test database {$name}: only a-z, 0-9 and _ are allowed.");
        }

        if (strlen($name) > self::MAX_BYTES) {
            throw new RuntimeException(sprintf(
                'Test database %s is %d bytes, over %d: Postgres keeps 63 and --parallel adds up to 8. Shorten the worktree\'s folder name, or set %s.',
                $name, strlen($name), self::MAX_BYTES, self::OVERRIDE,
            ));
        }

        return $name;
    }

    /**
     * Creates each database that does not exist yet. A run racing another to create the same one counts as created.
     *
     * @param  array{host: string, port: string, username: string, password: string}  $server
     * @param  list<string>  $names  each already checked by name()
     */
    public static function ensureExists(array $server, array $names): void
    {
        try {
            $pdo = new PDO(
                "pgsql:host={$server['host']};port={$server['port']};dbname=postgres",
                $server['username'],
                $server['password'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
            $exists = $pdo->prepare('select 1 from pg_database where datname = ?');

            foreach ($names as $name) {
                $exists->execute([$name]);

                if ($exists->fetchColumn() !== false) {
                    continue;
                }

                try {
                    $pdo->exec('create database "'.$name.'"');
                } catch (PDOException $e) {
                    // 42P04 duplicate_database; 23505 when the race is lost inside pg_database's unique index.
                    if (! in_array($e->getCode(), ['42P04', '23505'], true)) {
                        throw $e;
                    }
                }
            }
        } catch (PDOException $e) {
            throw new RuntimeException(
                "Could not create this worktree's test databases on {$server['host']}:{$server['port']}: {$e->getMessage()}",
                previous: $e,
            );
        }
    }

    /**
     * Where the tests connect: phpunit.xml's values, else the app's .env.testing or .env (Laravel's own order).
     *
     * @return array{host: string, port: string, username: string, password: string}
     */
    private static function server(string $appDir): array
    {
        $file = [];

        foreach (['.env', '.env.testing'] as $env) {
            if (is_file("{$appDir}/{$env}")) {
                $file = Dotenv::parse((string) file_get_contents("{$appDir}/{$env}")) + $file;
            }
        }

        $value = fn (string $key, string $default): string => self::read($key) ?? $file[$key] ?? $default;

        return [
            'host' => $value('DB_HOST', '127.0.0.1'),
            'port' => $value('DB_PORT', '5432'),
            'username' => $value('DB_USERNAME', 'postgres'),
            'password' => $value('DB_PASSWORD', ''),
        ];
    }

    private static function sanitise(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_');
    }

    private static function read(string $key): ?string
    {
        $value = getenv($key);

        if ($value === false) {
            $value = $_ENV[$key] ?? $_SERVER[$key] ?? null;
        }

        return is_string($value) ? $value : null;
    }

    private static function write(string $key, string $value): void
    {
        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}
