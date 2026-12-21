<?php

namespace App\Database;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/**
 * Each of the CDP's databases keeps its tables in a schema of its own, the one its connection's `search_path` names in
 * config/database.php, and has no `public` schema (ADR-038): `cdp_app` in genie_cdp, `cdp_customer` in
 * genie_cdp_customer. Runs on one connection, like `migrate`, before that connection's migrations (`composer run
 * migrate`), which need the schema to exist. Running it twice changes nothing.
 *
 * A database migrated before ADR-038 has its tables in `public`. They move by renaming the schema, which moves every
 * table, sequence, function, trigger, extension and grant in it at once, since Postgres refers to each by its id.
 */
#[Signature('schemas:prepare {--database= : The connection to prepare, as for migrate; the default one if not given}')]
#[Description('Give a database its own schema, moving its tables out of public if they are there')]
final class PrepareSchemas extends Command
{
    public function handle(): int
    {
        $connection = DB::connection($this->option('database'));
        $schema = self::schemaOf($connection);

        $this->components->info(match (self::prepare($connection)) {
            'moved' => "{$connection->getDatabaseName()}: moved its tables out of public into {$schema}.",
            'created' => "{$connection->getDatabaseName()}: created schema {$schema}.",
            'ready' => "{$connection->getDatabaseName()}: already in schema {$schema}.",
        });

        return self::SUCCESS;
    }

    /**
     * @return 'moved'|'created'|'ready'
     */
    public static function prepare(Connection $connection): string
    {
        $schema = self::schemaOf($connection);

        return $connection->transaction(function () use ($connection, $schema): string {
            $done = 'ready';

            if (self::holdsAnything($connection, 'public')) {
                if (self::holdsAnything($connection, $schema)) {
                    throw new RuntimeException("{$connection->getDatabaseName()} has objects in both public and {$schema}. Move them into {$schema} by hand, then run this again.");
                }

                // An empty schema of that name, as a new database's first prepare would leave, gives way to the move.
                $connection->statement("drop schema if exists \"{$schema}\"");
                $connection->statement("alter schema public rename to \"{$schema}\"");
                $done = 'moved';
            } elseif (! self::exists($connection, $schema)) {
                $connection->statement("create schema \"{$schema}\"");
                $done = 'created';
            }

            // Not `cascade`: anything still in public stops the prepare rather than being lost.
            $connection->statement('drop schema if exists public');
            // So that a session which sets no search_path of its own, psql's or the data pipeline's, finds the tables.
            $connection->statement(sprintf('alter database "%s" set search_path to "%s"', str_replace('"', '""', $connection->getDatabaseName()), $schema));

            return $done;
        });
    }

    private static function schemaOf(Connection $connection): string
    {
        $schema = $connection->getConfig('search_path');

        if (! is_string($schema) || preg_match('/^[a-z_][a-z0-9_]*$/', $schema) !== 1) {
            throw new LogicException("The {$connection->getName()} connection's search_path must name one schema of its own.");
        }

        return $schema;
    }

    private static function exists(Connection $connection, string $schema): bool
    {
        return $connection->table('pg_namespace')->where('nspname', $schema)->exists();
    }

    /** Tables, sequences, views, functions or types, an extension's included. */
    private static function holdsAnything(Connection $connection, string $schema): bool
    {
        return (bool) $connection->scalar(<<<'SQL'
            select exists (select from pg_class where relnamespace = n.oid)
                or exists (select from pg_proc where pronamespace = n.oid)
                or exists (select from pg_type where typnamespace = n.oid)
            from pg_namespace n
            where n.nspname = ?
            SQL, [$schema]);
    }
}
