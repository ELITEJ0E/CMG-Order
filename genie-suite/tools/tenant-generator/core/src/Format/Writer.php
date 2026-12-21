<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Format;

/**
 * Writes a Demo Tenant directory: rows are streamed to the JSONL files as they come, then finish() writes
 * expected.json and, last, manifest.json. A stale manifest is removed first, so a run that stops half-way never
 * leaves a manifest that vouches for its files.
 */
final class Writer
{
    private JsonlFile $outlets;

    private JsonlFile $menuItems;

    private JsonlFile $customers;

    private JsonlFile $orders;

    private bool $finished = false;

    private function __construct(private readonly string $directory)
    {
        $this->outlets = new JsonlFile($directory.'/'.Schema::FILES['outlets']);
        $this->menuItems = new JsonlFile($directory.'/'.Schema::FILES['menu_items']);
        $this->customers = new JsonlFile($directory.'/'.Schema::FILES['customers']);
        $this->orders = new JsonlFile($directory.'/'.Schema::FILES['orders']);
    }

    /** Creates the directory if needed, and overwrites the format's files in it. */
    public static function create(string $directory): self
    {
        if (! is_dir($directory) && ! mkdir($directory, 0o777, true) && ! is_dir($directory)) {
            throw new \RuntimeException("Cannot create {$directory}");
        }
        $manifest = $directory.'/'.Schema::MANIFEST;
        if (file_exists($manifest) && ! unlink($manifest)) {
            throw new \RuntimeException("Cannot remove the stale {$manifest}");
        }

        return new self(rtrim($directory, '/'));
    }

    public function outlet(array $outlet): void
    {
        $this->outlets->write($outlet);
    }

    public function menuItem(array $menuItem): void
    {
        $this->menuItems->write($menuItem);
    }

    public function customer(array $customer): void
    {
        $this->customers->write($customer);
    }

    public function order(array $order): void
    {
        $this->orders->write($order);
    }

    /**
     * @param  array{generator: array, archetype: array, random_seed: int, anchor_date: string, period: array, tenant: array}  $header
     * @param  array{format_version: string, days: list<array>}  $expected
     */
    public function finish(array $header, array $expected): Manifest
    {
        if ($this->finished) {
            throw new \LogicException('This Demo Tenant is already finished');
        }
        $this->finished = true;

        $files = [
            'outlets' => ['path' => Schema::FILES['outlets'], ...$this->outlets->close()],
            'menu_items' => ['path' => Schema::FILES['menu_items'], ...$this->menuItems->close()],
            'customers' => ['path' => Schema::FILES['customers'], ...$this->customers->close()],
            'orders' => ['path' => Schema::FILES['orders'], ...$this->orders->close()],
        ];

        $expectedJson = Json::document($expected);
        $this->put(Schema::FILES['expected'], $expectedJson);
        $files['expected'] = ['path' => Schema::FILES['expected'], 'sha256' => hash('sha256', $expectedJson)];

        $manifest = Manifest::fromArray([
            'format' => FormatVersion::FORMAT,
            'format_version' => FormatVersion::CURRENT,
            ...$header,
            'files' => $files,
        ]);
        $this->put(Schema::MANIFEST, $manifest->toJson());

        return $manifest;
    }

    private function put(string $file, string $contents): void
    {
        if (file_put_contents($this->directory.'/'.$file, $contents) !== strlen($contents)) {
            throw new \RuntimeException("Cannot write {$this->directory}/{$file}");
        }
    }
}
