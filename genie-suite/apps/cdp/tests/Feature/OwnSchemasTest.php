<?php

use App\Customer\CustomerDatabase;
use App\Database\PrepareSchemas;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * A scratch database on the test server, signed in to with search_path $schema as the CDP's connections are. Dropped
 * after each test.
 */
function scratchDatabase(string $schema): Connection
{
    $server = config('database.connections.'.config('database.default'));
    $name = $server['database'].'_schemas';
    config([
        'database.connections.scratch_admin' => $server,
        'database.connections.scratch' => [...$server, 'database' => $name, 'search_path' => $schema],
    ]);
    DB::connection('scratch_admin')->statement("drop database if exists \"{$name}\" with (force)");
    DB::connection('scratch_admin')->statement("create database \"{$name}\"");

    return DB::connection('scratch');
}

afterEach(function () {
    if (config('database.connections.scratch') === null) {
        return;
    }

    DB::purge('scratch');
    DB::connection('scratch_admin')->statement('drop database if exists "'.config('database.connections.scratch.database').'" with (force)');
    DB::purge('scratch_admin');
});

/**
 * @return list<string> the schemas in the connection's database that are not Postgres's own
 */
function schemasIn(Connection $connection): array
{
    return $connection->table('pg_namespace')
        ->where('nspname', 'not like', 'pg\_%')
        ->where('nspname', '<>', 'information_schema')
        ->orderBy('nspname')
        ->pluck('nspname')
        ->all();
}

test('each of the CDP\'s databases keeps its tables in its own schema, and has no public schema', function () {
    foreach ([config('database.default') => 'cdp_app', CustomerDatabase::CONNECTION => 'cdp_customer'] as $name => $schema) {
        $connection = DB::connection($name);
        $tables = $connection->table('pg_tables')->where('schemaname', 'not like', 'pg\_%')
            ->where('schemaname', '<>', 'information_schema')->distinct()->pluck('schemaname')->all();

        expect($tables)->toBe([$schema])
            ->and(schemasIn($connection))->toBe([$schema])
            ->and($connection->scalar('select current_schema()'))->toBe($schema);
    }
});

test('a database migrated into public moves to its schema with its rows, sequences, triggers and extension', function () {
    $connection = scratchDatabase('cdp_customer');
    $connection->unprepared(<<<'SQL'
        create extension pg_trgm schema public;
        create table public.members (id bigserial primary key, email text);
        create index members_email_trgm on public.members using gin (email public.gin_trgm_ops);
        create function public.refuse_change() returns trigger language plpgsql as $$ begin raise exception 'never changes'; end $$;
        create trigger members_never_change before update on public.members for each row execute function public.refuse_change();
        insert into public.members (email) values ('aisyah@example.com');
        SQL);

    expect(PrepareSchemas::prepare($connection))->toBe('moved')
        ->and(schemasIn($connection))->toBe(['cdp_customer'])
        ->and($connection->table('members')->pluck('email')->all())->toBe(['aisyah@example.com'])
        ->and($connection->table('members')->insertGetId(['email' => 'mei.ling@gmail.my']))->toBe(2)
        ->and($connection->table('members')->whereRaw('email % ?', ['aisyah@example.co'])->count())->toBe(1)
        ->and(fn () => $connection->table('members')->update(['email' => 'x']))->toThrow(QueryException::class, 'never changes')
        ->and(PrepareSchemas::prepare($connection))->toBe('ready');
});

test('a new database gets its schema, and no public schema', function () {
    $connection = scratchDatabase('cdp_app');

    expect(PrepareSchemas::prepare($connection))->toBe('created');

    $connection->statement('create table segments (id bigserial primary key)');

    expect(schemasIn($connection))->toBe(['cdp_app'])
        ->and($connection->table('pg_tables')->where('tablename', 'segments')->value('schemaname'))->toBe('cdp_app')
        ->and(PrepareSchemas::prepare($connection))->toBe('ready');
});

test('a sign-in to the database by any role finds the schema first', function () {
    $connection = scratchDatabase('cdp_app');
    PrepareSchemas::prepare($connection);
    // A session that sets no search_path of its own, as psql or the data pipeline's role does.
    config(['database.connections.scratch.search_path' => null]);
    DB::purge('scratch');

    expect(DB::connection('scratch')->scalar('select current_schema()'))->toBe('cdp_app');
});

test('tables in both public and the schema are refused, and nothing is changed', function () {
    $connection = scratchDatabase('cdp_app');
    $connection->unprepared('create table public.old (id int); create schema cdp_app; create table cdp_app.new (id int);');

    expect(fn () => PrepareSchemas::prepare($connection))->toThrow(RuntimeException::class, 'both public and cdp_app')
        ->and(schemasIn($connection))->toBe(['cdp_app', 'public']);
});
