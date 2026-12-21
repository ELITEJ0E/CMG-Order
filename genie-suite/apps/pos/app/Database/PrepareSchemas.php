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
 * The POS keeps its tables in a schema of its own, the one its connection's `search_path` names in
 * config/database.php (`pos`), and its database has no `public` schema, as each of the CDP's databases (ADR-038).
 * Runs before the migrations (`composer run migrate`), which need the schema to exist. Running it twice changes
 * nothing.
 */
#[Signature('schemas:prepare {--database= : The connection to prepare, as for migrate; the default one if not given}')]
#[Description('Give the database its own schema, and drop its public schema')]
final class PrepareSchemas extends Command
{
    public function handle(): int
    {
        $connection = DB::connection($this->option('database'));
        $schema = self::schemaOf($connection);

        $this->components->info(match (self::prepare($connection)) {
            'created' => "{$connection->getDatabaseName()}: created schema {$schema}.",
            'ready' => "{$connection->getDatabaseName()}: already in schema {$schema}.",
        });

        return self::SUCCESS;
    }

    /**
     * @return 'created'|'ready'
     */
    public static function prepare(Connection $connection): string
    {
        $schema = self::schemaOf($connection);

        return $connection->transaction(function () use ($connection, $schema): string {
            // The POS was never migrated into public, so anything there is someone's mistake, not something to move.
            if (self::holdsAnything($connection, 'public')) {
                throw new RuntimeException("{$connection->getDatabaseName()} has objects in public. Move them into {$schema} or drop them by hand, then run this again.");
            }

            $done = 'ready';

            if (! $connection->table('pg_namespace')->where('nspname', $schema)->exists()) {
                $connection->statement("create schema \"{$schema}\"");
                $done = 'created';
            }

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
