<?php

namespace Genie\Export;

/** Where an Export as Excel stands: queued, being written, ready to download, or failed. */
enum WorkbookExportStatus: string
{
    case Queued = 'queued';
    case Writing = 'writing';
    case Ready = 'ready';
    case Failed = 'failed';

    /** True once it will change no more. */
    public function isDone(): bool
    {
        return $this === self::Ready || $this === self::Failed;
    }
}
