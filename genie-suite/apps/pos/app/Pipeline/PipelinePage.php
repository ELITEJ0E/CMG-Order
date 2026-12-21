<?php

namespace App\Pipeline;

/**
 * A page of one of the pipeline API's reads: its documents, the cursor to read on from (after the last document, or
 * the one sent when the page is empty), and whether more follow now.
 */
final readonly class PipelinePage
{
    /**
     * @param  list<array<string, mixed>>  $documents
     */
    public function __construct(public array $documents, public PipelineCursor $cursor, public bool $hasMore) {}

    /**
     * The page as the API answers it, its documents under the resource's name.
     *
     * @return array<string, mixed>
     */
    public function toArray(string $resource): array
    {
        return [$resource => $this->documents, 'cursor' => $this->cursor->encode(), 'has_more' => $this->hasMore];
    }
}
