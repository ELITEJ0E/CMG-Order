<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Format;

/**
 * Reads a Demo Tenant directory. open() reads and checks the manifest; verify() checks everything else.
 * Rows are streamed line by line, so no file is ever held in memory whole (expected.json aside).
 */
final class Reader
{
    private function __construct(
        private readonly string $directory,
        private readonly Manifest $manifest,
    ) {}

    /** @throws InvalidDemoTenant on a missing or malformed manifest, another format, or an unreadable major version */
    public static function open(string $directory): self
    {
        $directory = rtrim($directory, '/');
        $path = $directory.'/'.Schema::MANIFEST;
        if (! is_file($path)) {
            throw InvalidDemoTenant::because('No '.Schema::MANIFEST." in {$directory}");
        }
        try {
            $data = Json::decodeObject((string) file_get_contents($path));
        } catch (\JsonException $e) {
            throw InvalidDemoTenant::because(Schema::MANIFEST.": not a JSON object ({$e->getMessage()})");
        }

        return new self($directory, Manifest::fromArray($data));
    }

    public function manifest(): Manifest
    {
        return $this->manifest;
    }

    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * Checks every file's hash and row count, every customer, every order's invariants and order, and that
     * expected.json equals the sums recomputed from orders.jsonl.
     *
     * @throws InvalidDemoTenant listing every problem found
     */
    public function verify(): void
    {
        (new Verification($this))->run();
    }

    /** @return \Generator<int, array<string, mixed>> outlets.jsonl's objects, in file order */
    public function outlets(): \Generator
    {
        return $this->objects('outlets');
    }

    /** @return \Generator<int, array<string, mixed>> menu_items.jsonl's objects, in file order */
    public function menuItems(): \Generator
    {
        return $this->objects('menu_items');
    }

    /** @return \Generator<int, array<string, mixed>> customers.jsonl's objects, in customer_ref order */
    public function customers(): \Generator
    {
        return $this->objects('customers');
    }

    /** @return \Generator<int, array<string, mixed>> orders.jsonl's objects, streamed in file order */
    public function orders(): \Generator
    {
        return $this->objects('orders');
    }

    /** @return array{format_version: string, days: list<array<string, mixed>>} */
    public function expected(): array
    {
        $path = $this->pathOf('expected');
        if (! is_file($path)) {
            throw InvalidDemoTenant::because("Missing {$path}");
        }
        try {
            return Json::decodeObject((string) file_get_contents($path));
        } catch (\JsonException $e) {
            throw InvalidDemoTenant::because("{$this->manifest->path('expected')}: not a JSON object ({$e->getMessage()})");
        }
    }

    /** @param 'outlets'|'menu_items'|'customers'|'orders'|'expected' $file */
    public function pathOf(string $file): string
    {
        return $this->directory.'/'.$this->manifest->path($file);
    }

    /**
     * Each line of a JSONL file without its "\n", keyed by its 1-based line number.
     *
     * @internal
     *
     * @return \Generator<int, string>
     */
    public function lines(string $file): \Generator
    {
        $path = $this->pathOf($file);
        $handle = is_file($path) ? fopen($path, 'rb') : false;
        if ($handle === false) {
            throw InvalidDemoTenant::because("Missing {$path}");
        }
        try {
            $number = 0;
            while (($line = fgets($handle)) !== false) {
                yield ++$number => rtrim($line, "\n");
            }
        } finally {
            fclose($handle);
        }
    }

    /** @return \Generator<int, array<string, mixed>> */
    private function objects(string $file): \Generator
    {
        foreach ($this->lines($file) as $number => $line) {
            try {
                yield Json::decodeObject($line);
            } catch (\JsonException $e) {
                throw InvalidDemoTenant::because("{$this->manifest->path($file)} line {$number}: not a JSON object ({$e->getMessage()})");
            }
        }
    }
}
