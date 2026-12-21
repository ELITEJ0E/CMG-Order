<?php

namespace App\Customer\Members\Imports;

/**
 * Where an import is: uploaded and not yet started (draft); then its rows are read (queued), checked against each
 * other and the Members (checking), and applied in batches (importing); and it ends done, refused (a balances file
 * whose total is not the one typed, with nothing applied) or failed (an error, with what was applied kept).
 */
enum ImportStatus: string
{
    case Draft = 'draft';
    case Queued = 'queued';
    case Checking = 'checking';
    case Importing = 'importing';
    case Done = 'done';
    case Refused = 'refused';
    case Failed = 'failed';

    /** @return list<self> */
    public static function running(): array
    {
        return [self::Queued, self::Checking, self::Importing];
    }

    public function isRunning(): bool
    {
        return in_array($this, self::running(), true);
    }
}
