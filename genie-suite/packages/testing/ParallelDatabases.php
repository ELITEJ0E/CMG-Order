<?php

namespace Genie\Testing;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\ParallelTesting;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Under `--parallel`, every test in a worker runs on the worker's own copies of the app's test databases, and the
 * worker drops them when it exits, so a run leaves nothing behind.
 *
 * Laravel copies only the default connection's database, as `{database}_test_{token}`, only for a test that uses one
 * of its database traits, and keeps the copy for the next run. Its `--drop-databases` runs in Pest's parent process,
 * which reads `.env` rather than phpunit.xml, so it looks for the wrong names. Here the worker does it all:
 *
 * - Every PostgreSQL connection that names a test database (one with "testing" in its name, as WorktreeDatabases
 *   requires) is pointed at that database's copy, for every test, with a database trait or not. A connection naming
 *   the default's database follows the default's copy (the Dashboard's test warehouse is its test database). So a
 *   connection added later is copied without anyone listing it, and no test writes to the database the run started from.
 *   The copies are made on the default connection's server, which every test database shares today.
 * - The default's copy is Laravel's when it has made it; the others are made fresh on the worker's first test.
 * - Every copy is dropped when the worker exits. A run stopped with Ctrl-C leaves its copies (PHP runs no shutdown
 *   function on SIGINT): the checkout's next run with as many workers replaces them, and in a linked worktree
 *   `bin/test-databases drop` removes them.
 *
 * Each app's tests/TestCase.php calls register() from createApplication(), after Laravel's own callback.
 */
final class ParallelDatabases
{
    /**
     * This worker's copies, by the database they copy; null before its first test.
     *
     * @var array<string, string>|null
     */
    private static ?array $copies = null;

    public static function register(Application $app): void
    {
        $parallelTesting = $app->make(ParallelTesting::class);

        $parallelTesting->setUpTestCase(function (int|string $token) use ($parallelTesting): void {
            if ($parallelTesting->option('without_databases')) {
                return;
            }

            $default = config('database.default');
            $connections = config('database.connections');
            $plan = self::plan($connections, $default, (string) $token);

            self::$copies ??= self::makeCopies($connections[$default], $plan, (string) $token);

            foreach ($plan['connections'] as $connection => $copy) {
                if ($connections[$connection]['database'] !== $copy) {
                    config(["database.connections.{$connection}.database" => $copy]);
                    DB::purge($connection);
                }
            }
        });
    }

    /**
     * Which connections move to which copy: each PostgreSQL connection naming a test database, to
     * `{database}_test_{token}`. Laravel has already switched the default connection, so its name is read back to the
     * database it copies; any other connection's name is taken as it is, even one that ends in `_test_{token}`.
     *
     * Returns `copies` (each test database => its copy), `connections` (each connection => its copy) and `default`
     * (the test database the default connection copies).
     *
     * @param  array<string, array<string, mixed>>  $connections  config('database.connections')
     * @return array{copies: array<string, string>, connections: array<string, string>, default: string}
     */
    public static function plan(array $connections, string $default, string $token): array
    {
        $suffix = "_test_{$token}";
        $defaultBase = self::base((string) ($connections[$default]['database'] ?? ''), $suffix);
        $copies = [];
        $moves = [];

        foreach ($connections as $name => $connection) {
            if (($connection['driver'] ?? null) !== 'pgsql' || ! is_string($connection['database'] ?? null)) {
                continue;
            }

            $base = $name === $default ? self::base($connection['database'], $suffix) : $connection['database'];

            if (! str_contains($base, 'testing')) {
                continue;
            }

            if (! preg_match('/^[a-z0-9_]+$/', $base.$suffix)) {
                throw new RuntimeException("Refusing parallel test database {$base}{$suffix}: only a-z, 0-9 and _ are allowed.");
            }

            $copies[$base] = $base.$suffix;
            $moves[$name] = $base.$suffix;
        }

        return ['copies' => $copies, 'connections' => $moves, 'default' => $defaultBase];
    }

    /**
     * Makes this worker's copies on the default connection's server, and drops every one of them when it exits.
     *
     * @param  array<string, mixed>  $server  the default connection's config
     * @param  array{copies: array<string, string>, connections: array<string, string>, default: string}  $plan
     * @return array<string, string>
     */
    private static function makeCopies(array $server, array $plan, string $token): array
    {
        $copies = $plan['copies'];
        // Registered first, so a copy made before a later one fails is dropped too.
        register_shutdown_function(fn () => self::drop($server, array_values($copies)));

        $pdo = self::connect($server);

        foreach ($plan['copies'] as $base => $copy) {
            if ($base === $plan['default']) {
                // Laravel's copy: it may have made it already for this test, and connected to it.
                if (! self::exists($pdo, $copy)) {
                    self::create($pdo, $copy);
                }

                continue;
            }

            $pdo->exec('drop database if exists "'.$copy.'"');
            self::create($pdo, $copy);
        }

        return $copies;
    }

    /**
     * Drops the worker's copies once it exits. The app is gone by then, so this connects on its own; `with (force)`
     * closes any connection the worker itself still holds to a copy.
     *
     * @param  array<string, mixed>  $server
     * @param  list<string>  $copies
     */
    private static function drop(array $server, array $copies): void
    {
        try {
            $pdo = self::connect($server);

            foreach ($copies as $copy) {
                $pdo->exec('drop database if exists "'.$copy.'" with (force)');
            }
        } catch (Throwable $e) {
            // A failed cleanup must not fail the run: the next run replaces what is left.
            fwrite(STDERR, "Could not drop the parallel test databases: {$e->getMessage()}\n");
        }
    }

    private static function base(string $database, string $suffix): string
    {
        return str_ends_with($database, $suffix) ? substr($database, 0, -strlen($suffix)) : $database;
    }

    /**
     * @param  array<string, mixed>  $server
     */
    private static function connect(array $server): PDO
    {
        return new PDO(
            "pgsql:host={$server['host']};port={$server['port']};dbname=postgres",
            (string) $server['username'],
            (string) $server['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    private static function exists(PDO $pdo, string $database): bool
    {
        $exists = $pdo->prepare('select 1 from pg_database where datname = ?');
        $exists->execute([$database]);

        return $exists->fetchColumn() !== false;
    }

    private static function create(PDO $pdo, string $database): void
    {
        try {
            $pdo->exec('create database "'.$database.'"');
        } catch (PDOException $e) {
            // 42P04 duplicate_database; 23505 when another process won the race inside pg_database's unique index.
            if (! in_array($e->getCode(), ['42P04', '23505'], true)) {
                throw $e;
            }
        }
    }
}
