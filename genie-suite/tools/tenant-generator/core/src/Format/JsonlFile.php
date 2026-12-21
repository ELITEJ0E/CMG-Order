<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Format;

/**
 * A JSONL file written one line at a time, counting rows and hashing as it goes.
 *
 * @internal
 */
final class JsonlFile
{
    /** @var resource */
    private $handle;

    private \HashContext $hash;

    private int $rows = 0;

    public function __construct(private readonly string $path)
    {
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new \RuntimeException("Cannot write {$path}");
        }
        $this->handle = $handle;
        $this->hash = hash_init('sha256');
    }

    public function write(array $row): void
    {
        $line = Json::line($row);
        if (fwrite($this->handle, $line) !== strlen($line)) {
            throw new \RuntimeException("Cannot write {$this->path}");
        }
        hash_update($this->hash, $line);
        $this->rows++;
    }

    /** @return array{rows: int, sha256: string} */
    public function close(): array
    {
        if (! fclose($this->handle)) {
            throw new \RuntimeException("Cannot write {$this->path}");
        }

        return ['rows' => $this->rows, 'sha256' => hash_final($this->hash)];
    }
}
