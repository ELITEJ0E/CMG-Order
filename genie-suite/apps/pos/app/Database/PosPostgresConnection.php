<?php

namespace App\Database;

use Illuminate\Database\PostgresConnection;

/**
 * The pgsql connection with the POS's query grammar, which writes each time with its offset and milliseconds
 * (PosPostgresGrammar). Registered for the `pgsql` driver in AppServiceProvider, so every connection Laravel makes,
 * a reconnected one included, has it.
 */
final class PosPostgresConnection extends PostgresConnection
{
    protected function getDefaultQueryGrammar(): PosPostgresGrammar
    {
        return new PosPostgresGrammar($this);
    }
}
